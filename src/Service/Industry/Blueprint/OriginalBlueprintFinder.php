<?php

declare(strict_types=1);

namespace App\Service\Industry\Blueprint;

use App\Entity\OwnedBlueprint;
use App\Entity\User;
use App\Industry\Application\OwnedBlueprintUse;
use App\Industry\Domain\BlueprintEfficiency;
use App\Industry\Domain\MaterialEfficiency;
use App\Industry\Domain\TimeEfficiency;
use App\Repository\CorpAssetVisibilityRepository;
use App\Repository\OwnedBlueprintRepository;
use App\Service\Memory\ReadScopeMemory;

class OriginalBlueprintFinder
{
    private const string BEST_USES = 'best-blueprint-uses';

    public function __construct(
        private readonly OwnedBlueprintRepository $ownedBlueprintRepository,
        private readonly CorpAssetVisibilityRepository $visibilityRepository,
        private readonly ReadScopeMemory $memory = new ReadScopeMemory(),
    ) {
    }

    /** @return list<int> */
    public function typeIdsOwnedBy(User $user): array
    {
        $typeIds = $this->ownedBlueprintRepository->findOriginalTypeIdsByCharacters($user->getCharacters()->getValues());

        $corporationId = $user->getMainCharacter()?->getCorporationId();
        if ($corporationId !== null) {
            $visibility = $this->visibilityRepository->findByCorporationId($corporationId);
            foreach ($this->ownedBlueprintRepository->findOriginalTypeIdsByCorporationId($corporationId) as $row) {
                if ($visibility?->showsBlueprintIn($row['divisionNumber'], $user) ?? true) {
                    $typeIds[] = $row['typeId'];
                }
            }
        }

        return array_values(array_unique($typeIds));
    }

    /** @return array<int, OwnedBlueprintUse> by blueprint typeId */
    public function bestUsesOwnedBy(User $user): array
    {
        return $this->memory->remember(self::BEST_USES, spl_object_id($user), fn (): array => $this->readBestUsesOwnedBy($user));
    }

    /** @return array<int, OwnedBlueprintUse> by blueprint typeId */
    private function readBestUsesOwnedBy(User $user): array
    {
        $uses = [];
        foreach ($this->ownedBlueprintRepository->findBestUsesByCharacters($user->getCharacters()->getValues()) as $row) {
            $this->keepIfBetter($uses, $row['typeId'], new OwnedBlueprintUse(
                new BlueprintEfficiency(new MaterialEfficiency($row['materialEfficiency']), new TimeEfficiency($row['timeEfficiency'])),
                $row['original'],
                $row['researcherEveCharacterId'],
            ));
        }

        $corporationId = $user->getMainCharacter()?->getCorporationId();
        if ($corporationId === null) {
            return $uses;
        }

        $visibility = $this->visibilityRepository->findByCorporationId($corporationId);
        foreach ($this->ownedBlueprintRepository->findBestUsesByCorporationId($corporationId) as $row) {
            if (!($visibility?->showsBlueprintIn($row['divisionNumber'], $user) ?? true)) {
                continue;
            }
            $this->keepIfBetter($uses, $row['typeId'], new OwnedBlueprintUse(
                new BlueprintEfficiency(new MaterialEfficiency($row['materialEfficiency']), new TimeEfficiency($row['timeEfficiency'])),
                $row['original'],
            ));
        }

        return $uses;
    }

    /** @param array<int, OwnedBlueprintUse> $uses */
    private function keepIfBetter(array &$uses, int $typeId, OwnedBlueprintUse $use): void
    {
        if (!isset($uses[$typeId]) || $use->isBetterThan($uses[$typeId])) {
            $uses[$typeId] = $use;
        }
    }

    /** @return list<OwnedBlueprint> */
    public function visibleBlueprintsOf(User $user): array
    {
        $blueprints = $this->ownedBlueprintRepository->findByCharacters($user->getCharacters()->getValues());

        $corporationId = $user->getMainCharacter()?->getCorporationId();
        if ($corporationId === null) {
            return $blueprints;
        }

        $visibility = $this->visibilityRepository->findByCorporationId($corporationId);

        return [
            ...$blueprints,
            ...array_filter(
                $this->ownedBlueprintRepository->findByCorporationId($corporationId),
                static fn (OwnedBlueprint $blueprint): bool => $visibility?->showsBlueprintIn($blueprint->getDivisionNumber(), $user) ?? true,
            ),
        ];
    }
}
