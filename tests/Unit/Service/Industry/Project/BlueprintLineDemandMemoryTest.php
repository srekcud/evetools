<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProjectBomLine;
use App\Entity\Sde\IndustryActivityProduct;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Service\Industry\Project\BlueprintLineDemand;
use App\Service\Memory\ReadScopeMemory;
use App\Tests\Unit\Industry\Application\Double\InMemoryDecryptors;
use App\Tests\Unit\Industry\Application\Double\InMemoryInventionCatalog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(BlueprintLineDemand::class)]
#[Group('issue-1569')]
final class BlueprintLineDemandMemoryTest extends TestCase
{
    private const int PRODUCT_TYPE_ID = 12005;
    private const int BLUEPRINT_TYPE_ID = 12006;

    public function testBlueprintOfAProductIsReadOncePerReadScope(): void
    {
        $repository = $this->createMock(IndustryActivityProductRepository::class);
        $repository->expects(self::once())->method('findBlueprintForProduct')->willReturn(
            (new IndustryActivityProduct())->setTypeId(self::BLUEPRINT_TYPE_ID)->setActivityId(1)->setProductTypeId(self::PRODUCT_TYPE_ID)->setQuantity(1),
        );
        $demand = new BlueprintLineDemand(new InMemoryInventionCatalog([], []), new InMemoryDecryptors([]), $repository, $memory = new ReadScopeMemory());
        $lines = [$this->copyLine()];

        [$first, $second] = $memory->within(fn (): array => [
            $demand->of($lines, [], [], [], []),
            $demand->of($lines, [], [], [], []),
        ]);

        self::assertEquals($first, $second);
    }

    public function testProductWithoutBlueprintIsAlsoRememberedWithinTheReadScope(): void
    {
        $repository = $this->createMock(IndustryActivityProductRepository::class);
        $repository->expects(self::once())->method('findBlueprintForProduct')->willReturn(null);
        $demand = new BlueprintLineDemand(new InMemoryInventionCatalog([], []), new InMemoryDecryptors([]), $repository, $memory = new ReadScopeMemory());
        $lines = [$this->copyLine()];

        $memory->within(function () use ($demand, $lines): void {
            $demand->of($lines, [], [], [], []);
            $demand->of($lines, [], [], [], []);
        });
    }

    private function copyLine(): IndustryProjectBomLine
    {
        return (new IndustryProjectBomLine())
            ->setTypeId(self::PRODUCT_TYPE_ID)
            ->setTypeName('Ishtar')
            ->setIsJob(true)
            ->setJobGroup('blueprint')
            ->setActivityType(IndustryProjectBomLine::ACTIVITY_COPY)
            ->setRuns(1);
    }
}
