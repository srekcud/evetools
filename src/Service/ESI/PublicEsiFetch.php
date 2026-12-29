<?php

declare(strict_types=1);

namespace App\Service\ESI;

use App\Exception\EsiApiException;

final readonly class PublicEsiFetch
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
