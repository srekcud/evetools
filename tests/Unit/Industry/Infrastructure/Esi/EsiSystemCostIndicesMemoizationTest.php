<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Infrastructure\Esi;

use App\Industry\Domain\ActivityKind;
use App\Industry\Infrastructure\Esi\EsiSystemCostIndices;
use App\Service\ESI\EsiClient;
use App\Service\Industry\EsiCostIndexService;
use App\Tests\Unit\Service\ReadCountingCachePool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Contracts\Service\ResetInterface;

#[CoversClass(EsiSystemCostIndices::class)]
#[Group('issue-1534')]
final class EsiSystemCostIndicesMemoizationTest extends TestCase
{
    private const int JITA = 30000142;
    private const int PERIMETER = 30000144;
    private const int SYSTEM_UNKNOWN_TO_THE_ESI = 30000145;
    private const string JITA_MANUFACTURING_KEY = 'esi_cost_index_30000142_manufacturing';
    private const string JITA_REACTION_KEY = 'esi_cost_index_30000142_reaction';
    private const string PERIMETER_MANUFACTURING_KEY = 'esi_cost_index_30000144_manufacturing';
    private const string UNKNOWN_SYSTEM_MANUFACTURING_KEY = 'esi_cost_index_30000145_manufacturing';

    private ReadCountingCachePool $costIndexCache;
    private EsiSystemCostIndices $costIndices;

    protected function setUp(): void
    {
        $this->costIndexCache = new ReadCountingCachePool();
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('get')->willReturnMap([
            ['/industry/systems/', null, [], [
                [
                    'solar_system_id' => self::JITA,
                    'cost_indices' => [
                        ['activity' => 'manufacturing', 'cost_index' => 0.0712],
                        ['activity' => 'reaction', 'cost_index' => 0.0233],
                    ],
                ],
                [
                    'solar_system_id' => self::PERIMETER,
                    'cost_indices' => [
                        ['activity' => 'manufacturing', 'cost_index' => 0.0391],
                    ],
                ],
            ]],
        ]);
        $esiCostIndexService = new EsiCostIndexService($esiClient, $this->costIndexCache, new NullLogger());
        $esiCostIndexService->syncCostIndices();
        $this->costIndexCache->resetReadCounts();
        $this->costIndices = new EsiSystemCostIndices($esiCostIndexService);
    }

    public function testIsResettableBetweenRequests(): void
    {
        $this->assertInstanceOf(ResetInterface::class, $this->costIndices);
    }

    public function testCostIndexOfASystemAndActivityIsReadOnceWhateverTheNumberOfRequests(): void
    {
        $first = $this->costIndices->costIndexOf(self::JITA, ActivityKind::Manufacturing);
        $second = $this->costIndices->costIndexOf(self::JITA, ActivityKind::Manufacturing);

        $this->assertSame(0.0712, $first);
        $this->assertSame(0.0712, $second);
        $this->assertSame(1, $this->costIndexCache->readsOf(self::JITA_MANUFACTURING_KEY));
    }

    public function testSystemWithoutCostIndexIsRememberedAsNullWithoutReadingAgain(): void
    {
        $first = $this->costIndices->costIndexOf(self::SYSTEM_UNKNOWN_TO_THE_ESI, ActivityKind::Manufacturing);
        $second = $this->costIndices->costIndexOf(self::SYSTEM_UNKNOWN_TO_THE_ESI, ActivityKind::Manufacturing);

        $this->assertNull($first);
        $this->assertNull($second);
        $this->assertSame(1, $this->costIndexCache->readsOf(self::UNKNOWN_SYSTEM_MANUFACTURING_KEY));
    }

    public function testTwoActivitiesOfTheSameSystemAreTwoReadsWithTheirOwnValue(): void
    {
        $this->assertSame(0.0712, $this->costIndices->costIndexOf(self::JITA, ActivityKind::Manufacturing));
        $this->assertSame(0.0233, $this->costIndices->costIndexOf(self::JITA, ActivityKind::Reaction));
        $this->assertSame(0.0712, $this->costIndices->costIndexOf(self::JITA, ActivityKind::Manufacturing));
        $this->assertSame(0.0233, $this->costIndices->costIndexOf(self::JITA, ActivityKind::Reaction));

        $this->assertSame(1, $this->costIndexCache->readsOf(self::JITA_MANUFACTURING_KEY));
        $this->assertSame(1, $this->costIndexCache->readsOf(self::JITA_REACTION_KEY));
    }

    public function testTwoSystemsOfTheSameActivityAreTwoReadsWithTheirOwnValue(): void
    {
        $this->assertSame(0.0712, $this->costIndices->costIndexOf(self::JITA, ActivityKind::Manufacturing));
        $this->assertSame(0.0391, $this->costIndices->costIndexOf(self::PERIMETER, ActivityKind::Manufacturing));
        $this->assertSame(0.0391, $this->costIndices->costIndexOf(self::PERIMETER, ActivityKind::Manufacturing));

        $this->assertSame(1, $this->costIndexCache->readsOf(self::JITA_MANUFACTURING_KEY));
        $this->assertSame(1, $this->costIndexCache->readsOf(self::PERIMETER_MANUFACTURING_KEY));
    }

    public function testResetReadsTheCostIndexAgainAndSeesTheNewOne(): void
    {
        $this->assertSame(0.0712, $this->costIndices->costIndexOf(self::JITA, ActivityKind::Manufacturing));
        $this->assertNull($this->costIndices->costIndexOf(self::SYSTEM_UNKNOWN_TO_THE_ESI, ActivityKind::Manufacturing));
        $refreshedItem = $this->costIndexCache->getItem(self::JITA_MANUFACTURING_KEY);
        $refreshedItem->set(0.0805);
        $this->costIndexCache->save($refreshedItem);
        $newItem = $this->costIndexCache->getItem(self::UNKNOWN_SYSTEM_MANUFACTURING_KEY);
        $newItem->set(0.0148);
        $this->costIndexCache->save($newItem);
        $this->costIndexCache->resetReadCounts();

        $this->costIndices->reset();

        $this->assertSame(0.0805, $this->costIndices->costIndexOf(self::JITA, ActivityKind::Manufacturing));
        $this->assertSame(0.0148, $this->costIndices->costIndexOf(self::SYSTEM_UNKNOWN_TO_THE_ESI, ActivityKind::Manufacturing));
        $this->assertSame(1, $this->costIndexCache->readsOf(self::JITA_MANUFACTURING_KEY));
        $this->assertSame(1, $this->costIndexCache->readsOf(self::UNKNOWN_SYSTEM_MANUFACTURING_KEY));
    }
}
