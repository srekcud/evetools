<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\User;
use App\Industry\Application\InventionCatalog;
use App\Industry\Application\InventionRecipe;
use App\Industry\Domain\Runs;
use App\Service\Industry\Project\InventedProductsReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(InventedProductsReader::class)]
#[Group('issue-806')]
final class InventedProductsReaderTest extends TestCase
{
    use BuildsChainBomLines;

    private const int ISHTAR = 12_005;
    private const int HAIL_L = 12_779;
    private const int RIFTER = 587;

    public function testInventedProductsAddUpTheRunsOfTheirManufacturingLinesAndLeaveOutProductsWithoutInvention(): void
    {
        $inventionCatalog = $this->createStub(InventionCatalog::class);
        $inventionCatalog->method('inventionOf')->willReturnCallback(static fn (int $productTypeId): ?InventionRecipe => match ($productTypeId) {
            self::ISHTAR => new InventionRecipe(11_000, 11_001, 0.3, new Runs(10), []),
            self::HAIL_L => new InventionRecipe(898, 197, 0.4, new Runs(4), []),
            default => null,
        });
        $project = new IndustryProject(new User());
        $project->addBomLine($this->jobLine(self::ISHTAR, 'Ishtar', 'final', null, 6));
        $project->addBomLine($this->jobLine(self::ISHTAR, 'Ishtar', 'component', self::HAIL_L, 9));
        $project->addBomLine($this->jobLine(self::HAIL_L, 'Hail L', 'final', null, 4));
        $project->addBomLine($this->jobLine(self::HAIL_L, 'Hail L', 'blueprint', null, 3, 'invention'));
        $project->addBomLine($this->jobLine(self::RIFTER, 'Rifter', 'final', null, 20));

        $inventedProducts = (new InventedProductsReader($inventionCatalog))->inventedProductsOf($project);

        self::assertSame(
            [self::ISHTAR => ['typeName' => 'Ishtar', 'manufacturingRuns' => 15], self::HAIL_L => ['typeName' => 'Hail L', 'manufacturingRuns' => 4]],
            $inventedProducts,
        );
    }
}
