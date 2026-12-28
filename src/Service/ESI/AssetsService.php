<?php

declare(strict_types=1);

namespace App\Service\ESI;

use App\Constant\EveConstants;
use App\Constant\NameableAssetType;
use App\Dto\AssetDto;
use App\Entity\Character;
use App\Entity\EveToken;
use App\Exception\EsiApiException;
use App\Repository\Sde\InvTypeRepository;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Repository\Sde\StaStationRepository;
use App\Service\ESI\Structure\StructureResolver;
use App\Service\TypeNameResolver;
use App\Service\UnknownTypeName;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;

class AssetsService implements ResetInterface
{
    private const int FIRST_STRUCTURE_ID = 1000000000000;
    private const int NAMES_CHUNK_SIZE = 1000;
    private const string NO_CUSTOM_NAME = 'None';
    private const int NAMES_BISECTION_CALL_BUDGET = 50;
    private const int ESI_NOT_FOUND = 404;
    private const array ESI_LIMITED_STATUS_CODES = [420, 429];

    private int $nameBatchFailures = 0;

    private int $nameBisectionCallsLeft = self::NAMES_BISECTION_CALL_BUDGET;

    private bool $nameResolutionLimited = false;

    public function __construct(
        private readonly EsiClient $esiClient,
        private readonly MapSolarSystemRepository $solarSystemRepository,
        private readonly StructureResolver $structureResolver,
        private readonly LoggerInterface $logger,
        private readonly TypeNameResolver $typeNameResolver,
        private readonly StaStationRepository $staStationRepository,
        private readonly InvTypeRepository $invTypeRepository,
    ) {
    }

    public function lastNameBatchFailures(): int
    {
        return $this->nameBatchFailures;
    }

    public function resolveSingleItemName(int $itemId, EveToken $token, ?int $characterId, ?int $corporationId): ?string
    {
        $endpoint = $this->itemNamesEndpoint($characterId, $corporationId);
        $entries = $this->esiClient->post($endpoint, [$itemId], $token);

        foreach ($entries as $entry) {
            if (!is_array($entry) || !isset($entry['name']) || !is_string($entry['name'])) {
                throw new EsiApiException('ESI returned an asset name entry without a text name', 502, $endpoint);
            }

            return $this->isCustomName($entry['name']) ? $entry['name'] : null;
        }

        return null;
    }

    /**
     * @return AssetDto[]
     */
    public function getCharacterAssets(Character $character): array
    {
        $token = $character->getEveToken();

        if ($token === null) {
            return [];
        }

        $characterId = $character->getEveCharacterId();
        $rawAssets = $this->esiClient->getPaginated("/characters/{$characterId}/assets/", $token);

        return $this->processAssets($rawAssets, $token, $characterId, null);
    }

    /**
     * @return AssetDto[]
     */
    public function getCorporationAssets(Character $character): array
    {
        $token = $character->getEveToken();

        if ($token === null) {
            return [];
        }

        $corporationId = $character->getCorporationId();
        $rawAssets = $this->esiClient->getPaginated("/corporations/{$corporationId}/assets/", $token);

        return $this->processAssets($rawAssets, $token, null, $corporationId);
    }

