<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\ESI\EsiClient;
use App\Service\JitaMarketService;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

#[CoversClass(JitaMarketService::class)]
final class JitaMarketServiceSyncedTypesTest extends TestCase
{
    private const int DECRYPTOR = 34201;
    private const int RELIC = 34202;
    private const int TRITANIUM = 34;

    public function testSyncPricesTheDecryptorsAndTheRelicsBesideTheIndustryMaterials(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchFirstColumn')->willReturnCallback(
            static fn (string $sql): array => match (true) {
                str_contains($sql, '= 1304') => [self::DECRYPTOR],
                str_contains($sql, 'activity_id = 8') && str_contains($sql, 'NOT IN') => [self::RELIC],
                str_contains($sql, 'material_type_id') && str_contains($sql, 'activity_id IN (1, 8, 9, 11)') => [self::TRITANIUM],
                default => [],
            },
        );

        $requestedTypeIds = [];
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('getBatch')->willReturnCallback(
            static function (array $endpointsByTypeId) use (&$requestedTypeIds): array {
                $requestedTypeIds = [...$requestedTypeIds, ...array_keys($endpointsByTypeId)];

                return [];
            },
        );

        $result = (new JitaMarketService($esiClient, new ArrayAdapter(), $connection, new NullLogger()))->syncJitaMarket();

        $this->assertTrue($result['success']);
        $this->assertEqualsCanonicalizing([self::TRITANIUM, self::DECRYPTOR, self::RELIC], $requestedTypeIds);
    }
}
