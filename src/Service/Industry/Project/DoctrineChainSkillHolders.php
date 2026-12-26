<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\CachedCharacterSkill;
use App\Entity\Character;
use App\Entity\IndustryProject;
use App\Entity\User;
use App\Industry\Domain\CharacterSkills;
use App\Repository\CachedCharacterSkillRepository;
use App\Repository\CachedIndustryJobRepository;
use App\Repository\IndustryProjectLineReservationRepository;
use App\Repository\IndustryProjectParticipantRepository;

final readonly class DoctrineChainSkillHolders implements ChainSkillHolders
{
    public function __construct(
        private CachedIndustryJobRepository $jobRepository,
        private IndustryProjectLineReservationRepository $reservationRepository,
        private IndustryProjectParticipantRepository $participantRepository,
        private CachedCharacterSkillRepository $skillRepository,
    ) {
    }

    public function assignedTo(IndustryProject $project, array $nodes): array
    {
        $charactersByNodeId = [];

        $jobIdsByNodeId = [];
        foreach ($nodes as $node) {
            foreach ($node->jobs as $job) {
                $jobIdsByNodeId[$node->id][] = $job['esiJobId'];
            }
        }
        $cachedJobs = $this->jobRepository->findByJobIds(array_merge([], ...array_values($jobIdsByNodeId)));
        foreach ($jobIdsByNodeId as $nodeId => $jobIds) {
            foreach ($jobIds as $jobId) {
                if (isset($cachedJobs[$jobId])) {
                    $charactersByNodeId[$nodeId][] = $cachedJobs[$jobId]->getCharacter();
                }
            }
        }

        foreach ($this->reservationRepository->findByProject($project) as $reservation) {
            $user = $reservation->getParticipant()->getUser();
            if ($user instanceof User) {
                $nodeId = $reservation->getBomLine()->getId()->toRfc4122();
                foreach ($user->getCharacters() as $character) {
                    $charactersByNodeId[$nodeId][] = $character;
                }
            }
        }

        $nodeIds = array_flip(array_map(static fn (ProjectChainNode $node): string => $node->id, $nodes));

        return array_map(fn (array $characters): array => $this->skillsOf($characters), array_intersect_key($charactersByNodeId, $nodeIds));
    }

    public function candidatesOf(IndustryProject $project): array
    {
        $participants = $this->participantRepository->findAcceptedGroupedByProject([$project])[$project->getId()->toRfc4122()] ?? [];

        $characters = [];
        foreach ($participants as $participant) {
            foreach ($participant->getUser()?->getCharacters() ?? [] as $character) {
                $characters[] = $character;
            }
        }

        return $this->skillsOf($characters);
    }

    /**
     * @param list<Character> $characters
     *
     * @return list<CharacterSkills>
     */
    private function skillsOf(array $characters): array
    {
        $unique = [];
        foreach ($characters as $character) {
            $unique[spl_object_id($character)] = $character;
        }

        return array_values(array_map(function (Character $character): CharacterSkills {
            $cached = $this->skillRepository->findAllSkillsForCharacter($character);

            return [] === $cached
                ? CharacterSkills::neverSynchronised()
                : CharacterSkills::synchronised(array_map(static fn (CachedCharacterSkill $skill): int => $skill->getLevel(), $cached));
        }, $unique));
    }
}