    /**
     * @param array<array<string, mixed>> $rawAssets
     * @return AssetDto[]
     */
    private function processAssets(array $rawAssets, mixed $token, ?int $characterId, ?int $corporationId): array
    {
        $this->nameBatchFailures = 0;

        if (empty($rawAssets)) {
            return [];
        }

        $singletonFlags = $this->singletonFlagsByItemId($rawAssets, $characterId, $corporationId);

        // Collect unique type IDs and location IDs with their types
        $typeIds = array_unique(array_column($rawAssets, 'type_id'));
        $nameableItemIds = $this->nameableItemIds($rawAssets, $singletonFlags, $typeIds);
        $rawAssetsByItemId = array_column($rawAssets, null, 'item_id');

        // Collect resolvable location IDs (skip location_type "item" — those are container/ship item_ids, not structures)
        $locationIds = [];
        $solarSystemLocationIds = [];
        $ownedStructureIds = [];
        foreach ($rawAssets as $raw) {
            $locId = $raw['location_id'];
            $locationType = $raw['location_type'] ?? '';
            if ($locationType === 'solar_system') {
                $solarSystemLocationIds[$locId] = true;
            }
            if ($locationType !== 'item' || $this->isStructureOutsideAssetList($locId, $rawAssetsByItemId)) {
                $locationIds[$locId] = true;
            }
            if ($locationType === 'item' && $this->isSolarSystemRoot($rawAssetsByItemId[$locId] ?? null)) {
                $ownedStructureIds[$locId] = true;
            }
        }

        // Get type names
        $typeNames = $this->resolveTypeNames($typeIds);

        // Get item names (custom names for containers, ships, etc.)
        $itemNames = $this->resolveItemNames($nameableItemIds, $token, $characterId, $corporationId);

        foreach (array_keys($ownedStructureIds) as $structureId) {
            if (!isset($itemNames[$structureId])) {
                $locationIds[$structureId] = true;
            }
        }
        $locationIds = array_keys($locationIds);

        // Get location info (names + solar systems)
        $locationInfo = $this->resolveLocationInfo($locationIds, $token, array_keys($solarSystemLocationIds));

        $assets = [];

        foreach ($rawAssets as $raw) {
            $typeId = $raw['type_id'];
            $locationId = $raw['location_id'];
            $itemId = $raw['item_id'];
            $info = ($raw['location_type'] ?? '') === 'item'
                ? $this->resolveContainerLocation($locationId, $rawAssetsByItemId, $locationInfo, $typeNames, $itemNames)
                : $locationInfo[$locationId] ?? null;

            $assets[] = new AssetDto(
                itemId: $itemId,
                typeId: $typeId,
                typeName: $typeNames[$typeId] ?? null,
                quantity: $raw['quantity'],
                locationId: $locationId,
                locationName: $info['name'] ?? "Location #{$locationId}",
                locationType: $raw['location_type'],
                locationFlag: $raw['location_flag'] ?? null,
                solarSystemId: $info['solar_system_id'] ?? null,
                solarSystemName: $info['solar_system_name'] ?? null,
                itemName: $itemNames[$itemId] ?? null,
                isSingleton: $singletonFlags[$itemId],
            );
        }

        return $assets;
    }

    /**
     * Locates an item stored inside a container or ship by walking the parent chain
     * up to the root station/structure, labelled "<container> — <root location>".
     * Returns null when the chain is broken or cyclic, so the caller keeps its generic fallback.
     *
     * @param array<int, array<string, mixed>> $rawAssetsByItemId
     * @param array<int, array{name: string, solar_system_id: ?int, solar_system_name: ?string}> $locationInfo
     * @param array<int, string> $typeNames
     * @param array<int, string> $itemNames
     * @return array{name: string, solar_system_id: ?int, solar_system_name: ?string}|null
     */
    private function resolveContainerLocation(
        int $containerId,
        array $rawAssetsByItemId,
        array $locationInfo,
        array $typeNames,
        array $itemNames,
    ): ?array {
        $container = $rawAssetsByItemId[$containerId] ?? null;
        if ($container === null) {
            return $locationInfo[$containerId] ?? null;
        }

        if ($this->isSolarSystemRoot($container)) {
            $ownedStructure = $this->resolveOwnedStructure($container, $locationInfo, $itemNames);

            return $ownedStructure === null ? null : ($this->assetSafetyOrigin($container, $ownedStructure) ?? $ownedStructure);
        }

        $current = $container;
        $visited = [$containerId => true];
        while (($current['location_type'] ?? '') === 'item' && isset($rawAssetsByItemId[$current['location_id']])) {
            $parentId = $current['location_id'];
            if (isset($visited[$parentId])) {
                return null;
            }
            $visited[$parentId] = true;
            $current = $rawAssetsByItemId[$parentId];
        }

        $root = $this->isSolarSystemRoot($current)
            ? $this->resolveOwnedStructure($current, $locationInfo, $itemNames)
            : $locationInfo[$current['location_id']] ?? null;
        if ($root === null) {
            return null;
        }

        $assetSafetyOrigin = $this->assetSafetyOrigin($current, $root);
        if ($assetSafetyOrigin !== null) {
            $root = $assetSafetyOrigin;
            if ($container === $current) {
                return $root;
            }
        }

        $containerTypeId = $container['type_id'];
        $containerName = $itemNames[$containerId] ?? $typeNames[$containerTypeId] ?? UnknownTypeName::label($containerTypeId);

        return [...$root, 'name' => "{$containerName} — {$root['name']}"];
    }

