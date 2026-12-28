<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Provider\Market;

use ApiPlatform\Metadata\Get;
use App\ApiResource\Market\MarketTypeDetailResource;
use App\Entity\MarketFavorite;
use App\Entity\Sde\InvCategory;
use App\Entity\Sde\InvGroup;
use App\Entity\Sde\InvType;
use App\Entity\User;
use App\Repository\MarketFavoriteRepository;
use App\Repository\Sde\InvTypeRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\JitaMarketService;
use App\Service\MarketHistoryService;
use App\Service\StructureMarketService;
use App\State\Provider\Market\MarketTypeDetailProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

#[CoversClass(MarketTypeDetailProvider::class)]
class MarketTypeDetailProviderTest extends TestCase
{
    private const int PREFERRED_STRUCTURE_ID = 1000000000011;
    private const int FOLLOWED_STRUCTURE_ID = 1000000000022;

    /** @var array<int, ?float> */
    private array $cachedSellPrices = [];

    /** @var array<int, ?float> */
    private array $cachedBuyPrices = [];

    private Security&Stub $security;
    private InvTypeRepository&Stub $invTypeRepository;
    private JitaMarketService&Stub $jitaMarketService;
    private StructureMarketService&Stub $structureMarketService;
    private MarketHistoryService&Stub $marketHistoryService;
    private MarketFavoriteRepository&Stub $favoriteRepository;
    private MarketTypeDetailProvider $provider;

    protected function setUp(): void
    {
        $this->security = $this->createStub(Security::class);
        $this->invTypeRepository = $this->createStub(InvTypeRepository::class);
        $this->jitaMarketService = $this->createStub(JitaMarketService::class);
        $this->structureMarketService = $this->createStub(StructureMarketService::class);
        $this->marketHistoryService = $this->createStub(MarketHistoryService::class);
        $this->favoriteRepository = $this->createStub(MarketFavoriteRepository::class);

        $this->provider = new MarketTypeDetailProvider(
            new AuthenticatedUser($this->security),
            $this->invTypeRepository,
            $this->jitaMarketService,
            $this->structureMarketService,
            $this->marketHistoryService,
            $this->favoriteRepository);
    }

    // ===========================================
    // Response structure
    // ===========================================

    public function testReturnsMarketTypeDetailResourceWithCorrectProperties(): void
    {
        $user = $this->createUserStub();
        $this->security->method('getUser')->willReturn($user);

        $invType = $this->createInvType(34, 'Tritanium', 'Mineral', 'Material');
        $this->invTypeRepository->method('findByTypeId')->willReturn($invType);

        $this->jitaMarketService->method('getPricesWithFallback')->willReturn([34 => 5.50]);
        $this->jitaMarketService->method('getBuyPricesWithFallback')->willReturn([34 => 5.00]);
        $this->jitaMarketService->method('getOrderBooksWithFallback')->willReturn([
            'sell' => [['price' => 5.50, 'volume' => 1000]],
            'buy' => [['price' => 5.00, 'volume' => 2000]],
        ]);
        $this->jitaMarketService->method('getAverageDailyVolumes')->willReturn([34 => 500000.0]);
        $this->marketHistoryService->method('get30dPriceChange')->willReturn(3.5);
        $this->favoriteRepository->method('findByUserAndType')->willReturn(null);

        $result = $this->provider->provide(new Get(), ['typeId' => 34]);

        $this->assertInstanceOf(MarketTypeDetailResource::class, $result);
        $this->assertSame(34, $result->typeId);
        $this->assertSame('Tritanium', $result->typeName);
        $this->assertSame('Mineral', $result->groupName);
        $this->assertSame('Material', $result->categoryName);
        $this->assertSame(5.50, $result->jitaSell);
        $this->assertSame(5.00, $result->jitaBuy);
        $this->assertSame(500000.0, $result->avgDailyVolume);
        $this->assertSame(3.5, $result->change30d);
        $this->assertFalse($result->isFavorite);
    }

    // ===========================================
    // Spread calculation
    // ===========================================

