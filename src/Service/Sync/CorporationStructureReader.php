<?php

declare(strict_types=1);

namespace App\Service\Sync;

use App\Entity\Character;
use App\Exception\EsiApiException;
use App\Exception\EveAuthRequiredException;
use App\Service\ESI\EsiClient;
use Psr\Log\LoggerInterface;

final readonly class CorporationStructureReader
{
    public function __construct(
        private EsiClient $esiClient,
        private EsiStructureFields $fields,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @return list<CorporationStructureSnapshot>|null null when the structures cannot be read
     */
    public function read(int $corporationId, Character $reader): ?array
    {
        try {
            $rawStructures = $this->esiClient->getPaginated(sprintf('/corporations/%d/structures/', $corporationId), $reader->getEveToken());
        } catch (EsiApiException|EveAuthRequiredException $e) {
            $this->logger->warning('Corporation structures unreadable, refinery names stay unknown', [
                'corporation_id' => $corporationId,
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        $structures = [];
        foreach ($rawStructures as $raw) {
            if (!is_array($raw) || !is_int($raw['structure_id'] ?? null)) {
                continue;
            }
            $structures[$raw['structure_id']] = new CorporationStructureSnapshot(
                $raw['structure_id'],
                is_string($raw['name'] ?? null) ? $raw['name'] : null,
                is_int($raw['type_id'] ?? null) ? $raw['type_id'] : null,
                is_int($raw['system_id'] ?? null) ? $raw['system_id'] : null,
                is_string($raw['state'] ?? null) ? $raw['state'] : null,
                $this->fields->fuelExpiresAt($raw),
                $this->fields->offlineServiceNames($raw),
            );
        }

        return array_values($structures);
    }
}
