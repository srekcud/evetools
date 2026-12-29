<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\Character;
use App\Entity\IndustryProject;
use App\Entity\User;
use App\Enum\ProjectStatus;
use Symfony\Component\Uid\Uuid;

final readonly class ProjectInventionInventorChoice
{
    private const string REMOVAL = '';

    public function __construct(private IndustryProjectService $projectService)
    {
    }

    /**
     * @throws \InvalidArgumentException when the choice is refused: nothing is changed
     */
    public function change(IndustryProject $project, User $actor, string $characterId): void
    {
        $previous = $project->getInventionInventor();
        $requested = self::REMOVAL === $characterId ? null : $this->characterOf($actor, $characterId);
        if ($requested === $previous) {
            return;
        }

        $project->chooseInventionInventor($requested);

        try {
            $this->projectService->buildBom($project, $project->getOwner(), refuseToDropWorkedLines: ProjectStatus::Draft !== $project->getStatus());
        } catch (\RuntimeException $e) {
            $project->chooseInventionInventor($previous);

            throw new \InvalidArgumentException($e->getMessage(), 0, $e);
        }
    }

    private function characterOf(User $actor, string $characterId): Character
    {
        if (!Uuid::isValid($characterId)) {
            throw new \InvalidArgumentException('The inventor must be identified by the uuid of one of your characters.');
        }

        $wanted = Uuid::fromString($characterId)->toRfc4122();
        foreach ($actor->getCharacters() as $character) {
            if ($character->getId()?->toRfc4122() === $wanted) {
                return $character;
            }
        }

        throw new \InvalidArgumentException('The inventor must be one of your characters.');
    }
}