    public function testSpreadIsCalculated(): void
    {
        $user = $this->createUserStub();
        $this->security->method('getUser')->willReturn($user);

        $invType = $this->createInvType(34, 'Tritanium', 'Mineral', 'Material');
        $this->invTypeRepository->method('findByTypeId')->willReturn($invType);

        $this->jitaMarketService->method('getPricesWithFallback')->willReturn([34 => 200.0]);
        $this->jitaMarketService->method('getBuyPricesWithFallback')->willReturn([34 => 150.0]);
        $this->jitaMarketService->method('getOrderBooksWithFallback')->willReturn(['sell' => [], 'buy' => []]);
        $this->jitaMarketService->method('getAverageDailyVolumes')->willReturn([]);
        $this->marketHistoryService->method('get30dPriceChange')->willReturn(null);
        $this->favoriteRepository->method('findByUserAndType')->willReturn(null);

        $result = $this->provider->provide(new Get(), ['typeId' => 34]);

        // Spread = (200 - 150) / 200 * 100 = 25.0%
        $this->assertSame(25.0, $result->spread);
    }

    // ===========================================
    // Favorite flag
    // ===========================================

    public function testIsFavoriteIsTrueWhenFavoriteExists(): void
    {
        $user = $this->createUserStub();
        $this->security->method('getUser')->willReturn($user);

        $invType = $this->createInvType(34, 'Tritanium', 'Mineral', 'Material');
        $this->invTypeRepository->method('findByTypeId')->willReturn($invType);

        $this->jitaMarketService->method('getPricesWithFallback')->willReturn([34 => 5.0]);
        $this->jitaMarketService->method('getBuyPricesWithFallback')->willReturn([34 => 4.0]);
        $this->jitaMarketService->method('getOrderBooksWithFallback')->willReturn(['sell' => [], 'buy' => []]);
        $this->jitaMarketService->method('getAverageDailyVolumes')->willReturn([]);
        $this->marketHistoryService->method('get30dPriceChange')->willReturn(null);

        $favorite = $this->createStub(MarketFavorite::class);
        $this->favoriteRepository->method('findByUserAndType')->willReturn($favorite);

        $result = $this->provider->provide(new Get(), ['typeId' => 34]);

        $this->assertTrue($result->isFavorite);
    }

    // ===========================================
    // Structure price
    // ===========================================

    public function testStructureSellIsPopulatedWhenUserHasPreferredStructure(): void
    {
        $user = $this->createUserStub(preferredStructureId: 1_000_000_000_123);
        $this->security->method('getUser')->willReturn($user);

        $invType = $this->createInvType(34, 'Tritanium', 'Mineral', 'Material');
        $this->invTypeRepository->method('findByTypeId')->willReturn($invType);

        $this->jitaMarketService->method('getPricesWithFallback')->willReturn([34 => 5.0]);
        $this->jitaMarketService->method('getBuyPricesWithFallback')->willReturn([34 => 4.0]);
        $this->jitaMarketService->method('getOrderBooksWithFallback')->willReturn(['sell' => [], 'buy' => []]);
        $this->jitaMarketService->method('getAverageDailyVolumes')->willReturn([]);
        $this->marketHistoryService->method('get30dPriceChange')->willReturn(null);
        $this->favoriteRepository->method('findByUserAndType')->willReturn(null);
        $this->structureMarketService->method('getLowestSellPrice')->willReturn(4.80);

        $result = $this->provider->provide(new Get(), ['typeId' => 34]);

        $this->assertSame(4.80, $result->structureSell);
    }

    public function testStructureSellIsNullWhenNoPreferredStructure(): void
    {
        $user = $this->createUserStub(preferredStructureId: null);
        $this->security->method('getUser')->willReturn($user);

        $invType = $this->createInvType(34, 'Tritanium', 'Mineral', 'Material');
        $this->invTypeRepository->method('findByTypeId')->willReturn($invType);

        $this->jitaMarketService->method('getPricesWithFallback')->willReturn([34 => 5.0]);
        $this->jitaMarketService->method('getBuyPricesWithFallback')->willReturn([34 => 4.0]);
        $this->jitaMarketService->method('getOrderBooksWithFallback')->willReturn(['sell' => [], 'buy' => []]);
        $this->jitaMarketService->method('getAverageDailyVolumes')->willReturn([]);
        $this->marketHistoryService->method('get30dPriceChange')->willReturn(null);
        $this->favoriteRepository->method('findByUserAndType')->willReturn(null);

        $result = $this->provider->provide(new Get(), ['typeId' => 34]);

        $this->assertNull($result->structureSell);
    }

