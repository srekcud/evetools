<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\User;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\OutputPerRun;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\Recipe;
use App\Industry\Domain\RecipeMaterial;
use App\Industry\Domain\Runs;
use App\Service\Industry\Project\LaunchedJobNeeds;
use App\Tests\Unit\Industry\Application\Double\InMemoryRigCategories;
use App\Tests\Unit\Industry\Application\Double\InMemoryUserProductionStructures;
use App\Tests\Unit\Industry\Domain\Double\InMemoryBlueprintCatalog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

#[CoversClass(LaunchedJobNeeds::class)]
#[Group('issue-2214')]
final class LaunchedJobNeedsForJobsTest extends TestCase
{
    use BuildsChainBomLines;

    private const string OWNER_ID = '01970000-0000-7000-8000-000000002214';
    private const int MANUFACTURED_PRODUCT = 2_214_101;
    private const int REACTION_PRODUCT = 2_214_102;
    private const int PRODUCT_WITHOUT_RECIPE = 2_214_103;
    private const int TRITANIUM = 34;
    private const int CADMIUM = 16_647;

    public function testMaterialsAreRoundedOncePerJobAndSummedOverTheJobs(): void
    {
        $line = $this->jobLine(self::MANUFACTURED_PRODUCT, 'Manufactured product', 'final', null, 10, 'manufacturing', 10);

        self::assertSame([[self::TRITANIUM => 27], [self::TRITANIUM => 30]], $this->needsOfJobs($line, [[10], array_fill(0, 10, 1)]));
    }

    public function testAReactionIgnoresTheMeOfTheLine(): void
    {
        $line = $this->jobLine(self::REACTION_PRODUCT, 'Reaction product', 'component', null, 10, 'reaction', 10, 0);

        self::assertSame([[self::CADMIUM => 70]], $this->needsOfJobs($line, [[4, 6]]));
    }

    public function testAManufacturingLineWithoutMeIsUnderivable(): void
    {
        $line = $this->jobLine(self::MANUFACTURED_PRODUCT, 'Manufactured product', 'final', null, 10, 'manufacturing', null);

        self::assertNull($this->needsOfJobs($line, [[10]]));
    }

    public function testAProductWithoutRecipeIsUnderivable(): void
    {
        $line = $this->jobLine(self::PRODUCT_WITHOUT_RECIPE, 'Product without recipe', 'final', null, 10, 'manufacturing', 10);

        self::assertNull($this->needsOfJobs($line, [[10]]));
    }

    public function testAnOwnerWithoutIdentifierIsAnError(): void
    {
        $line = $this->jobLine(self::MANUFACTURED_PRODUCT, 'Manufactured product', 'final', null, 10, 'manufacturing', 10);
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The owner of the project has no identifier.');

        $this->needsOfJobs($line, [[10]], new User());
    }

    /**
     * @param list<list<int>> $jobRunsLists
     *
     * @return list<array<int, int>>|null
     */
    private function needsOfJobs(IndustryProjectBomLine $line, array $jobRunsLists, ?User $owner = null): ?array
    {
        if (null === $owner) {
            $owner = new User();
            (new \ReflectionProperty(User::class, 'id'))->setValue($owner, Uuid::fromString(self::OWNER_ID));
        }
        $catalog = new InMemoryBlueprintCatalog(
            new Recipe(self::MANUFACTURED_PRODUCT, ActivityKind::Manufacturing, new OutputPerRun(1), [new RecipeMaterial(self::TRITANIUM, new Quantity(3))], new Runs(1_000), 3_600),
            new Recipe(self::REACTION_PRODUCT, ActivityKind::Reaction, new OutputPerRun(1), [new RecipeMaterial(self::CADMIUM, new Quantity(7))], new Runs(1_000), 3_600),
        );

        return (new LaunchedJobNeeds($catalog, new InMemoryUserProductionStructures([self::OWNER_ID => []]), new InMemoryRigCategories()))
            ->ofJobLists(new IndustryProject($owner), $line, array_map(static fn (array $jobRuns): array => array_map(static fn (int $runs): Runs => new Runs($runs), $jobRuns), $jobRunsLists));
    }
}
