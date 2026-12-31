<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Constant\EveConstants;
use App\Entity\CachedAsset;
use App\Entity\CachedIndustryJob;
use App\Entity\Character;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectJobMatch;
use App\Enum\IndustryActivityType;
use App\Industry\Application\FacilityNames;
use App\Repository\CachedAssetRepository;
use App\Repository\CachedIndustryJobRepository;
use App\Repository\CorpAssetVisibilityRepository;

class ProjectJobLocationResolver
{
    private const string KIND_CONTAINER = 'container';
    private const string KIND_HANGAR = 'hangar';

    private const string STATUS_INSIDE = 'inside';
    private const string STATUS_OUTSIDE = 'outside';
    private const string STATUS_UNKNOWN = 'unknown';

    private const array ACTIVITIES_KEEPING_THEIR_BLUEPRINT = [
        IndustryActivityType::Copying->value,
        IndustryActivityType::ResearchMaterial->value,
        IndustryActivityType::ResearchTime->value,
    ];

    private const string REASON_LOCATION_MISSING = 'location_missing';
    private const string REASON_ASSETS_NOT_SYNCED = 'assets_not_synced';
    private const string REASON_LOCATION_UNRESOLVED = 'location_unresolved';
    private const string REASON_CORPORATION_DIVISION_HIDDEN = 'corporation_division_hidden';
    private const string REASON_OTHER_CORPORATION_CONTAINER = 'other_corporation_container';

    public function __construct(
        private readonly CachedIndustryJobRepository $jobRepository,
        private readonly CachedAssetRepository $assetRepository,
        private readonly ProjectContainerService $containerService,
        private readonly FacilityNames $facilityNames,
        private readonly CorpAssetVisibilityRepository $visibilityRepository,
    ) {
    }

    /**
     * @param list<IndustryProjectJobMatch> $matches
     *
     * @return array<int, array{blueprint: array<string, mixed>, output: array<string, mixed>, blueprintConsumed: bool}> indexed by ESI job id, absent when the cached job is gone
     */
    public function locationsOf(IndustryProject $project, array $matches): array
    {
        $jobs = $this->jobRepository->findByJobIds(array_map(
            static fn (IndustryProjectJobMatch $match): int => $match->getEsiJobId(),
            $matches,
        ));
        if ($jobs === []) {
            return [];
        }

        $locationIds = $this->locationIdsOf($jobs);
        $scope = $this->containerService->containerScopeOf($project, $locationIds);
        $characters = $this->charactersOf($jobs);
        $personalAssets = $this->assetRepository->findPersonalOfCharactersByItemIds($characters, $locationIds);
        $unresolvedByCorporation = $this->unresolvedByCorporation($jobs, $scope, $personalAssets);
        $corporationAssets = $this->corporationAssetsByCorporation($unresolvedByCorporation);
        $personalLocationNames = $this->assetRepository->findPersonalLocationNamesOfCharacters(
            $characters,
            $this->flatten($unresolvedByCorporation),
        );
        $ownerCorporationId = $project->getOwner()->getCorporationId();
        $resolution = [
            'scope' => $scope,
            'ownerCorporationId' => $ownerCorporationId,
            'sharesHiddenDivisions' => $this->sharesHiddenDivisions($ownerCorporationId),
            'personalAssets' => $personalAssets,
            'corporationAssets' => $corporationAssets,
            'personalLocationNames' => $personalLocationNames,
        ];

        $locations = [];
        foreach ($jobs as $jobId => $job) {
            $locations[$jobId] = [
                'blueprint' => $this->sideOf($job->getBlueprintLocationId(), $job, $resolution, $resolution['sharesHiddenDivisions']),
                'output' => $this->sideOf($job->getOutputLocationId(), $job, $resolution, false),
                'blueprintConsumed' => !\in_array($job->getActivityId(), self::ACTIVITIES_KEEPING_THEIR_BLUEPRINT, true),
            ];
        }

        return $locations;
    }