    public function testStructurePricesListThePreferredStructureThenTheFollowedOnesWithoutDuplicate(): void
    {
        $user = (new User())
            ->setPreferredMarketStructureId(self::PREFERRED_STRUCTURE_ID)
            ->setPreferredMarketStructureName('Perimeter - Preferred hub')
            ->addMarketStructure(self::FOLLOWED_STRUCTURE_ID, 'Jita - Followed hub')
            ->addMarketStructure(self::PREFERRED_STRUCTURE_ID, 'Perimeter - Preferred hub');
        $this->givenTritaniumDetail($user);
        $this->givenStructurePrices(self::PREFERRED_STRUCTURE_ID, 4.8, 4.2);
        $this->givenStructurePrices(self::FOLLOWED_STRUCTURE_ID, 5.25, 4.5);

        $result = $this->provider->provide(new Get(), ['typeId' => 34]);

        $this->assertSame([
            ['structureId' => self::PREFERRED_STRUCTURE_ID, 'structureName' => 'Perimeter - Preferred hub', 'sell' => 4.8, 'buy' => 4.2],
            ['structureId' => self::FOLLOWED_STRUCTURE_ID, 'structureName' => 'Jita - Followed hub', 'sell' => 5.25, 'buy' => 4.5],
        ], $result->structurePrices);
    }

    public function testStructurePricesAreNullWhenTheStructureHasNoCachedPriceForTheType(): void
    {
        $user = (new User())
            ->setPreferredMarketStructureId(self::PREFERRED_STRUCTURE_ID)
            ->setPreferredMarketStructureName('Perimeter - Preferred hub')
            ->addMarketStructure(self::FOLLOWED_STRUCTURE_ID, 'Jita - Followed hub');
        $this->givenTritaniumDetail($user);
        $this->givenStructurePrices(self::PREFERRED_STRUCTURE_ID, 4.8, 4.2);
        $this->givenStructurePrices(self::FOLLOWED_STRUCTURE_ID, null, null);

        $result = $this->provider->provide(new Get(), ['typeId' => 34]);

        $this->assertCount(2, $result->structurePrices);
        $this->assertSame(
            ['structureId' => self::FOLLOWED_STRUCTURE_ID, 'structureName' => 'Jita - Followed hub', 'sell' => null, 'buy' => null],
            $result->structurePrices[1],
        );
    }

    public function testStructurePricesListTheFollowedStructuresWhenNoStructureIsPreferred(): void
    {
        $user = (new User())->addMarketStructure(self::FOLLOWED_STRUCTURE_ID, 'Jita - Followed hub');
        $this->givenTritaniumDetail($user);
        $this->givenStructurePrices(self::FOLLOWED_STRUCTURE_ID, 5.25, 4.5);

        $result = $this->provider->provide(new Get(), ['typeId' => 34]);

        $this->assertSame([
            ['structureId' => self::FOLLOWED_STRUCTURE_ID, 'structureName' => 'Jita - Followed hub', 'sell' => 5.25, 'buy' => 4.5],
        ], $result->structurePrices);
    }

    public function testStructurePricesAreEmptyWithoutAnyStructure(): void
    {
        $this->givenTritaniumDetail(new User());

        $result = $this->provider->provide(new Get(), ['typeId' => 34]);

        $this->assertSame([], $result->structurePrices);
    }

    #[Group('issue-880')]
    public function testFirstFollowedStructureIsTheDetailStructureWhenNoStructureIsPreferred(): void
    {
        $user = (new User())
            ->addMarketStructure(self::FOLLOWED_STRUCTURE_ID, 'Jita - Followed hub')
            ->addMarketStructure(self::PREFERRED_STRUCTURE_ID, 'Perimeter - Second hub');
        $this->givenTritaniumDetail($user);
        $this->givenStructurePrices(self::FOLLOWED_STRUCTURE_ID, 5.25, 4.5);
        $this->givenStructurePrices(self::PREFERRED_STRUCTURE_ID, 4.8, 4.2);

        $result = $this->provider->provide(new Get(), ['typeId' => 34]);

        $this->assertTrue($result->hasPreferredStructure);
        $this->assertSame('Jita - Followed hub', $result->structureName);
        $this->assertSame(5.25, $result->structureSell);
        $this->assertSame(4.5, $result->structureBuy);
    }

