<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\CachedIndustryJob;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectJobMatch;
use App\Entity\User;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\OutputPerRun;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\Recipe;
use App\Industry\Domain\RecipeMaterial;
use App\Industry\Domain\Runs;
use App\Repository\IndustryProjectBomLineRepository;
use App\Service\Industry\Project\StartedJobConsumptionReader;
use App\Tests\Unit\Industry\Domain\Double\InMemoryBlueprintCatalog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

#[CoversClass(StartedJobConsumptionReader::class)]
#[Group('issue-1140')]
final class StartedJobConsumptionReaderTest extends TestCase
{
    use BuildsChainBomLines;
    use BuildsLaunchedJobNeeds;

    private const int CADMIUM = 16_647;
    private const int SILICON = 16_636;
    private const int REACTION_PRODUCT = 1_140_101;
    private const int REACTION_RUNS = 12;
    private const int CADMIUM_PER_RUN = 105;
    private const int SILICON_PER_RUN = 70;
    private const string REMOVED_STRUCTURE_ID = '01970000-0000-7000-8000-00000000b114';

    public function testAProjectWithoutStartedJobHasConsumedNothing(): void
    {
        $line = $this->reactionLine();
        $line->addJobMatch($this->match(CachedIndustryJob::STATUS_CANCELLED, 12, 1_140_201));
        $unmatchedLine = $this->jobLine(self::REACTION_PRODUCT + 1, 'Other reaction', 'final', null, 5);

        $consumption = $this->readerOver([$line, $unmatchedLine])->of($this->project());

        self::assertFalse($consumption->isUnknown());
        self::assertSame(0, $consumption->consumedOf(self::CADMIUM));
    }

    #[Group('issue-1825')]
    public function testConsumptionFollowsTheStartedRunsOnTheRecipeOfTheLaunchedLine(): void
    {
        $line = $this->reactionLine();
        $line->addJobMatch($this->match(CachedIndustryJob::STATUS_ACTIVE, 9, 1_140_202));

        $consumption = $this->readerOver([$line])->of($this->project());

        self::assertFalse($consumption->isUnknown());
        self::assertSame([945, 630], [$consumption->consumedOf(self::CADMIUM), $consumption->consumedOf(self::SILICON)]);
    }

    #[Group('issue-1825')]
    public function testARemovedPlannedStructureMakesTheMaterialsOfTheLineUnknownAndNamesIt(): void
    {
        $line = $this->reactionLine()->setPlannedStructureId(self::REMOVED_STRUCTURE_ID);
        $line->addJobMatch($this->match(CachedIndustryJob::STATUS_DELIVERED, 12, 1_140_203));

        $consumption = $this->readerOver([$line])->of($this->project());

        self::assertSame([true, true, false], [$consumption->isUnknownFor(self::CADMIUM), $consumption->isUnknownFor(self::SILICON), $consumption->isUnknownFor(34)]);
        self::assertSame(['Reaction product'], $consumption->unknownLineNames());
    }

    private function readerOver(array $jobLines): StartedJobConsumptionReader
    {
        $repository = $this->createStub(IndustryProjectBomLineRepository::class);
        $repository->method('findJobLinesWithMatchesByProject')->willReturn($jobLines);
        $recipe = new Recipe(
            self::REACTION_PRODUCT,
            ActivityKind::Reaction,
            new OutputPerRun(200),
            [new RecipeMaterial(self::CADMIUM, new Quantity(self::CADMIUM_PER_RUN)), new RecipeMaterial(self::SILICON, new Quantity(self::SILICON_PER_RUN))],
            new Runs(1_000),
            3_600,
        );

        return new StartedJobConsumptionReader($repository, $this->launchedJobNeeds(new InMemoryBlueprintCatalog($recipe)));
    }

    private function project(): IndustryProject
    {
        $owner = new User();
        (new \ReflectionProperty(User::class, 'id'))->setValue($owner, Uuid::fromString('01970000-0000-7000-8000-000000001140'));

        return (new IndustryProject())->setOwner($owner);
    }

    private function reactionLine(): IndustryProjectBomLine
    {
        return $this->jobLine(self::REACTION_PRODUCT, 'Reaction product', 'final', null, self::REACTION_RUNS, 'reaction', 0, 0);
    }

    private function match(string $status, int $runs, int $esiJobId): IndustryProjectJobMatch
    {
        return (new IndustryProjectJobMatch())->setEsiJobId($esiJobId)->setStatus($status)->setRuns($runs);
    }
}
