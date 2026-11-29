<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Provider\Industry;

use ApiPlatform\Metadata\Get;
use App\ApiResource\Industry\ProductRelicsResource;
use App\Industry\Application\InventionRecipe;
use App\Industry\Domain\Runs;
use App\State\Provider\Industry\ProductRelicsProvider;
use App\Tests\Unit\Industry\Application\Double\InMemoryInventionCatalog;
use App\Service\TypeNameResolver;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('issue-1490')]
final class ProductRelicsProviderTest extends TestCase
{
    private const int TACTICAL_DESTROYER = 990_006;
    private const int INTACT_RELIC = 990_007;
    private const int MALFUNCTIONING_RELIC = 990_009;
    private const int HAIL_L = 12_779;

    public function testProductInventedFromRelicsListsEachRelicWithItsNameProbabilityAndRunsDefaultFirst(): void
    {
        $resource = $this->provide(self::TACTICAL_DESTROYER);

        self::assertSame(self::TACTICAL_DESTROYER, $resource->typeId);
        self::assertSame(
            [
                ['typeId' => self::INTACT_RELIC, 'name' => 'Intact Hull Section', 'baseProbability' => 0.26, 'runs' => 20],
                ['typeId' => self::MALFUNCTIONING_RELIC, 'name' => 'Malfunctioning Hull Section', 'baseProbability' => 0.21, 'runs' => 10],
            ],
            $resource->relics,
        );
    }

    public function testProductThatIsNotInventedFromARelicHasNoRelic(): void
    {
        self::assertSame([], $this->provide(self::HAIL_L)->relics);
    }

    private function provide(int $typeId): ProductRelicsResource
    {
        $catalog = new InMemoryInventionCatalog([], [
            self::TACTICAL_DESTROYER => [
                new InventionRecipe(self::INTACT_RELIC, null, 0.26, new Runs(20), []),
                new InventionRecipe(self::MALFUNCTIONING_RELIC, null, 0.21, new Runs(10), []),
            ],
        ]);
        $names = $this->createStub(TypeNameResolver::class);
        $names->method('findName')->willReturnCallback(
            static fn (int $relicTypeId): ?string => [self::INTACT_RELIC => 'Intact Hull Section', self::MALFUNCTIONING_RELIC => 'Malfunctioning Hull Section'][$relicTypeId] ?? null,
        );

        return (new ProductRelicsProvider($catalog, $names))->provide(new Get(), ['typeId' => $typeId]);
    }
}
