<?php

declare(strict_types=1);

namespace App\Service\ESI\Structure;

use App\Constant\EveConstants;
use App\Entity\CachedStructure;
use App\Entity\EveToken;
use App\Enum\StructureResolutionStatus;
use App\Exception\EsiApiException;
use App\Exception\EveAuthRequiredException;
use App\Repository\CachedStructureRepository;
use App\Service\ESI\EsiClient;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;

final class StructureResolver implements ResetInterface
{
    private const string UNRESOLVED_RETRY_DELAY = '6 hours';
    private const int FORBIDDEN = 403;
    private const int NOT_FOUND = 404;
    private const array RATE_LIMITED = [420, 429];

    /** @var array<int, StructureResolution> */
    private array $resolvedInMemory = [];

    /** @var array<int, CachedStructure> */
    private array $persistedRows = [];

    public function __construct(
        private readonly EsiClient $esiClient,
        private readonly CachedStructureRepository $cachedStructureRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function fetch(int $structureId, ?EveToken $token): StructureResolution
    {
        if (null === $token) {
            return StructureResolution::unresolved(StructureResolutionStatus::Unavailable);
        }

        $endpoint = sprintf('/universe/structures/%d/', $structureId);

        try {
            $data = $this->esiClient->get($endpoint, $token);
        } catch (EsiApiException $answer) {
            $status = $this->statusOfRefusal($answer, $endpoint);
            $this->logger->debug('Structure not resolved', ['structureId' => $structureId, 'status' => $status->value, 'error' => $answer->getMessage()]);

            return StructureResolution::unresolved($status);
        } catch (EveAuthRequiredException|\RuntimeException|\JsonException $failure) {
            $this->logger->debug('Structure not resolved', ['structureId' => $structureId, 'status' => StructureResolutionStatus::Unavailable->value, 'error' => $failure->getMessage()]);

            return StructureResolution::unresolved(StructureResolutionStatus::Unavailable);
        }

        $name = $data['name'] ?? null;
        $solarSystemId = isset($data['solar_system_id']) ? (int) $data['solar_system_id'] : null;
        $ownerCorporationId = isset($data['owner_id']) ? (int) $data['owner_id'] : null;
        $typeId = isset($data['type_id']) ? (int) $data['type_id'] : null;

        if (!is_string($name) || '' === trim($name)) {
            return StructureResolution::unnamed($solarSystemId, $ownerCorporationId, $typeId);
        }

        return StructureResolution::resolved($name, $solarSystemId, $ownerCorporationId, $typeId);
    }

    public function resolve(int $structureId, ?EveToken $token): StructureResolution
    {
        if (isset($this->resolvedInMemory[$structureId])) {
            return $this->resolvedInMemory[$structureId];
        }

        $row = $this->rowOf($structureId);
        if (null !== $row && !$this->isUnresolved($row)) {
            return $this->resolvedInMemory[$structureId] = $this->resolutionOf($row);
        }

        if (null !== $row && !$this->isRetryDue($row)) {
            return StructureResolution::unresolved(StructureResolutionStatus::Unavailable);
        }

        $fetched = $this->fetch($structureId, $token);
        if ($fetched->hasAnswered()) {
            $this->store($structureId, $fetched, $row);

            return $fetched;
        }

        $this->logger->warning('Could not resolve structure', ['structureId' => $structureId]);
        $unresolvedRow = $row ?? $this->persistUnresolved($structureId);
        if (null !== $token) {
            $unresolvedRow->setLastResolutionAttemptAt(new \DateTimeImmutable());
        }

        return $fetched;
    }

    /** @param list<int> $structureIds */
    public function warm(array $structureIds): void
    {
        foreach ($this->cachedStructureRepository->findByStructureIds($structureIds) as $structureId => $row) {
            if (!$this->isUnresolved($row)) {
                $this->resolvedInMemory[$structureId] = $this->resolutionOf($row);
            }
        }
    }

    public function remember(int $structureId, StructureResolution $resolution): void
    {
        if (!$resolution->hasAnswered()) {
            throw new \LogicException('Only a structure that answered can be remembered.');
        }

        $this->store($structureId, $resolution, $this->rowOf($structureId));
    }

    public function reset(): void
    {
        $this->resolvedInMemory = [];
        $this->persistedRows = [];
    }

    private function store(int $structureId, StructureResolution $resolution, ?CachedStructure $existingRow): void
    {
        $this->resolvedInMemory[$structureId] = $resolution;

        $row = $existingRow ?? $this->persistRow((new CachedStructure())->setStructureId($structureId));

        $row->setName($resolution->name ?? '')
            ->setSolarSystemId($resolution->solarSystemId)
            ->setOwnerCorporationId($resolution->ownerCorporationId)
            ->setTypeId($resolution->typeId);
    }

    private function statusOfRefusal(EsiApiException $answer, string $endpoint): StructureResolutionStatus
    {
        if (in_array($answer->statusCode, self::RATE_LIMITED, true) || str_contains($answer->getMessage(), 'Error limited')) {
            return StructureResolutionStatus::RateLimited;
        }

        if ($endpoint !== $answer->endpoint) {
            return StructureResolutionStatus::Unavailable;
        }

        return match ($answer->statusCode) {
            self::FORBIDDEN => StructureResolutionStatus::NoAccess,
            self::NOT_FOUND => StructureResolutionStatus::NotFound,
            default => StructureResolutionStatus::Unavailable,
        };
    }

    private function persistUnresolved(int $structureId): CachedStructure
    {
        return $this->persistRow(
            (new CachedStructure())
                ->setStructureId($structureId)
                ->setName(EveConstants::UNRESOLVED_STRUCTURE_NAME_PREFIX . $structureId),
        );
    }

    private function persistRow(CachedStructure $row): CachedStructure
    {
        $this->entityManager->persist($row);

        return $this->persistedRows[$row->getStructureId()] = $row;
    }

    private function rowOf(int $structureId): ?CachedStructure
    {
        return $this->persistedRows[$structureId] ?? $this->cachedStructureRepository->findByStructureId($structureId);
    }

    private function isUnresolved(CachedStructure $row): bool
    {
        return str_starts_with($row->getName(), EveConstants::UNRESOLVED_STRUCTURE_NAME_PREFIX);
    }

    private function isRetryDue(CachedStructure $row): bool
    {
        $lastAttemptAt = $row->getLastResolutionAttemptAt();

        return null === $lastAttemptAt
            || $lastAttemptAt->modify('+' . self::UNRESOLVED_RETRY_DELAY) <= new \DateTimeImmutable();
    }

    private function resolutionOf(CachedStructure $row): StructureResolution
    {
        if ('' === trim($row->getName())) {
            return StructureResolution::unnamed($row->getSolarSystemId(), $row->getOwnerCorporationId(), $row->getTypeId());
        }

        return StructureResolution::resolved(
            $row->getName(),
            $row->getSolarSystemId(),
            $row->getOwnerCorporationId(),
            $row->getTypeId(),
        );
    }
}
