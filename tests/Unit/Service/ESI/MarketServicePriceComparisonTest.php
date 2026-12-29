<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ESI;

use App\Entity\EveToken;
use App\Repository\CachedStructureRepository;
use App\Service\ESI\Dto\PriceComparison;
use App\Service\ESI\Dto\StructurePrices;
use App\Service\ESI\EsiClient;
use App\Service\ESI\MarketService;
use App\Service\ESI\Structure\StructureResolver;
use App\Service\ESI\TokenManager;
use App\Service\JitaMarketService;
use App\Service\StructureMarketService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;

#[CoversClass(MarketService::class)]
#[CoversClass(StructurePrices::class)]
#[CoversClass(PriceComparison::class)]
#[AllowMockObjectsWithoutExpectations]
final class MarketServicePriceComparisonTest extends TestCase
{
    private const TRITANIUM = 34;
    private const PYERITE = 35;
    private const STRUCTURE_ID = 1035466617946;
    private const DEFAULT_STRUCTURE_ID = 1022734985679;
    private const DEFAULT_STRUCTURE_NAME = 'Default market hub';
    private const STRUCTURE_NAME = 'Perimeter hub';
    private const JITA_TRITANIUM_PRICE = 5.12;
    private const STRUCTURE_TRITANIUM_PRICE = 6.5;
    private const JITA_SYNC = '2026-12-29 08:00:00';
    private const STRUCTURE_SYNC = '2026-12-29 09:30:00';

    private bool $jitaCached = true;
    private bool $structureCached = true;

    protected function setUp(): void
    {
        $this->jitaCached = true;
        $this->structureCached = true;
    }

    public function testNoTypeIdsIsAnAccessibleStructureAnswerWithoutPricesNorCache(): void
    {
        $result = $this->service()->getStructurePrices([], self::STRUCTURE_ID, $this->createStub(EveToken::class));

        self::assertEquals(new StructurePrices([], true, false), $result);
    }

    public function testAStructureWithACachedMarketIsAccessibleAndPricedFromTheCache(): void
    {
        $result = $this->service()->getStructurePrices([self::TRITANIUM, self::PYERITE], self::STRUCTURE_ID, $this->createStub(EveToken::class));

        self::assertEquals(
            new StructurePrices([self::TRITANIUM => self::STRUCTURE_TRITANIUM_PRICE, self::PYERITE => null], true, true),
            $result,
        );
    }

    public function testAStructureWithoutCachedMarketIsInaccessibleAndEveryPriceIsUnknown(): void
    {
        $this->structureCached = false;

        $result = $this->service()->getStructurePrices([self::TRITANIUM, self::PYERITE], self::STRUCTURE_ID, $this->createStub(EveToken::class));

        self::assertEquals(new StructurePrices([self::TRITANIUM => null, self::PYERITE => null], false, false), $result);
    }

    public function testComparingWithoutATokenLeavesTheStructureInaccessibleWithUnknownPricesUnderTheDefaultStructure(): void
    {
        $result = $this->service()->comparePrices([self::TRITANIUM, self::PYERITE], null, null);

        self::assertEquals(
            new PriceComparison(
                [self::TRITANIUM => self::JITA_TRITANIUM_PRICE, self::PYERITE => null],
                true,
                new \DateTimeImmutable(self::JITA_SYNC),
                [self::TRITANIUM => null, self::PYERITE => null],
                self::DEFAULT_STRUCTURE_ID,
                self::DEFAULT_STRUCTURE_NAME,
                false,
                false,
                null,
            ),
            $result,
        );
    }

    public function testComparingWithATokenReadsTheStructureFromItsCacheAndReportsItsLastSync(): void
    {
        $result = $this->service()->comparePrices([self::TRITANIUM, self::PYERITE], self::STRUCTURE_ID, $this->createStub(EveToken::class));

        self::assertEquals(
            new PriceComparison(
                [self::TRITANIUM => self::JITA_TRITANIUM_PRICE, self::PYERITE => null],
                true,
                new \DateTimeImmutable(self::JITA_SYNC),
                [self::TRITANIUM => self::STRUCTURE_TRITANIUM_PRICE, self::PYERITE => null],
                self::STRUCTURE_ID,
                self::STRUCTURE_NAME,
                true,
                true,
                new \DateTimeImmutable(self::STRUCTURE_SYNC),
            ),
            $result,
        );
    }

    public function testWithoutAnyCachedMarketNeitherSyncTimeIsReportedAndTheStructureIsInaccessible(): void
    {
        $this->jitaCached = false;
        $this->structureCached = false;

        $result = $this->service()->comparePrices([self::TRITANIUM], self::STRUCTURE_ID, $this->createStub(EveToken::class));

        self::assertSame(
            [false, null, false, false, null, [self::TRITANIUM => null]],
            [$result->jitaFromCache, $result->jitaLastSync, $result->structureAccessible, $result->structureFromCache, $result->structureLastSync, $result->structurePrices],
        );
    }

    private function service(): MarketService
    {
        $jita = $this->createStub(JitaMarketService::class);
        $jita->method('hasCachedData')->willReturnCallback(fn (): bool => $this->jitaCached);
        $jita->method('getLastSyncTime')->willReturn(new \DateTimeImmutable(self::JITA_SYNC));
        $jita->method('getPricesWithFallback')->willReturn([self::TRITANIUM => self::JITA_TRITANIUM_PRICE, self::PYERITE => null]);

        $structure = $this->createStub(StructureMarketService::class);
        $structure->method('hasCachedData')->willReturnCallback(fn (): bool => $this->structureCached);
        $structure->method('getLastSyncTime')->willReturn(new \DateTimeImmutable(self::STRUCTURE_SYNC));
        $structure->method('getLowestSellPrices')->willReturn([self::TRITANIUM => self::STRUCTURE_TRITANIUM_PRICE, self::PYERITE => null]);

        $esiClient = new EsiClient(
            new MockHttpClient(),
            $this->createStub(CacheItemPoolInterface::class),
            $this->createStub(TokenManager::class),
            'https://esi.test/latest',
            new NullLogger(),
        );

        $marketCache = new ArrayAdapter();
        $nameItem = $marketCache->getItem('structure_name_' . self::STRUCTURE_ID);
        $nameItem->set(self::STRUCTURE_NAME);
        $marketCache->save($nameItem);

        return new MarketService(
            esiClient: $esiClient,
            marketCache: $marketCache,
            logger: new NullLogger(),
            structureMarketService: $structure,
            jitaMarketService: $jita,
            structureResolver: new StructureResolver($esiClient, $this->createStub(CachedStructureRepository::class), $this->createStub(EntityManagerInterface::class), new NullLogger()),
            defaultMarketStructureId: self::DEFAULT_STRUCTURE_ID,
            defaultMarketStructureName: self::DEFAULT_STRUCTURE_NAME,
        );
    }
}
