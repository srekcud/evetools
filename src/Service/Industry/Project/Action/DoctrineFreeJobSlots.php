<?php

declare(strict_types=1);

namespace App\Service\Industry\Project\Action;

use App\Entity\IndustryProject;
use App\Entity\User;
use App\Repository\CachedCharacterSkillRepository;
use App\Repository\CachedIndustryJobRepository;
use App\Repository\CharacterRepository;
use App\Service\Industry\SlotTrackerService;
use Symfony\Contracts\Service\ResetInterface;

final class DoctrineFreeJobSlots implements FreeJobSlots, ResetInterface
{
    private const string MANUFACTURING = 'manufacturing';
    private const string REACTION = 'reaction';

    /** @var array<string, list<array{eveCharacterId: int, name: string, manufacturing: int, reaction: int}>> */
    private array $slotsByViewer = [];

    public function __construct(
        private readonly CharacterRepository $characterRepository,
        private readonly CachedCharacterSkillRepository $skillRepository,
        private readonly CachedIndustryJobRepository $jobRepository,
    ) {
    }

    public function reset(): void
    {
        $this->slotsByViewer = [];
    }

    public function of(IndustryProject $project, User $viewer): FreeJobSlotsByCharacter
    {
        $producerCharacterIds = $project->getProducerCharacterIds();
        $restrictToProducers = null !== $producerCharacterIds && self::sameUser($project->getOwner(), $viewer);

        $manufacturing = [];
        $reaction = [];
        foreach ($this->slotsOf($viewer) as $character) {
            if ($restrictToProducers && !\in_array($character['eveCharacterId'], $producerCharacterIds, true)) {
                continue;
            }
            $manufacturing[$character['name']] = $character[self::MANUFACTURING];
            $reaction[$character['name']] = $character[self::REACTION];
        }

        return new FreeJobSlotsByCharacter($manufacturing, $reaction);
    }

    /**
     * @return list<array{eveCharacterId: int, name: string, manufacturing: int, reaction: int}>
     */
    private function slotsOf(User $viewer): array
    {
        $viewerKey = null === $viewer->getId() ? 'object'.spl_object_id($viewer) : $viewer->getId()->toRfc4122();
        if (isset($this->slotsByViewer[$viewerKey])) {
            return $this->slotsByViewer[$viewerKey];
        }

        $now = new \DateTimeImmutable();
        $slots = [];
        foreach ($this->characterRepository->findByUser($viewer) as $character) {
            if (!$this->skillRepository->hasCachedSkills($character)) {
                continue;
            }

            $maxSlots = SlotTrackerService::calculateMaxSlots($this->skillRepository->findSlotSkillsForCharacter($character));
            $usedSlots = [self::MANUFACTURING => 0, self::REACTION => 0];
            foreach ($this->jobRepository->findActiveJobsByCharacter($character) as $job) {
                if ('active' === $job->getStatus() && $job->getEndDate() <= $now) {
                    continue;
                }
                $category = SlotTrackerService::getSlotCategory($job->getActivityId());
                if (self::MANUFACTURING === $category || self::REACTION === $category) {
                    ++$usedSlots[$category];
                }
            }

            $slots[] = [
                'eveCharacterId' => $character->getEveCharacterId(),
                'name' => $character->getName(),
                self::MANUFACTURING => max(0, $maxSlots[self::MANUFACTURING] - $usedSlots[self::MANUFACTURING]),
                self::REACTION => max(0, $maxSlots[self::REACTION] - $usedSlots[self::REACTION]),
            ];
        }

        return $this->slotsByViewer[$viewerKey] = $slots;
    }

    private static function sameUser(User $first, User $second): bool
    {
        $firstId = $first->getId();
        $secondId = $second->getId();

        return null !== $firstId && null !== $secondId ? $firstId->equals($secondId) : $first === $second;
    }
}
