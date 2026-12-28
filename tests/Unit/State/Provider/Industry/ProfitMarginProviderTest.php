<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Provider\Industry;

use ApiPlatform\Metadata\Get;
use App\Constant\EveConstants;
use App\Entity\Character;
use App\Entity\IndustryUserSettings;
use App\Entity\User;
use App\Industry\Application\Decryptors;
use App\Industry\Application\InventionCatalog;
use App\Industry\Application\InventionRecipe;
use App\Industry\Domain\Decryptor;
use App\Industry\Domain\Multiplier;
use App\Industry\Domain\Runs;
use App\Repository\IndustryUserSettingsRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\SalesFees\SalesFees;
use App\Service\Industry\SalesFees\SellerSalesFeesResolver;
use App\Service\Industry\ProfitMarginService;
use App\State\Provider\Industry\ProfitMarginProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;

/**
 * Characterization of the /industry/profit-margin/{typeId} defaults, before ProfitMarginService moves to the industry engine (spec §7, rank 1).
 * The computation itself is covered by ProfitMarginGoldenCharacterizationTest.
 */
#[CoversClass(ProfitMarginProvider::class)]
class ProfitMarginProviderTest extends TestCase
{
    private const int HAIL_L_TYPE_ID = 12779;
    private const array PRICE_SOURCES_OF_A_COMPLETE_ANALYSIS = [
        'materials' => ['market' => 'jita', 'side' => 'sell', 'method' => 'weighted', 'coveragePercent' => null],
        'sale' => [
            'jitaSell' => ['market' => 'jita', 'side' => 'sell', 'method' => 'weighted', 'coveragePercent' => null],
            'structureSell' => ['market' => 'structure', 'side' => 'sell', 'method' => 'lowest', 'coveragePercent' => null],
            'structureBuy' => ['market' => 'structure', 'side' => 'buy', 'method' => 'lowest', 'coveragePercent' => null],
            'contractSell' => ['market' => 'contracts', 'side' => 'sell', 'method' => 'lowest', 'coveragePercent' => null],
        ],
    ];
    private const int PREFERRED_MARKET_STRUCTURE_ID = 1035466617946;
    private const int FAVORITE_MANUFACTURING_SYSTEM_ID = 30002510;
    private const int FAVORITE_REACTION_SYSTEM_ID = 30000144;
    private const int REQUESTED_SYSTEM_ID = 30002187;
    private const int ROBOTICS_TYPE_ID = 9848;
    private const int MORPHITE_TYPE_ID = 11399;
    private const int NITROGEN_ISOTOPES_TYPE_ID = 17888;
    private const int FERNITE_CARBIDE_TYPE_ID = 16673;
    private const int HYDROGEN_FUEL_BLOCK_TYPE_ID = 4246;
    private const int PROCESS_DECRYPTOR = 34205;
    private const int UNKNOWN_DECRYPTOR = 34299;
    private const int INTACT_RELIC_TYPE_ID = 990_000_201;
    private const int WRECKED_RELIC_TYPE_ID = 990_000_202;
    private const string OWN_CHARACTER_ID = '0192f5a0-7c1e-7d2a-9b4e-3a5c6d7e8f90';
    private const string FOREIGN_CHARACTER_ID = '0192f5a0-7c1e-7d2a-9b4e-3a5c6d7e8faa';