    public function testStructureSellKeepsReadingThePreferredStructureOnly(): void
    {
        $user = (new User())
            ->setPreferredMarketStructureId(self::PREFERRED_STRUCTURE_ID)
            ->setPreferredMarketStructureName('Perimeter - Preferred hub')
            ->addMarketStructure(self::FOLLOWED_STRUCTURE_ID, 'Jita - Followed hub');
        $this->givenTritaniumDetail($user);
        $this->givenStructurePrices(self::PREFERRED_STRUCTURE_ID, 4.8, 4.2);
        $this->givenStructurePrices(self::FOLLOWED_STRUCTURE_ID, 5.25, 4.5);

        $result = $this->provider->provide(new Get(), ['typeId' => 34]);

        $this->assertSame(4.8, $result->structureSell);
        $this->assertSame(4.2, $result->structureBuy);
        $this->assertSame('Perimeter - Preferred hub', $result->structureName);
        $this->assertTrue($result->hasPreferredStructure);
    }

    // ===========================================
    // Error cases
    // ===========================================

    public function testThrowsUnauthorizedWhenNoUser(): void
    {
        $this->security->method('getUser')->willReturn(null);

        $this->expectException(UnauthorizedHttpException::class);

        $this->provider->provide(new Get(), ['typeId' => 34]);
    }

    public function testThrowsNotFoundWhenTypeDoesNotExist(): void
    {
        $user = $this->createUserStub();
        $this->security->method('getUser')->willReturn($user);
        $this->invTypeRepository->method('findByTypeId')->willReturn(null);

        $this->expectException(NotFoundHttpException::class);

        $this->provider->provide(new Get(), ['typeId' => 99999]);
    }

    // ===========================================
    // Helpers
    // ===========================================

    private function givenTritaniumDetail(User $user): void
    {
        $this->security->method('getUser')->willReturn($user);
        $this->invTypeRepository->method('findByTypeId')->willReturn($this->createInvType(34, 'Tritanium', 'Mineral', 'Material'));
        $this->jitaMarketService->method('getPricesWithFallback')->willReturn([34 => 5.0]);
        $this->jitaMarketService->method('getBuyPricesWithFallback')->willReturn([34 => 4.0]);
        $this->jitaMarketService->method('getOrderBooksWithFallback')->willReturn(['sell' => [], 'buy' => []]);
        $this->jitaMarketService->method('getAverageDailyVolumes')->willReturn([]);
        $this->marketHistoryService->method('get30dPriceChange')->willReturn(null);
        $this->favoriteRepository->method('findByUserAndType')->willReturn(null);
    }

    private function givenStructurePrices(int $structureId, ?float $sell, ?float $buy): void
    {
        $this->cachedSellPrices[$structureId] = $sell;
        $this->cachedBuyPrices[$structureId] = $buy;
        $this->structureMarketService->method('getLowestSellPrice')->willReturnCallback(fn (int $id): ?float => $this->cachedSellPrices[$id] ?? null);
        $this->structureMarketService->method('getHighestBuyPrice')->willReturnCallback(fn (int $id): ?float => $this->cachedBuyPrices[$id] ?? null);
        $this->structureMarketService->method('getLowestSellPrices')->willReturnCallback(
            fn (int $id, array $typeIds): array => $this->cachedSellPrices[$id] === null ? [] : [34 => $this->cachedSellPrices[$id]],
        );
        $this->structureMarketService->method('getHighestBuyPrices')->willReturnCallback(
            fn (int $id, array $typeIds): array => $this->cachedBuyPrices[$id] === null ? [] : [34 => $this->cachedBuyPrices[$id]],
        );
    }

    private function createUserStub(?int $preferredStructureId = null): User
    {
        return (new User())->setPreferredMarketStructureId($preferredStructureId);
    }

    private function createInvType(int $typeId, string $typeName, string $groupName, string $categoryName): InvType
    {
        $category = new InvCategory();
        $category->setCategoryName($categoryName);

        $group = new InvGroup();
        $group->setGroupName($groupName);
        $group->setCategory($category);

        $type = new InvType();
        $type->setTypeId($typeId);
        $type->setTypeName($typeName);
        $type->setGroup($group);

        return $type;
    }
}