    /**
     * @param array<string, mixed> $topAsset
     * @param array{name: string, solar_system_id: ?int, solar_system_name: ?string} $root
     * @return array{name: string, solar_system_id: ?int, solar_system_name: ?string}|null
     */
    private function assetSafetyOrigin(array $topAsset, array $root): ?array
    {
        if (($topAsset['location_flag'] ?? null) !== EveConstants::ASSET_SAFETY_LOCATION_FLAG
            || !AssetLocationLabel::isUnknownOrigin($root['name'])
            || $root['solar_system_name'] === null
        ) {
            return null;
        }

        return [...$root, 'name' => AssetLocationLabel::assetSafety($root['solar_system_name'])];
    }

    /**
     * @param array<string, mixed>|null $asset
     */
    private function isSolarSystemRoot(?array $asset): bool
    {
        return $asset !== null && ($asset['location_type'] ?? '') === 'solar_system';
    }

    /**
     * @param array<string, mixed> $structure
     * @param array<int, array{name: string, solar_system_id: ?int, solar_system_name: ?string}> $locationInfo
     * @param array<int, string> $itemNames
     * @return array{name: string, solar_system_id: ?int, solar_system_name: ?string}|null
     */
    private function resolveOwnedStructure(array $structure, array $locationInfo, array $itemNames): ?array
    {
        $structureId = $structure['item_id'];
        $structureName = $itemNames[$structureId] ?? ($locationInfo[$structureId]['name'] ?? null);
        if ($structureName === null) {
            return null;
        }

        $systemId = $structure['location_id'];

        return [
            'name' => $structureName,
            'solar_system_id' => $systemId,
            'solar_system_name' => $locationInfo[$systemId]['solar_system_name'] ?? null,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $rawAssetsByItemId
     */
    private function isStructureOutsideAssetList(int $locationId, array $rawAssetsByItemId): bool
    {
        return $locationId >= self::FIRST_STRUCTURE_ID && !isset($rawAssetsByItemId[$locationId]);
    }

    /**
     * @param array<array<string, mixed>> $rawAssets
     * @param array<int, bool> $singletonFlags
     * @param array<int, int> $typeIds
     * @return int[]
     */
    private function nameableItemIds(array $rawAssets, array $singletonFlags, array $typeIds): array
    {
        $candidates = array_filter(
            $rawAssets,
            static fn (array $raw): bool => $singletonFlags[$raw['item_id']]
                && ($raw['location_flag'] ?? null) !== EveConstants::OFFICE_LOCATION_FLAG,
        );
        if ($candidates === []) {
            return [];
        }

        $nameableTypeIds = [];
        foreach ($this->invTypeRepository->findByTypeIds(array_values($typeIds)) as $typeId => $invType) {
            if (NameableAssetType::accepts(
                $invType->getGroup()->getCategory()->getCategoryId(),
                $invType->getGroup()->getGroupId(),
            )) {
                $nameableTypeIds[$typeId] = true;
            }
        }

        return array_column(
            array_filter($candidates, static fn (array $raw): bool => isset($nameableTypeIds[$raw['type_id']])),
            'item_id',
        );
    }

    /**
     * @param int[] $itemIds
     * @return array<int, string>
     */
    private function resolveItemNames(array $itemIds, mixed $token, ?int $characterId, ?int $corporationId): array
    {
        if (empty($itemIds)) {
            return [];
        }

        $names = [];
        $endpoint = $this->itemNamesEndpoint($characterId, $corporationId);
        $this->nameResolutionLimited = false;

        // ESI accepts up to 1000 IDs per request
        foreach (array_chunk($itemIds, self::NAMES_CHUNK_SIZE) as $chunk) {
            $this->nameBisectionCallsLeft = self::NAMES_BISECTION_CALL_BUDGET;
            if ($this->isNameResolutionLimited()) {
                ++$this->nameBatchFailures;
                continue;
            }

            $fetched = $this->fetchItemNames($endpoint, $chunk, $token);
            $names += $fetched['names'];
            if ($fetched['rejected']) {
                ++$this->nameBatchFailures;
            }
        }

        return $names;
    }

    /**
     * @param array<array<string, mixed>> $rawAssets
     * @return array<int, bool>
     */
    private function singletonFlagsByItemId(array $rawAssets, ?int $characterId, ?int $corporationId): array
    {
        $flags = [];
        foreach ($rawAssets as $raw) {
            if (!array_key_exists('is_singleton', $raw) || !is_bool($raw['is_singleton'])) {
                throw new EsiApiException(
                    "ESI asset {$raw['item_id']} has a missing or non-boolean is_singleton field",
                    502,
                    $this->assetsEndpoint($characterId, $corporationId),
                );
            }
            $flags[$raw['item_id']] = $raw['is_singleton'];
        }

        return $flags;
    }

    private function assetsEndpoint(?int $characterId, ?int $corporationId): string
    {
        return $characterId !== null
            ? "/characters/{$characterId}/assets/"
            : "/corporations/{$corporationId}/assets/";
    }

    private function itemNamesEndpoint(?int $characterId, ?int $corporationId): string
    {
        return $characterId !== null
            ? "/characters/{$characterId}/assets/names/"
            : "/corporations/{$corporationId}/assets/names/";
    }

    private function isCustomName(string $name): bool
    {
        return $name !== '' && $name !== self::NO_CUSTOM_NAME;
    }

    private function isNameResolutionLimited(): bool
    {
        return $this->nameResolutionLimited;
    }

    private function isNotFound(\Throwable $error): bool
    {
        return $error instanceof EsiApiException && $error->statusCode === self::ESI_NOT_FOUND;
    }

    private function isLimitedResponse(\Throwable $error): bool
    {
        return $error instanceof EsiApiException && \in_array($error->statusCode, self::ESI_LIMITED_STATUS_CODES, true);
    }

    /**
     * @param non-empty-array<int> $itemIds
     * @return array{names: array<int, string>, rejected: bool}
     */
    private function fetchItemNames(string $endpoint, array $itemIds, mixed $token): array
    {
        try {
            $data = $this->esiClient->post($endpoint, $itemIds, $token);
        } catch (\Throwable $e) {
            $this->logger->warning('Item names batch rejected by ESI', [
                'endpoint' => $endpoint,
                'batchSize' => count($itemIds),
                'error' => $e->getMessage(),
            ]);

            $this->nameResolutionLimited = $this->nameResolutionLimited || $this->isLimitedResponse($e);

            $names = [];
            if (count($itemIds) > 1 && $this->isNotFound($e)) {
                foreach (array_chunk($itemIds, max(1, intdiv(count($itemIds) + 1, 2))) as $half) {
                    if ($this->isNameResolutionLimited() || $this->nameBisectionCallsLeft <= 0) {
                        break;
                    }

                    --$this->nameBisectionCallsLeft;
                    $names += $this->fetchItemNames($endpoint, $half, $token)['names'];
                }
            }

            return ['names' => $names, 'rejected' => true];
        }

        $names = [];
        foreach ($data as $item) {
            // Only store non-empty names (items with custom names)
            if (!empty($item['name']) && $item['name'] !== self::NO_CUSTOM_NAME) {
                $names[$item['item_id']] = $item['name'];
            }
        }

        return ['names' => $names, 'rejected' => false];
    }

    /**
     * @param int[] $typeIds
     * @return array<int, string>
     */
    private function resolveTypeNames(array $typeIds): array
    {
        if (empty($typeIds)) {
            return [];
        }

        $names = $this->typeNameResolver->findNames($typeIds);

        $missingTypeIds = array_values(array_diff($typeIds, array_keys($names)));

        // ESI universe/names endpoint accepts up to 1000 IDs
        foreach (array_chunk($missingTypeIds, 1000) as $chunk) {
            $data = $this->esiClient->post('/universe/names/', $chunk);

            foreach ($data as $item) {
                $names[$item['id']] = $item['name'];
            }
        }

        return $names;
    }

    /**
     * @param int[] $locationIds
     * @param int[] $solarSystemLocationIds
     * @return array<int, array{name: string, solar_system_id: ?int, solar_system_name: ?string}>
     */
    private function resolveLocationInfo(array $locationIds, mixed $token, array $solarSystemLocationIds = []): array
    {
        if (empty($locationIds)) {
            return [];
        }

        $info = [];
        $solarSystemIds = [];

        // Separate station IDs (< 1000000000000) from structure IDs
        $stationIds = [];
        $structureIds = [];

        $solarSystemLocations = array_flip($solarSystemLocationIds);

        foreach ($locationIds as $id) {
            if (isset($solarSystemLocations[$id])) {
                $solarSystemIds[$id] = true;
            } elseif ($id < self::FIRST_STRUCTURE_ID) {
                $stationIds[] = $id;
            } else {
                $structureIds[] = $id;
            }
        }

        $this->structureResolver->warm($structureIds);

        // Resolve station info
        $sdeStations = $this->staStationRepository->findByStationIds($stationIds);
        foreach ($sdeStations as $stationId => $station) {
            $systemId = $station->getSolarSystem()->getSolarSystemId();
            $info[$stationId] = [
                'name' => $station->getStationName(),
                'solar_system_id' => $systemId,
                'solar_system_name' => null,
            ];
            $solarSystemIds[$systemId] = true;
        }

        foreach ($stationIds as $stationId) {
            if (isset($sdeStations[$stationId])) {
                continue;
            }

            $this->logger->warning('NPC station missing from the SDE, resolved through ESI', [
                'station_id' => $stationId,
            ]);

            try {
                $data = $this->esiClient->get("/universe/stations/{$stationId}/");
                $info[$stationId] = [
                    'name' => $data['name'],
                    'solar_system_id' => $data['system_id'] ?? null,
                    'solar_system_name' => null,
                ];
                if (isset($data['system_id'])) {
                    $solarSystemIds[$data['system_id']] = true;
                }
            } catch (\Throwable) {
                // Try universe/names as fallback
                try {
                    $data = $this->esiClient->post('/universe/names/', [$stationId]);
                    $info[$stationId] = [
                        'name' => $data[0]['name'] ?? "Station #{$stationId}",
                        'solar_system_id' => null,
                        'solar_system_name' => null,
                    ];
                } catch (\Throwable) {
                    $info[$stationId] = [
                        'name' => "Station #{$stationId}",
                        'solar_system_id' => null,
                        'solar_system_name' => null,
                    ];
                }
            }
        }

        // Resolve structure info (requires token)
        foreach ($structureIds as $structureId) {
            $resolved = $this->resolveStructure($structureId, $token);
            $info[$structureId] = $resolved;
            if ($resolved['solar_system_id'] !== null) {
                $solarSystemIds[$resolved['solar_system_id']] = true;
            }
        }

        // Resolve solar system names
        if (!empty($solarSystemIds)) {
            $systemNames = $this->resolveSolarSystemNames(array_keys($solarSystemIds));
            foreach (array_keys($solarSystemLocations) as $systemId) {
                $info[$systemId] = [
                    'name' => $systemNames[$systemId] ?? "Solar system #{$systemId}",
                    'solar_system_id' => $systemId,
                    'solar_system_name' => null,
                ];
            }
            foreach ($info as $locationId => &$locationInfo) {
                if ($locationInfo['solar_system_id'] !== null) {
                    $locationInfo['solar_system_name'] = $systemNames[$locationInfo['solar_system_id']] ?? null;
                }
            }
            unset($locationInfo);
        }

        foreach ($info as $locationId => $resolvedLocation) {
            if (trim($resolvedLocation['name']) === '') {
                $info[$locationId]['name'] = $locationId < self::FIRST_STRUCTURE_ID
                    ? AssetLocationLabel::unknownStation($resolvedLocation['solar_system_name'])
                    : AssetLocationLabel::unknownStructure($resolvedLocation['solar_system_name']);
            }
        }

        return $info;
    }

    /**
     * @param int[] $systemIds
     * @return array<int, string>
     */
    private function resolveSolarSystemNames(array $systemIds): array
    {
        if (empty($systemIds)) {
            return [];
        }

        $names = [];

        // Use SDE data for solar system names
        foreach ($systemIds as $systemId) {
            $solarSystem = $this->solarSystemRepository->findBySolarSystemId($systemId);
            if ($solarSystem !== null) {
                $names[$systemId] = $solarSystem->getSolarSystemName();
            }
        }

        return $names;
    }

    /**
     * @return array{name: string, solar_system_id: ?int, solar_system_name: ?string, owner_id: ?int, type_id: ?int}
     */
    private function resolveStructure(int $structureId, mixed $token): array
    {
        $resolution = $this->structureResolver->resolve($structureId, $token instanceof EveToken ? $token : null);

        $unresolvedName = EveConstants::UNRESOLVED_STRUCTURE_NAME_PREFIX . $structureId;

        return [
            'name' => $resolution->hasAnswered() ? ($resolution->name ?? '') : $unresolvedName,
            'solar_system_id' => $resolution->solarSystemId,
            'solar_system_name' => null,
            'owner_id' => $resolution->ownerCorporationId,
            'type_id' => $resolution->typeId,
        ];
    }

    public function reset(): void
    {
        $this->nameBatchFailures = 0;
        $this->nameBisectionCallsLeft = self::NAMES_BISECTION_CALL_BUDGET;
        $this->nameResolutionLimited = false;
    }
}
