<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectContribution;
use App\Entity\IndustryProjectParticipant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

class UnclaimedStockBulkAllocator
{
    public function __construct(
        private readonly UnclaimedStockLines $unclaimedStockLines,
        private readonly UnclaimedStockGuard $unclaimedStockGuard,
        private readonly ProjectContributionService $contributionService,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function assignAll(IndustryProject $project, IndustryProjectParticipant $recipient, User $owner): UnclaimedStockBulkAllocation
    {
        $lines = $this->linesToAllocateOf($project);
        $bomLinesById = $this->bomLinesById($project);

        $assignable = [];
        $skipped = [];
        foreach ($lines as $line) {
            $bomLine = $bomLinesById[$line->bomLineId];
            if (null === $bomLine->getLaunchPrice()) {
                $skipped[] = $line;

                continue;
            }
            $assignable[] = [$line, $bomLine];
        }

        if ([] === $assignable) {
            throw new \DomainException('No unclaimed line has a launch price: nothing can be assigned.');
        }

        $contributions = $this->entityManager->wrapInTransaction(
            fn (): array => array_map(
                fn (array $pair): IndustryProjectContribution => $this->allocateLine($pair[0], $pair[1], fn (IndustryProjectBomLine $bomLine, int $quantity): IndustryProjectContribution => $this->contributionService->assignUnclaimedStock($recipient, $bomLine, $quantity, $owner)),
                $assignable,
            ),
        );

        return new UnclaimedStockBulkAllocation($contributions, $skipped);
    }

    public function donateAll(IndustryProject $project, User $owner): UnclaimedStockBulkAllocation
    {
        $lines = $this->linesToAllocateOf($project);
        $bomLinesById = $this->bomLinesById($project);
        $ownerParticipant = $project->getOwnerParticipant();

        $contributions = $this->entityManager->wrapInTransaction(
            fn (): array => array_map(
                fn (UnclaimedStockLine $line): IndustryProjectContribution => $this->allocateLine($line, $bomLinesById[$line->bomLineId], fn (IndustryProjectBomLine $bomLine, int $quantity): IndustryProjectContribution => $this->contributionService->donateUnclaimedStock($ownerParticipant, $bomLine, $quantity, $owner)),
                $lines,
            ),
        );

        return new UnclaimedStockBulkAllocation($contributions, []);
    }

    /**
     * @param callable(IndustryProjectBomLine, int): IndustryProjectContribution $allocate
     */
    private function allocateLine(UnclaimedStockLine $line, IndustryProjectBomLine $bomLine, callable $allocate): IndustryProjectContribution
    {
        $this->unclaimedStockGuard->assertWithin($bomLine, $line->quantity);

        return $allocate($bomLine, $line->quantity);
    }

    /**
     * @return list<UnclaimedStockLine>
     */
    private function linesToAllocateOf(IndustryProject $project): array
    {
        $lines = $this->unclaimedStockLines->of($project);
        if ([] === $lines) {
            throw new \DomainException('The project has no unclaimed stock to allocate.');
        }

        return $lines;
    }

    /**
     * @return array<string, IndustryProjectBomLine>
     */
    private function bomLinesById(IndustryProject $project): array
    {
        $bomLinesById = [];
        foreach ($project->getBomItems() as $bomLine) {
            $bomLinesById[$bomLine->getId()->toRfc4122()] = $bomLine;
        }

        return $bomLinesById;
    }
}
