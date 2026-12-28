<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Market;

use App\Service\Market\MarketSyncTypeSelection;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MarketSyncTypeSelection::class)]
final class MarketSyncTypeSelectionTest extends TestCase
{
    private const int TRITANIUM = 34;
    private const int PYERITE = 35;
    private const int MEXALLON = 36;
    private const int VELDSPAR = 1230;
    private const int RIFTER = 587;
    private const int BACTERIA = 2393;
    private const int DECRYPTOR = 34201;
    private const int RELIC = 34202;

    public function testSelectionIsTheUnionOfTheSevenSourcesWithoutDuplicatesInSourceOrder(): void
    {
        $connection = $this->connectionAnswering([
            'materials' => [(string) self::TRITANIUM, (string) self::PYERITE],
            'ores' => [(string) self::PYERITE, (string) self::VELDSPAR],
            'reprocess' => [(string) self::MEXALLON],
            'planetary' => [(string) self::BACTERIA, (string) self::TRITANIUM],
            'decryptors' => [(string) self::DECRYPTOR],
            'relics' => [(string) self::RELIC],
            'products' => [(string) self::RIFTER, (string) self::VELDSPAR],
        ], $queriedSources);

        $typeIds = (new MarketSyncTypeSelection($connection))->getIndustryMaterialTypeIds();

        $this->assertSame(
            [self::TRITANIUM, self::PYERITE, self::VELDSPAR, self::MEXALLON, self::BACTERIA, self::DECRYPTOR, self::RELIC, self::RIFTER],
            array_values($typeIds),
        );
        $this->assertSame(['materials', 'ores', 'reprocess', 'planetary', 'decryptors', 'relics', 'products'], $queriedSources);
    }

    public function testSelectionIsEmptyWhenNoSourceReturnsAType(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchFirstColumn')->willReturn([]);

        $this->assertSame([], array_values((new MarketSyncTypeSelection($connection))->getIndustryMaterialTypeIds()));
    }

    public function testAFailingQueryReachesTheCallerInsteadOfAPartialSelection(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchFirstColumn')->willThrowException(new \RuntimeException('SDE tables are missing'));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('SDE tables are missing');

        (new MarketSyncTypeSelection($connection))->getIndustryMaterialTypeIds();
    }

    private function connectionAnswering(array $columnsBySource, ?array &$queriedSources): Connection
    {
        $queriedSources = [];
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchFirstColumn')->willReturnCallback(
            static function (string $sql) use ($columnsBySource, &$queriedSources): array {
                $source = match (true) {
                    str_contains($sql, 'group_id = 1304') => 'decryptors',
                    str_contains($sql, 'NOT IN (SELECT type_id FROM sde_industry_activity_products') => 'relics',
                    str_contains($sql, 'sde_industry_activity_materials') => 'materials',
                    str_contains($sql, 'c.category_id = 25') => 'ores',
                    str_contains($sql, 'sde_inv_type_materials') => 'reprocess',
                    str_contains($sql, 'market_group_id IN (1334, 1335, 1336, 1337)') => 'planetary',
                    str_contains($sql, 'sde_industry_activity_products') => 'products',
                };
                $queriedSources[] = $source;

                return $columnsBySource[$source];
            },
        );

        return $connection;
    }
}