    private function keyOf(Character $character): string
    {
        $id = $character->getId();
        if ($id === null) {
            throw new \LogicException('A job pilot must be a persisted character.');
        }

        return $id->toRfc4122();
    }

    /**
     * @param array<int, CachedIndustryJob> $jobs
     *
     * @return list<Character>
     */
    private function charactersOf(array $jobs): array
    {
        $characters = [];
        foreach ($jobs as $job) {
            $character = $job->getCharacter();
            $characters[$this->keyOf($character)] = $character;
        }

        return array_values($characters);
    }

    /**
     * @param array<int, CachedIndustryJob> $jobs
     *
     * @return list<int>
     */
    private function locationIdsOf(array $jobs): array
    {
        $locationIds = [];
        foreach ($jobs as $job) {
            foreach ([$job->getBlueprintLocationId(), $job->getOutputLocationId()] as $locationId) {
                if ($locationId !== null) {
                    $locationIds[] = $locationId;
                }
            }
        }

        return array_values(array_unique($locationIds));
    }

    /**
     * @param array<int, CachedIndustryJob>          $jobs
     * @param array<string, array<int, CachedAsset>> $personalAssets
     *
     * @return array<int, array<int, int>> location ids neither visible to the owner nor personal to the pilot, indexed by pilot corporation id
     */
    private function unresolvedByCorporation(array $jobs, ProjectContainerScope $scope, array $personalAssets): array
    {
        $unresolvedByCorporation = [];
        foreach ($jobs as $job) {
            $characterUuid = $this->keyOf($job->getCharacter());
            foreach ([$job->getBlueprintLocationId(), $job->getOutputLocationId()] as $locationId) {
                if ($locationId === null || isset($scope->visibleAssetsByItemId[$locationId]) || isset($personalAssets[$characterUuid][$locationId])) {
                    continue;
                }
                $unresolvedByCorporation[$job->getCharacter()->getCorporationId()][$locationId] = $locationId;
            }
        }

        return $unresolvedByCorporation;
    }

    /**
     * @param array<int, array<int, int>> $unresolvedByCorporation
     *
     * @return list<int>
     */
    private function flatten(array $unresolvedByCorporation): array
    {
        $locationIds = [];
        foreach ($unresolvedByCorporation as $unresolved) {
            foreach ($unresolved as $locationId) {
                $locationIds[$locationId] = $locationId;
            }
        }

        return array_values($locationIds);
    }

    /**
     * @param array<int, array<int, int>> $unresolvedByCorporation
     *
     * @return array<int, array<int, CachedAsset>> corporation assets of the pilot corporation indexed by corporation id then item id
     */
    private function corporationAssetsByCorporation(array $unresolvedByCorporation): array
    {
        $corporationAssets = [];
        foreach ($unresolvedByCorporation as $corporationId => $locationIds) {
            $corporationAssets[$corporationId] = $this->assetRepository->findCorporationByItemIds($corporationId, array_values($locationIds));
        }

        return $corporationAssets;
    }

