<?php

declare(strict_types=1);

namespace App\Service\Industry;

use App\Entity\CachedIndustryJob;
use App\Entity\Character;
use App\Entity\User;
use App\Repository\CachedCharacterSkillRepository;
use App\Repository\CachedIndustryJobRepository;
use App\Repository\CharacterRepository;
use App\Repository\IndustryProjectJobMatchRepository;
use App\Service\TypeNameResolver;

class RunningJobsReader
{
    private const array SLOT_CATEGORIES = ['manufacturing', 'reaction', 'science'];

    public function __construct(
        private readonly CharacterRepository $characterRepository,
        private readonly CachedIndustryJobRepository $jobRepository,
        private readonly CachedCharacterSkillRepository $skillRepository,
        private readonly TypeNameResolver $typeNameResolver,
        private readonly IndustryProjectJobMatchRepository $projectJobMatchRepository,
    ) {
    }

    /**
     * @return array{characters: list<array{characterId: int, characterName: string, isMain: bool, slots: array<string, array{used: int, max: int|null}>, skillsUnknown: bool}>, timeline: list<array<string, mixed>>}
     */
    public function read(User $user): array
    {
        $now = new \DateTimeImmutable();
        $charactersOutput = [];
        $running = [];

        foreach ($this->characterRepository->findByUser($user) as $character) {
            $jobs = $this->jobRepository->findActiveJobsByCharacter($character);
            $charactersOutput[] = $this->characterLine($character, $jobs, $now);
            foreach ($jobs as $job) {
                if ($job->getStatus() === 'active' && $job->getEndDate() > $now) {
                    $running[] = [$character, $job];
                }
            }
        }

        return ['characters' => self::mainFirst($charactersOutput), 'timeline' => $this->timelineOf($user, $running, $now)];
    }

    /**
     * @return list<array{characterId: int, characterName: string, isMain: bool, slots: array<string, array{used: int, max: int|null}>, skillsUnknown: bool}>
     */
    public function characterSlots(User $user): array
    {
        $now = new \DateTimeImmutable();
        $charactersOutput = [];

        foreach ($this->characterRepository->findByUser($user) as $character) {
            $charactersOutput[] = $this->characterLine($character, $this->jobRepository->findActiveJobsByCharacter($character), $now);
        }

        return self::mainFirst($charactersOutput);
    }

    /**
     * @param list<array{characterId: int, characterName: string, isMain: bool, slots: array<string, array{used: int, max: int|null}>, skillsUnknown: bool}> $characters
     * @return list<array{characterId: int, characterName: string, isMain: bool, slots: array<string, array{used: int, max: int|null}>, skillsUnknown: bool}>
     */
    private static function mainFirst(array $characters): array
    {
        usort($characters, static fn (array $a, array $b): int => $a['isMain'] !== $b['isMain'] ? $b['isMain'] <=> $a['isMain'] : $a['characterName'] <=> $b['characterName']);

        return $characters;
    }

    /**
     * @param CachedIndustryJob[] $jobs
     * @return array{characterId: int, characterName: string, isMain: bool, slots: array<string, array{used: int, max: int|null}>, skillsUnknown: bool}
     */
    private function characterLine(Character $character, array $jobs, \DateTimeImmutable $now): array
    {
        $used = SlotTrackerService::usedSlotsOf($jobs, $now);
        $max = $this->skillRepository->hasCachedSkills($character)
            ? SlotTrackerService::calculateMaxSlots($this->skillRepository->findSlotSkillsForCharacter($character))
            : null;

        $slots = [];
        foreach (self::SLOT_CATEGORIES as $category) {
            $slots[$category] = ['used' => $used[$category], 'max' => $max[$category] ?? null];
        }

        return [
            'characterId' => $character->getEveCharacterId(),
            'characterName' => $character->getName(),
            'isMain' => $character->isMain(),
            'slots' => $slots,
            'skillsUnknown' => $max === null,
        ];
    }

    /**
     * @param list<array{0: Character, 1: CachedIndustryJob}> $running
     * @return list<array<string, mixed>>
     */
    private function timelineOf(User $user, array $running, \DateTimeImmutable $now): array
    {
        $jobs = array_column($running, 1);
        $typeNames = $this->typeNameResolver->findNames(array_values(array_unique(array_map(static fn (CachedIndustryJob $job): int => $job->getDisplayedTypeId(), $jobs))));
        $projectsByEsiJobId = $this->projectJobMatchRepository->findVisibleProjectsByEsiJobIds(
            $user,
            array_values(array_unique(array_map(static fn (CachedIndustryJob $job): int => $job->getJobId(), $jobs))),
        );

        $timeline = [];
        foreach ($running as [$character, $job]) {
            $matchedProject = $projectsByEsiJobId[$job->getJobId()] ?? null;
            $timeline[] = [
                'jobId' => $job->getJobId(),
                'characterName' => $character->getName(),
                'productTypeId' => $job->getDisplayedTypeId(),
                'productTypeName' => $typeNames[$job->getDisplayedTypeId()] ?? null,
                'activityType' => SlotTrackerService::getActivityType($job->getActivityId()) ?? 'unknown',
                'runs' => $job->getRuns(),
                'timeLeftSeconds' => SlotTrackerService::calculateTimeLeft($job->getEndDate(), $now),
                'endDate' => $job->getEndDate()->format(\DateTimeInterface::ATOM),
                'project' => $matchedProject === null ? null : [
                    'id' => $matchedProject->getId()->toRfc4122(),
                    'name' => $matchedProject->getName(),
                ],
            ];
        }

        usort($timeline, static fn (array $a, array $b): int => $a['endDate'] <=> $b['endDate']);

        return $timeline;
    }
}
