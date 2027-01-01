<?php

declare(strict_types=1);

namespace App\State\Provider\Mining;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Mining\CorporationStructuresResource;
use App\Entity\CorporationStructure;
use App\Enum\StructureFuelStage;
use App\Industry\Application\StructureHealthAssessor;
use App\Repository\CorporationMiningSyncStateRepository;
use App\Repository\CorporationStructureRepository;
use App\Repository\Sde\InvTypeRepository;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Mining\CorporationMiningSyncAccess;
use Symfony\Component\Clock\ClockInterface;

/**
 * @implements ProviderInterface<CorporationStructuresResource>
 */
final readonly class CorporationStructuresProvider implements ProviderInterface
{
    private const int SECONDS_PER_DAY = 86_400;

    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private CorporationStructureRepository $structureRepository,
        private CorporationMiningSyncStateRepository $syncStateRepository,
        private InvTypeRepository $typeRepository,
        private MapSolarSystemRepository $solarSystemRepository,
        private StructureHealthAssessor $healthAssessor,
        private CorporationMiningSyncAccess $syncAccess,
        private ClockInterface $clock,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): CorporationStructuresResource
    {
        $user = $this->authenticatedUser->require();
        $now = $this->clock->now();

        $structuresByCorporation = [];
        foreach ($user->getPlayerCorporationIds() as $corporationId) {
            $structuresByCorporation[$corporationId] = $this->structureRepository->findBy(['corporationId' => $corporationId]);
        }

        $allStructures = array_merge(...array_values($structuresByCorporation));
        $typeNames = $this->typeRepository->findNamesByTypeIds($this->distinctIds(array_map(static fn (CorporationStructure $structure): ?int => $structure->getTypeId(), $allStructures)));
        $systems = $this->solarSystemRepository->findWithRegionBySolarSystemIds($this->distinctIds(array_map(static fn (CorporationStructure $structure): ?int => $structure->getSystemId(), $allStructures)));

        $resource = new CorporationStructuresResource();
        $resource->corporations = array_map(
            fn (int $corporationId, array $structures): array => $this->corporationEntry($corporationId, $structures, $typeNames, $systems, $now),
            array_keys($structuresByCorporation),
            $structuresByCorporation,
        );

        return $resource;
    }

    /**
     * @param list<CorporationStructure>                                   $structures
     * @param array<int, string>                                           $typeNames
     * @param array<int, array{solarSystemName: string}>                   $systems
     *
     * @return array{corporationId: int, access: string, lastSuccessAt: ?string, structures: list<array<string, mixed>>}
     */
    private function corporationEntry(int $corporationId, array $structures, array $typeNames, array $systems, \DateTimeImmutable $now): array
    {
        $state = $this->syncStateRepository->findOneBy(['corporationId' => $corporationId]);

        $views = array_map(
            fn (CorporationStructure $structure): array => $this->structureView($structure, $typeNames, $systems, $now),
            $structures,
        );
        usort($views, static fn (array $left, array $right): int => [$left['fuelDays'] === null, $left['fuelDays'], $left['structureId']] <=> [$right['fuelDays'] === null, $right['fuelDays'], $right['structureId']]);

        return [
            'corporationId' => $corporationId,
            'access' => $this->syncAccess->of($state),
            'lastSuccessAt' => $this->formatTime($state?->getLastSuccessAt()),
            'structures' => $views,
        ];
    }

    /**
     * @param array<int, string>                         $typeNames
     * @param array<int, array{solarSystemName: string}> $systems
     *
     * @return array<string, mixed>
     */
    private function structureView(CorporationStructure $structure, array $typeNames, array $systems, \DateTimeImmutable $now): array
    {
        $fuelExpiresAt = $structure->getFuelExpiresAt();
        $health = $this->healthAssessor->assess($fuelExpiresAt, $structure->getOfflineServiceNames(), $now);
        $typeId = $structure->getTypeId();
        $systemId = $structure->getSystemId();

        return [
            'structureId' => $structure->getStructureId(),
            'name' => $structure->getName(),
            'typeId' => $typeId,
            'typeName' => $typeId === null ? null : ($typeNames[$typeId] ?? null),
            'solarSystemId' => $systemId,
            'solarSystemName' => $systemId === null ? null : ($systems[$systemId]['solarSystemName'] ?? null),
            'state' => $structure->getState(),
            'health' => $health->state->value,
            'fuelDays' => $health->fuelDays,
            'fuelExpiresAt' => $this->formatTime($fuelExpiresAt),
            'offlineServiceNames' => $structure->getOfflineServiceNames(),
            'stage' => $fuelExpiresAt === null ? null : StructureFuelStage::fromFuelDays(($fuelExpiresAt->getTimestamp() - $now->getTimestamp()) / self::SECONDS_PER_DAY)?->value,
        ];
    }

    /**
     * @param list<?int> $ids
     *
     * @return list<int>
     */
    private function distinctIds(array $ids): array
    {
        return array_values(array_unique(array_filter($ids, static fn (?int $id): bool => $id !== null)));
    }

    private function formatTime(?\DateTimeImmutable $time): ?string
    {
        return $time?->setTimezone(new \DateTimeZone('UTC'))->format(\DateTimeInterface::ATOM);
    }
}
