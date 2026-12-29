<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Esi;

use App\Exception\EsiApiException;
use App\Service\ESI\EsiClient;

final readonly class EsiPublicFetch
{
    /**
     * @return array<mixed>
     */
    public static function get(EsiClient $esiClient, string $endpoint): array
    {
        try {
            return $esiClient->get($endpoint, null);
        } catch (EsiApiException $e) {
            throw new \RuntimeException(sprintf('ESI %s failed (HTTP %d): %s', $endpoint, $e->statusCode, $e->getMessage()), previous: $e);
        }
    }
}