    public function testWithoutQueryAnalyzesOneRunAtMeTenAndTeTwentyWithoutDecryptor(): void
    {
        $profitMarginService = $this->createMock(ProfitMarginService::class);
        $profitMarginService->expects($this->once())
            ->method('analyze')
            ->with(
                self::HAIL_L_TYPE_ID,
                1,
                10,
                20,
                $this->anything(),
                $this->anything(),
                null,
                $this->anything(),
                $this->anything(),
                $this->anything(),
            )
            ->willReturn($this->analysis());

        $this->provider(new User(), new Request(), $profitMarginService)
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);
    }

    public function testWithoutQueryNorSettingsBuildsInJitaAndSellsAtJitaStationAtDefaultRates(): void
    {
        $user = new User();
        $profitMarginService = $this->createMock(ProfitMarginService::class);
        $profitMarginService->expects($this->once())
            ->method('analyze')
            ->with(
                self::HAIL_L_TYPE_ID,
                $this->anything(),
                $this->anything(),
                $this->anything(),
                EveConstants::JITA_STATION_ID,
                EveConstants::JITA_SOLAR_SYSTEM_ID,
                $this->anything(),
                new SalesFees(0.036, 0.036),
                $user,
                EveConstants::JITA_SOLAR_SYSTEM_ID,
            )
            ->willReturn($this->analysis());

        $this->provider($user, new Request(), $profitMarginService)
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);
    }

    public function testAnalyzedRunsOutputQuantityAndTotalCostReachTheResource(): void
    {
        $profitMarginService = $this->createStub(ProfitMarginService::class);
        $profitMarginService->method('analyze')->willReturn($this->analysis());

        $resource = $this->provider(new User(), new Request(), $profitMarginService)
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);

        $this->assertSame(self::HAIL_L_TYPE_ID, $resource->typeId);
        $this->assertSame(10, $resource->runs);
        $this->assertSame(50000, $resource->outputQuantity);
        $this->assertSame(526232.3, $resource->totalCost);
        $this->assertNull($resource->margins['jitaSell']);
    }

    public function testUnknownCostsReachTheResourceWithTheirMissingData(): void
    {
        $profitMarginService = $this->createStub(ProfitMarginService::class);
        $profitMarginService->method('analyze')->willReturn([
            'materialCost' => null,
            'jobInstallCost' => null,
            'inventionCost' => null,
            'totalCost' => null,
            'costPerUnit' => null,
            'missingData' => [['reason' => 'market_price', 'typeId' => 34], ['reason' => 'cost_index', 'typeId' => null]],
        ] + $this->analysis());

        $resource = $this->provider(new User(), new Request(), $profitMarginService)
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);

        $this->assertNull($resource->materialCost);
        $this->assertNull($resource->jobInstallCost);
        $this->assertNull($resource->inventionCost);
        $this->assertNull($resource->totalCost);
        $this->assertNull($resource->costPerUnit);
        $this->assertSame([['reason' => 'market_price', 'typeId' => 34], ['reason' => 'cost_index', 'typeId' => null]], $resource->missingData);
    }

    public function testDecryptorUnknownToTheSdeIsABadRequest(): void
    {
        $profitMarginService = $this->createMock(ProfitMarginService::class);
        $profitMarginService->expects($this->never())->method('analyze');

        $this->expectException(BadRequestHttpException::class);

        $this->provider(new User(), new Request(['decryptorTypeId' => (string) self::UNKNOWN_DECRYPTOR]), $profitMarginService)
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);
    }

    #[Group('issue-200')]
    #[DataProvider('efficienciesRefusedByTheDomain')]
    public function testEfficiencyRefusedByTheDomainIsABadRequestWithTheDomainMessage(array $query, string $expectedMessage): void
    {
        $profitMarginService = $this->createMock(ProfitMarginService::class);
        $profitMarginService->expects($this->never())->method('analyze');

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage($expectedMessage);

        $this->provider(new User(), new Request($query), $profitMarginService)
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);
    }

    public static function efficienciesRefusedByTheDomain(): iterable
    {
        yield 'odd TE' => [['te' => '5'], 'TE must be an even level between 0 and 20, got 5.'];
        yield 'ME above ten' => [['me' => '11'], 'ME must be between 0 and 10, got 11.'];
        yield 'TE above twenty' => [['te' => '24'], 'TE must be an even level between 0 and 20, got 24.'];
        yield 'negative ME' => [['me' => '-1'], 'ME must be between 0 and 10, got -1.'];
        yield 'ME above ten reported before odd TE' => [['me' => '11', 'te' => '5'], 'ME must be between 0 and 10, got 11.'];
    }

    #[Group('issue-200')]
    #[DataProvider('nonNumericEfficiencies')]
    public function testNonNumericEfficiencyIsABadRequest(array $query): void
    {
        $profitMarginService = $this->createMock(ProfitMarginService::class);
        $profitMarginService->expects($this->never())->method('analyze');

        try {
            $this->provider(new User(), new Request($query), $profitMarginService)
                ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);
            $this->fail('A non-numeric efficiency level must be refused.');
        } catch (BadRequestHttpException $refusal) {
            $this->assertSame(400, $refusal->getStatusCode());
        }
    }

    public static function nonNumericEfficiencies(): iterable
    {
        yield 'alphabetic TE' => [['te' => 'abc']];
        yield 'empty TE' => [['te' => '']];
        yield 'alphabetic ME' => [['me' => 'abc']];
    }

    #[Group('issue-200')]
    #[DataProvider('efficiencyBoundsAcceptedByTheDomain')]
    public function testEfficiencyBoundIsAnalyzedAsSent(array $query, int $expectedMe, int $expectedTe): void
    {
        $profitMarginService = $this->createMock(ProfitMarginService::class);
        $profitMarginService->expects($this->once())
            ->method('analyze')
            ->with(
                self::HAIL_L_TYPE_ID,
                1,
                $expectedMe,
                $expectedTe,
                $this->anything(),
                $this->anything(),
                null,
                $this->anything(),
                $this->anything(),
                $this->anything(),
            )
            ->willReturn($this->analysis());

        $this->provider(new User(), new Request($query), $profitMarginService)
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);
    }

    public static function efficiencyBoundsAcceptedByTheDomain(): iterable
    {
        yield 'ME zero' => [['me' => '0'], 0, 20];
        yield 'ME ten' => [['me' => '10', 'te' => '14'], 10, 14];
        yield 'TE zero' => [['te' => '0'], 10, 0];
        yield 'TE twenty' => [['me' => '3', 'te' => '20'], 3, 20];
    }

    #[Group('issue-200')]
    public function testWithoutCurrentRequestAnalyzesOneRunAtMeTenAndTeTwentyInJita(): void
    {
        $user = new User();
        $profitMarginService = $this->createMock(ProfitMarginService::class);
        $profitMarginService->expects($this->once())
            ->method('analyze')
            ->with(
                self::HAIL_L_TYPE_ID,
                1,
                10,
                20,
                EveConstants::JITA_STATION_ID,
                EveConstants::JITA_SOLAR_SYSTEM_ID,
                null,
                new SalesFees(0.036, 0.036),
                $user,
                EveConstants::JITA_SOLAR_SYSTEM_ID,
            )
            ->willReturn($this->analysis());

        $this->provider($user, null, $profitMarginService)
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);
    }

    #[Group('issue-200')]
    public function testEvenTeInRangeIsAnalyzedWithTheDefaultMe(): void
    {
        $profitMarginService = $this->createMock(ProfitMarginService::class);
        $profitMarginService->expects($this->once())
            ->method('analyze')
            ->with(
                self::HAIL_L_TYPE_ID,
                1,
                10,
                8,
                $this->anything(),
                $this->anything(),
                null,
                $this->anything(),
                $this->anything(),
                $this->anything(),
            )
            ->willReturn($this->analysis());

        $this->provider(new User(), new Request(['te' => '8']), $profitMarginService)
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);
    }

    public function testRunsBelowOneAreRaisedToOneRun(): void
    {
        $profitMarginService = $this->createMock(ProfitMarginService::class);
        $profitMarginService->expects($this->once())
            ->method('analyze')
            ->with(self::HAIL_L_TYPE_ID, 1, 2, 4, 1035466617946, 30002510, self::PROCESS_DECRYPTOR)
            ->willReturn($this->analysis());

        $request = new Request([
            'runs' => '0',
            'me' => '2',
            'te' => '4',
            'structureId' => '1035466617946',
            'solarSystemId' => '30002510',
            'decryptorTypeId' => (string) self::PROCESS_DECRYPTOR,
        ]);

        $this->provider(new User(), $request, $profitMarginService)
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);
    }

    public function testUserSettingsPreferredMarketStructureAndSellerSalesFeesReplaceTheDefaults(): void
    {
        $user = (new User())->setPreferredMarketStructureId(self::PREFERRED_MARKET_STRUCTURE_ID);
        $settings = $this->settings($user);
        $profitMarginService = $this->createMock(ProfitMarginService::class);
        $profitMarginService->expects($this->once())
            ->method('analyze')
            ->with(
                self::HAIL_L_TYPE_ID,
                1,
                10,
                20,
                self::PREFERRED_MARKET_STRUCTURE_ID,
                self::FAVORITE_MANUFACTURING_SYSTEM_ID,
                null,
                new SalesFees(0.015, 0.0225),
                $user,
                self::FAVORITE_MANUFACTURING_SYSTEM_ID,
            )
            ->willReturn($this->analysis());

        $this->provider($user, new Request(), $profitMarginService, $settings, new SalesFees(0.015, 0.0225))
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);
    }

    #[Group('issue-880')]
    public function testFirstMarketStructureOfTheListIsAnalyzedWhenNoPreferredStructureIsSet(): void
    {
        $user = (new User())->setMarketStructures([
            ['id' => self::PREFERRED_MARKET_STRUCTURE_ID, 'name' => 'Listed hub'],
            ['id' => 1046664001931, 'name' => 'Second listed hub'],
        ]);
        $profitMarginService = $this->createMock(ProfitMarginService::class);
        $profitMarginService->expects($this->once())
            ->method('analyze')
            ->with(
                self::HAIL_L_TYPE_ID,
                $this->anything(),
                $this->anything(),
                $this->anything(),
                self::PREFERRED_MARKET_STRUCTURE_ID,
                $this->anything(),
                $this->anything(),
                $this->anything(),
                $user,
                $this->anything(),
            )
            ->willReturn($this->analysis());

        $this->provider($user, new Request(), $profitMarginService)
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);
    }

    public function testUnknownSellerSalesFeesReachTheServiceAsNull(): void
    {
        $user = new User();
        $profitMarginService = $this->createMock(ProfitMarginService::class);
        $profitMarginService->expects($this->once())
            ->method('analyze')
            ->with(
                self::HAIL_L_TYPE_ID,
                $this->anything(),
                $this->anything(),
                $this->anything(),
                $this->anything(),
                $this->anything(),
                $this->anything(),
                $this->isNull(),
                $user,
                $this->anything(),
            )
            ->willReturn($this->analysis(['brokerFeeRate' => null, 'salesTaxRate' => null]));

        $resource = $this->provider($user, new Request(), $profitMarginService, null, null)
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);

        $this->assertNull($resource->brokerFeeRate);
        $this->assertNull($resource->salesTaxRate);
    }

    public function testQueryStructureAndSystemTakePrecedenceOverSettingsAndPreferredMarketStructure(): void
    {
        $user = (new User())->setPreferredMarketStructureId(self::PREFERRED_MARKET_STRUCTURE_ID);
        $settings = $this->settings($user);
        $profitMarginService = $this->createMock(ProfitMarginService::class);
        $profitMarginService->expects($this->once())
            ->method('analyze')
            ->with(
                self::HAIL_L_TYPE_ID,
                3,
                10,
                20,
                1046664001931,
                EveConstants::JITA_SOLAR_SYSTEM_ID,
                null,
                $this->anything(),
                $user,
                EveConstants::JITA_SOLAR_SYSTEM_ID,
            )
            ->willReturn($this->analysis());

        $request = new Request([
            'runs' => '3',
            'structureId' => '1046664001931',
            'solarSystemId' => (string) EveConstants::JITA_SOLAR_SYSTEM_ID,
        ]);

        $this->provider($user, $request, $profitMarginService, $settings)
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);
    }

    #[Group('issue-128')]
    public function testFavoriteReactionSystemReachesTheServiceBesideTheFavoriteManufacturingSystem(): void
    {
        $user = new User();
        $settings = $this->settings($user)->setFavoriteReactionSystemId(self::FAVORITE_REACTION_SYSTEM_ID);
        $profitMarginService = $this->createMock(ProfitMarginService::class);
        $profitMarginService->expects($this->once())
            ->method('analyze')
            ->with(
                self::HAIL_L_TYPE_ID,
                1,
                10,
                20,
                EveConstants::JITA_STATION_ID,
                self::FAVORITE_MANUFACTURING_SYSTEM_ID,
                null,
                $this->anything(),
                $user,
                self::FAVORITE_REACTION_SYSTEM_ID,
            )
            ->willReturn($this->analysis());

        $this->provider($user, new Request(), $profitMarginService, $settings)
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);
    }

    #[Group('issue-128')]
    public function testQuerySystemAppliesToManufacturingAndReactionWhateverTheFavoriteSystems(): void
    {
        $user = new User();
        $settings = $this->settings($user)->setFavoriteReactionSystemId(self::FAVORITE_REACTION_SYSTEM_ID);
        $profitMarginService = $this->createMock(ProfitMarginService::class);
        $profitMarginService->expects($this->once())
            ->method('analyze')
            ->with(
                self::HAIL_L_TYPE_ID,
                1,
                10,
                20,
                EveConstants::JITA_STATION_ID,
                self::REQUESTED_SYSTEM_ID,
                null,
                $this->anything(),
                $user,
                self::REQUESTED_SYSTEM_ID,
            )
            ->willReturn($this->analysis());

        $this->provider($user, new Request(['solarSystemId' => (string) self::REQUESTED_SYSTEM_ID]), $profitMarginService, $settings)
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);
    }

    #[Group('issue-108')]
    public function testUnknownDailyVolumeAndMarginsReachTheResource(): void
    {
        $unknownMargin = ['revenue' => 700000.0, 'fees' => 50400.0, 'profit' => 649600.0, 'margin' => null];
        $profitMarginService = $this->createStub(ProfitMarginService::class);
        $profitMarginService->method('analyze')->willReturn($this->analysis([
            'invention' => ['options' => [['decryptorTypeId' => null, 'bestMargin' => null], ['decryptorTypeId' => 34205, 'bestMargin' => -1494.6]]],
            'margins' => ['jitaSell' => $unknownMargin, 'structureSell' => null, 'structureBuy' => null, 'contractSell' => null],
            'dailyVolume' => null,
        ]));

        $resource = $this->provider(new User(), new Request(), $profitMarginService)
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);

        $this->assertNull($resource->dailyVolume);
        $this->assertSame([null, -1494.6], array_column($resource->invention['options'] ?? [], 'bestMargin'));
        $this->assertSame($unknownMargin, $resource->margins['jitaSell']);
    }

    #[Group('issue-115')]
    public function testProductMissingFromTheSdeReachesTheResourceWithAnUnknownTypeNameAndItsTypeId(): void
    {
        $profitMarginService = $this->createStub(ProfitMarginService::class);
        $profitMarginService->method('analyze')->willReturn($this->analysis([
            'typeId' => self::ROBOTICS_TYPE_ID,
            'typeName' => null,
            'isT2' => false,
            'runs' => 3,
            'outputQuantity' => 3,
            'outputPerRun' => 1,
            'totalCost' => 214350.75,
        ]));

        $resource = $this->provider(new User(), new Request(['runs' => '3']), $profitMarginService)
            ->provide(new Get(), ['typeId' => (string) self::ROBOTICS_TYPE_ID]);

        $this->assertNull($resource->typeName);
        $this->assertSame(self::ROBOTICS_TYPE_ID, $resource->typeId);
        $this->assertSame(3, $resource->runs);
        $this->assertSame(3, $resource->outputQuantity);
        $this->assertSame(214350.75, $resource->totalCost);
    }

    #[Group('issue-8')]
    public function testUnknownMaterialCostAndItsMissingMarketPricesReachTheResource(): void
    {
        $unpricedRobotics = ['typeId' => self::ROBOTICS_TYPE_ID, 'typeName' => 'Robotics', 'quantity' => 14.0, 'unitPrice' => null, 'totalPrice' => null];
        $pricedMorphite = ['typeId' => self::MORPHITE_TYPE_ID, 'typeName' => 'Morphite', 'quantity' => 140.0, 'unitPrice' => 9120.5, 'totalPrice' => 1276870.0];
        $processOption = ['decryptorTypeId' => self::PROCESS_DECRYPTOR, 'inventionCost' => 12805.74, 'totalProductionCost' => null, 'bestMargin' => null];
        $missingMarketPrices = [
            ['reason' => 'market_price', 'typeId' => self::ROBOTICS_TYPE_ID],
            ['reason' => 'market_price', 'typeId' => self::NITROGEN_ISOTOPES_TYPE_ID],
        ];
        $profitMarginService = $this->createStub(ProfitMarginService::class);
        $profitMarginService->method('analyze')->willReturn($this->analysis([
            'materialCost' => null,
            'materials' => [$unpricedRobotics, $pricedMorphite],
            'inventionCost' => 12805.74,
            'totalCost' => null,
            'costPerUnit' => null,
            'invention' => ['options' => [$processOption]],
            'missingData' => $missingMarketPrices,
        ]));

        $resource = $this->provider(new User(), new Request(), $profitMarginService)
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);

        $this->assertNull($resource->materialCost);
        $this->assertSame([$unpricedRobotics, $pricedMorphite], $resource->materials);
        $this->assertSame(15279.0, $resource->jobInstallCost);
        $this->assertSame(12805.74, $resource->inventionCost);
        $this->assertNull($resource->totalCost);
        $this->assertNull($resource->costPerUnit);
        $this->assertSame([$processOption], $resource->invention['options'] ?? []);
        $this->assertSame($missingMarketPrices, $resource->missingData);
    }

    #[Group('issue-7')]
    #[Group('issue-8')]
    public function testFullyFiguredAnalysisReachesTheResourceWithoutMissingData(): void
    {
        $profitMarginService = $this->createStub(ProfitMarginService::class);
        $profitMarginService->method('analyze')->willReturn($this->analysis());

        $resource = $this->provider(new User(), new Request(), $profitMarginService)
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);

        $this->assertSame(508100.0, $resource->materialCost);
        $this->assertSame(15279.0, $resource->jobInstallCost);
        $this->assertSame([], $resource->missingData);
    }

    #[Group('issue-7')]
    public function testUnknownJobInstallCostStepsAndTheirMissingDataReachTheResource(): void
    {
        $unknownFerniteCarbideReaction = [
            'productTypeId' => self::FERNITE_CARBIDE_TYPE_ID,
            'productName' => 'Fernite Carbide',
            'activityType' => 'reaction',
            'runs' => 3.0,
            'installCost' => null,
            'missingData' => [['reason' => 'cost_index', 'typeId' => null]],
        ];
        $figuredHydrogenFuelBlockJob = [
            'productTypeId' => self::HYDROGEN_FUEL_BLOCK_TYPE_ID,
            'productName' => 'Hydrogen Fuel Block',
            'activityType' => 'manufacturing',
            'runs' => 2.0,
            'installCost' => 1873.47974,
            'missingData' => [],
        ];
        $processOption = ['decryptorTypeId' => self::PROCESS_DECRYPTOR, 'inventionCost' => 12805.74, 'totalProductionCost' => null, 'bestMargin' => null];
        $missingInstallCostData = [
            ['reason' => 'cost_index', 'typeId' => null],
            ['reason' => 'adjusted_price', 'typeId' => self::ROBOTICS_TYPE_ID],
        ];
        $profitMarginService = $this->createStub(ProfitMarginService::class);
        $profitMarginService->method('analyze')->willReturn($this->analysis([
            'jobInstallCost' => null,
            'jobInstallSteps' => [$unknownFerniteCarbideReaction, $figuredHydrogenFuelBlockJob],
            'inventionCost' => 12805.74,
            'totalCost' => null,
            'costPerUnit' => null,
            'invention' => ['options' => [$processOption]],
            'missingData' => $missingInstallCostData,
        ]));

        $resource = $this->provider(new User(), new Request(), $profitMarginService)
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);

        $this->assertNull($resource->jobInstallCost);
        $this->assertSame([$unknownFerniteCarbideReaction, $figuredHydrogenFuelBlockJob], $resource->jobInstallSteps);
        $this->assertSame(508100.0, $resource->materialCost);
        $this->assertSame(12805.74, $resource->inventionCost);
        $this->assertNull($resource->totalCost);
        $this->assertNull($resource->costPerUnit);
        $this->assertSame([$processOption], $resource->invention['options'] ?? []);
        $this->assertSame($missingInstallCostData, $resource->missingData);
    }

    public function testPartialPriceWarningsReachTheResourceAsTheServiceListsThem(): void
    {
        $partialPriceWarnings = [
            ['reason' => 'partial_market_depth', 'typeId' => self::MORPHITE_TYPE_ID, 'coveragePercent' => 30.0],
            ['reason' => 'partial_market_depth', 'typeId' => self::ROBOTICS_TYPE_ID, 'coveragePercent' => 99.9],
        ];
        $profitMarginService = $this->createStub(ProfitMarginService::class);
        $profitMarginService->method('analyze')->willReturn($this->analysis(['warnings' => $partialPriceWarnings]));

        $resource = $this->provider(new User(), new Request(), $profitMarginService)
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);

        $this->assertSame(526232.3, $resource->totalCost);
        $this->assertSame([], $resource->missingData);
        $this->assertSame($partialPriceWarnings, $resource->warnings);
    }

    #[Group('issue-538')]
    public function testPriceSourcesOfTheAnalysisReachTheResourceAsTheServiceLabelsThem(): void
    {
        $priceSources = [
            'materials' => ['market' => 'jita', 'side' => 'sell', 'method' => 'weighted', 'coveragePercent' => 30.0],
            'sale' => [
                'jitaSell' => ['market' => 'jita', 'side' => 'sell', 'method' => 'weighted', 'coveragePercent' => 99.9],
                'structureSell' => ['market' => 'structure', 'side' => 'sell', 'method' => 'lowest', 'coveragePercent' => null],
                'structureBuy' => ['market' => 'structure', 'side' => 'buy', 'method' => 'lowest', 'coveragePercent' => null],
                'contractSell' => ['market' => 'contracts', 'side' => 'sell', 'method' => 'lowest', 'coveragePercent' => null],
            ],
        ];
        $profitMarginService = $this->createStub(ProfitMarginService::class);
        $profitMarginService->method('analyze')->willReturn($this->analysis(['priceSources' => $priceSources]));

        $resource = $this->provider(new User(), new Request(), $profitMarginService)
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);

        $this->assertSame($priceSources, $resource->priceSources);
    }

    public function testAnalysisWithoutPartialPriceReachesTheResourceWithoutWarnings(): void
    {
        $profitMarginService = $this->createStub(ProfitMarginService::class);
        $profitMarginService->method('analyze')->willReturn($this->analysis());

        $resource = $this->provider(new User(), new Request(), $profitMarginService)
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);

        $this->assertSame([], $resource->warnings);
    }

    private function settings(User $user): IndustryUserSettings
    {
        return (new IndustryUserSettings())
            ->setUser($user)
            ->setFavoriteManufacturingSystemId(self::FAVORITE_MANUFACTURING_SYSTEM_ID);
    }

    public function testTheInventorIsACharacterOfTheAuthenticatedUserPassedToTheAnalysis(): void
    {
        $user = new User();
        $ownCharacter = $this->characterWithId(self::OWN_CHARACTER_ID);
        $user->addCharacter($ownCharacter);
        $profitMarginService = $this->createMock(ProfitMarginService::class);
        $profitMarginService->expects($this->once())
            ->method('analyze')
            ->with(...[...array_fill(0, 10, $this->anything()), $this->identicalTo($ownCharacter)])
            ->willReturn($this->analysis());

        $this->provider($user, new Request(['inventorCharacterId' => self::OWN_CHARACTER_ID]), $profitMarginService)
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);
    }

    public function testWithoutInventorCharacterTheAnalysisGetsNoInventor(): void
    {
        $profitMarginService = $this->createMock(ProfitMarginService::class);
        $profitMarginService->expects($this->once())
            ->method('analyze')
            ->with(...[...array_fill(0, 10, $this->anything()), null])
            ->willReturn($this->analysis());

        $this->provider(new User(), new Request(), $profitMarginService)
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);
    }

    public function testACharacterOfAnotherUserIsNotFound(): void
    {
        $user = new User();
        $user->addCharacter($this->characterWithId(self::OWN_CHARACTER_ID));
        $profitMarginService = $this->createMock(ProfitMarginService::class);
        $profitMarginService->expects($this->never())->method('analyze');

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessage('Character not found');

        $this->provider($user, new Request(['inventorCharacterId' => self::FOREIGN_CHARACTER_ID]), $profitMarginService)
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);
    }

    public function testAnInventorCharacterIdThatIsNotAUuidIsNotFound(): void
    {
        $profitMarginService = $this->createMock(ProfitMarginService::class);
        $profitMarginService->expects($this->never())->method('analyze');

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessage('Character not found');

        $this->provider(new User(), new Request(['inventorCharacterId' => 'not-a-uuid']), $profitMarginService)
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);
    }

    #[Group('issue-1473')]
    public function testChosenRelicIsPassedToTheAnalysis(): void
    {
        $profitMarginService = $this->createMock(ProfitMarginService::class);
        $profitMarginService->expects($this->once())
            ->method('analyze')
            ->with(...[...array_fill(0, 11, $this->anything()), self::WRECKED_RELIC_TYPE_ID])
            ->willReturn($this->analysis());

        $this->provider(new User(), new Request(['relicTypeId' => (string) self::WRECKED_RELIC_TYPE_ID]), $profitMarginService, relicTypeIds: [self::INTACT_RELIC_TYPE_ID, self::WRECKED_RELIC_TYPE_ID])
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);
    }

    #[Group('issue-1473')]
    public function testWithoutRelicTheAnalysisKeepsItsDefaultRelic(): void
    {
        $profitMarginService = $this->createMock(ProfitMarginService::class);
        $profitMarginService->expects($this->once())
            ->method('analyze')
            ->with(...[...array_fill(0, 11, $this->anything()), null])
            ->willReturn($this->analysis());

        $this->provider(new User(), new Request(), $profitMarginService, relicTypeIds: [self::INTACT_RELIC_TYPE_ID])
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);
    }

    #[Group('issue-1473')]
    public function testARelicWhichTheProductIsNotInventedFromIsABadRequest(): void
    {
        $profitMarginService = $this->createMock(ProfitMarginService::class);
        $profitMarginService->expects($this->never())->method('analyze');

        $this->expectException(BadRequestHttpException::class);

        $this->provider(new User(), new Request(['relicTypeId' => (string) self::WRECKED_RELIC_TYPE_ID]), $profitMarginService)
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);
    }

    #[Group('issue-1473')]
    public function testARelicTypeIdThatIsNotAnIntegerIsABadRequest(): void
    {
        $profitMarginService = $this->createMock(ProfitMarginService::class);
        $profitMarginService->expects($this->never())->method('analyze');

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage("Query parameter 'relicTypeId' must be an integer.");

        $this->provider(new User(), new Request(['relicTypeId' => 'wrecked']), $profitMarginService)
            ->provide(new Get(), ['typeId' => (string) self::HAIL_L_TYPE_ID]);
    }

    private function characterWithId(string $id): Character
    {
        $character = new Character();
        (new \ReflectionProperty(Character::class, 'id'))->setValue($character, Uuid::fromString($id));

        return $character;
    }

    private function provider(User $user, ?Request $request, ProfitMarginService $profitMarginService, ?IndustryUserSettings $settings = null, ?SalesFees $sellerSalesFees = new SalesFees(0.036, 0.036), array $relicTypeIds = []): ProfitMarginProvider
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);
        $requestStack = new RequestStack();
        if ($request !== null) {
            $requestStack->push($request);
        }
        $settingsRepository = $this->createStub(IndustryUserSettingsRepository::class);
        $settingsRepository->method('findOneBy')->willReturnCallback(
            static fn (array $criteria): ?IndustryUserSettings => $criteria === ['user' => $user]
                ? $settings
                : self::fail(sprintf('Settings looked up by %s instead of the authenticated user.', json_encode(array_keys($criteria)))),
        );

        $salesFeesResolver = $this->createStub(SellerSalesFeesResolver::class);
        $salesFeesResolver->method('forUser')->willReturnCallback(
            static fn (User $seller): ?SalesFees => $seller === $user
                ? $sellerSalesFees
                : self::fail('Sales fees resolved for another user than the authenticated user.'),
        );

        $decryptors = $this->createStub(Decryptors::class);
        $decryptors->method('all')->willReturn([new Decryptor(self::PROCESS_DECRYPTOR, new Multiplier(1.1), 0, 3, 6)]);

        $inventions = $this->createStub(InventionCatalog::class);
        $inventions->method('relicsOf')->willReturn(array_map(
            static fn (int $relicTypeId): InventionRecipe => new InventionRecipe($relicTypeId, null, 0.2, new Runs(10), []),
            $relicTypeIds,
        ));

        return new ProfitMarginProvider(new AuthenticatedUser($security), $requestStack, $profitMarginService, $settingsRepository, $decryptors, $salesFeesResolver, $inventions);
    }

    /**
     * @return array<string, mixed>
     */
    private function analysis(array $overrides = []): array
    {
        return array_replace([
            'typeId' => self::HAIL_L_TYPE_ID,
            'typeName' => 'Hail L',
            'isT2' => true,
            'runs' => 10,
            'outputQuantity' => 50000,
            'outputPerRun' => 5000,
            'materialCost' => 508100.0,
            'materials' => [],
            'jobInstallCost' => 15279.0,
            'jobInstallSteps' => [],
            'inventionCost' => 2685.0,
            'totalCost' => 526232.3,
            'costPerUnit' => 10.524646,
            'invention' => null,
            'sellPrices' => [],
            'brokerFeeRate' => 0.036,
            'salesTaxRate' => 0.036,
            'margins' => ['jitaSell' => null, 'structureSell' => null, 'structureBuy' => null, 'contractSell' => null],
            'dailyVolume' => 0.0,
            'missingData' => [],
            'warnings' => [],
            'priceSources' => self::PRICE_SOURCES_OF_A_COMPLETE_ANALYSIS,
        ], $overrides);
    }
}