    /**
     * @param array{scope: ProjectContainerScope, ownerCorporationId: ?int, sharesHiddenDivisions: bool, personalAssets: array<string, array<int, CachedAsset>>, corporationAssets: array<int, array<int, CachedAsset>>, personalLocationNames: array<string, array<int, string>>} $resolution
     *
     * @return array<string, mixed>
     */
    private function sideOf(?int $locationId, CachedIndustryJob $job, array $resolution, bool $namesHiddenDivisionContainer): array
    {
        if ($locationId === null) {
            return $this->side(null, null, null, null, self::STATUS_UNKNOWN, self::REASON_LOCATION_MISSING);
        }

        $scope = $resolution['scope'];
        $character = $job->getCharacter();
        $characterUuid = $this->keyOf($character);
        $pilotCorporationId = $character->getCorporationId();

        $asset = $scope->visibleAssetsByItemId[$locationId] ?? $resolution['personalAssets'][$characterUuid][$locationId] ?? null;
        if ($asset !== null) {
            return $this->containerSide($locationId, $asset, $scope);
        }

        $corporationAsset = $resolution['corporationAssets'][$pilotCorporationId][$locationId] ?? null;
        if ($corporationAsset !== null) {
            if ($corporationAsset->getLocationFlag() === EveConstants::OFFICE_LOCATION_FLAG) {
                $officeName = $this->facilityNames->nameOf($corporationAsset->getLocationId()) ?? $corporationAsset->getLocationName();

                return $this->side($locationId, self::KIND_HANGAR, $officeName, null, self::STATUS_OUTSIDE, null);
            }

            $hiddenContainerReason = $this->hiddenContainerReason($scope, $resolution['ownerCorporationId'], $pilotCorporationId);
            if ($hiddenContainerReason === self::REASON_CORPORATION_DIVISION_HIDDEN && $namesHiddenDivisionContainer) {
                return $this->side($locationId, self::KIND_CONTAINER, $corporationAsset->getItemName() ?? $corporationAsset->getTypeName(), $corporationAsset->getDivisionName(), self::STATUS_OUTSIDE, null);
            }

            return $this->side($locationId, null, null, null, self::STATUS_UNKNOWN, $hiddenContainerReason);
        }

        $facilityName = $this->facilityNames->nameOf($locationId);
        if ($facilityName !== null) {
            return $this->side($locationId, self::KIND_HANGAR, $facilityName, null, self::STATUS_OUTSIDE, null);
        }

        $personalLocationName = $resolution['personalLocationNames'][$characterUuid][$locationId] ?? null;
        if ($personalLocationName !== null) {
            return $this->side($locationId, self::KIND_HANGAR, $personalLocationName, null, self::STATUS_OUTSIDE, null);
        }

        return $this->side($locationId, null, null, null, self::STATUS_UNKNOWN, $this->unresolvedReason($job));
    }

    private function sharesHiddenDivisions(?int $ownerCorporationId): bool
    {
        if ($ownerCorporationId === null) {
            return false;
        }

        return $this->visibilityRepository->findByCorporationId($ownerCorporationId)?->sharesBlueprintsOfHiddenDivisions() === true;
    }

    private function hiddenContainerReason(ProjectContainerScope $scope, ?int $ownerCorporationId, int $pilotCorporationId): ?string
    {
        if (!$scope->isKnown()) {
            return $scope->unknownReason;
        }

        return $ownerCorporationId === $pilotCorporationId ? self::REASON_CORPORATION_DIVISION_HIDDEN : self::REASON_OTHER_CORPORATION_CONTAINER;
    }

    /**
     * @return array<string, mixed>
     */
    private function containerSide(int $locationId, CachedAsset $asset, ProjectContainerScope $scope): array
    {
        $name = $asset->getItemName() ?? $asset->getTypeName();
        if (!$scope->isKnown()) {
            return $this->side($locationId, self::KIND_CONTAINER, $name, $asset->getDivisionName(), self::STATUS_UNKNOWN, $scope->unknownReason);
        }

        $status = $scope->contains($locationId) ? self::STATUS_INSIDE : self::STATUS_OUTSIDE;

        return $this->side($locationId, self::KIND_CONTAINER, $name, $asset->getDivisionName(), $status, null);
    }

    private function unresolvedReason(CachedIndustryJob $job): string
    {
        $character = $job->getCharacter();
        $hasAssets = $this->assetRepository->hasCharacterAssets($character)
            || $this->assetRepository->hasCorporationAssets($character->getCorporationId());

        return $hasAssets ? self::REASON_LOCATION_UNRESOLVED : self::REASON_ASSETS_NOT_SYNCED;
    }

    /**
     * @return array<string, mixed>
     */
    private function side(?int $locationId, ?string $kind, ?string $name, ?string $divisionName, string $status, ?string $unknownReason): array
    {
        return [
            'locationId' => $locationId,
            'kind' => $kind,
            'name' => $name,
            'divisionName' => $divisionName,
            'status' => $status,
            'unknownReason' => $unknownReason,
        ];
    }
}
