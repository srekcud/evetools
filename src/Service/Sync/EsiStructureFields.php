<?php

declare(strict_types=1);

namespace App\Service\Sync;

use Psr\Log\LoggerInterface;

final readonly class EsiStructureFields
{
    private const array OFFLINE_SERVICE_STATES = ['offline', 'cleanup'];
    private const string ESI_TIME_FORMAT = 'Y-m-d\TH:i:sp';

    public function __construct(private LoggerInterface $logger)
    {
    }

    /**
     * @param array<mixed> $esiStructure
     */
    public function fuelExpiresAt(array $esiStructure): ?\DateTimeImmutable
    {
        $raw = $esiStructure['fuel_expires'] ?? null;
        if (!\is_string($raw)) {
            return null;
        }

        $time = \DateTimeImmutable::createFromFormat(self::ESI_TIME_FORMAT, $raw);
        if ($time === false) {
            $this->logger->warning('Structure fuel expiry unreadable', ['structure_id' => $esiStructure['structure_id'] ?? null, 'value' => $raw]);

            return null;
        }

        return $time;
    }

    /**
     * @param array<mixed> $esiStructure
     *
     * @return list<string>
     */
    public function offlineServiceNames(array $esiStructure): array
    {
        $services = $esiStructure['services'] ?? [];
        if (!\is_array($services)) {
            return [];
        }

        $offline = [];
        foreach ($services as $service) {
            if (\is_array($service) && \is_string($service['name'] ?? null) && \in_array($service['state'] ?? null, self::OFFLINE_SERVICE_STATES, true)) {
                $offline[] = $service['name'];
            }
        }

        return $offline;
    }
}
