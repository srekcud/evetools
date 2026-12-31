<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project\Action;

use App\Entity\IndustryProject;
use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Industry\Domain\LaunchJobGroup;
use App\Repository\Sde\IndustryBlueprintRepository;
use App\Service\Industry\Project\Action\FreeJobSlots;
use App\Service\Industry\Project\Action\LaunchJobSplitter;
use App\Service\Industry\Project\Action\NoFreeJobSlots;
use App\Tests\Unit\Service\Industry\Project\InMemoryFreeJobSlots;
use App\Tests\Unit\State\Provider\Industry\Project\BuildsWorkshopProjects;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(LaunchJobSplitter::class)]
#[Group('issue-1737')]
final class LaunchJobSplitterTest extends TestCase
{
    use BuildsWorkshopProjects;

    private const int ALLOY = 16_670;
    private const int ISHTAR = 12_005;

    public function testLineWithARunLimitIsSplitUnderItAndSpreadOverTheFreeSlotsOfItsActivity(): void
    {
        [$project, $owner, $reaction] = $this->projectWithOneReactionLine();
        $splitter = new LaunchJobSplitter($this->blueprints([self::ALLOY => 544]), new InMemoryFreeJobSlots(['Alpha' => 9], ['Bravo' => 2]));

        $splits = $splitter->splitsOf($project, $owner, [$reaction => 693]);

        self::assertEquals([$reaction => [new LaunchJobGroup('Bravo', 347, 1), new LaunchJobGroup('Bravo', 346, 1)]], $splits);
    }

    #[Group('issue-1905')]
    public function testLineIsSplitUnderTheDurationCapOfItsRuns(): void
    {
        [$project, $owner, $reaction] = $this->projectWithOneReactionLine();
        $splitter = new LaunchJobSplitter($this->blueprints([self::ALLOY => 544]), new InMemoryFreeJobSlots([], ['Alpha' => 1]), new InMemoryJobRunCaps([$reaction => 48]));

        $splits = $splitter->splitsOf($project, $owner, [$reaction => 100]);

        self::assertEquals([$reaction => [new LaunchJobGroup('Alpha', 34, 1), new LaunchJobGroup(null, 33, 2)]], $splits);
    }

    #[Group('issue-2186')]
    public function testFinalLineOfAFixedRunsProjectIsOneJobWhateverTheFreeSlotsAndTheDurationCap(): void
    {
        [$project, $owner, $line] = $this->fixedRunsProjectWithOneLine('final');
        $splitter = new LaunchJobSplitter($this->blueprints([self::ALLOY => 544]), new InMemoryFreeJobSlots([], ['Alpha' => 9]), new InMemoryJobRunCaps([$line => 48]));

        $splits = $splitter->splitsOf($project, $owner, [$line => 196]);

        self::assertEquals([$line => [new LaunchJobGroup('Alpha', 196, 1)]], $splits);
    }

    #[Group('issue-2186')]
    public function testFinalLineOfAFixedRunsProjectIsStillSplitUnderTheRunLimitOfItsBlueprint(): void
    {
        [$project, $owner, $line] = $this->fixedRunsProjectWithOneLine('final');
        $splitter = new LaunchJobSplitter($this->blueprints([self::ALLOY => 100]), new InMemoryFreeJobSlots([], ['Alpha' => 9]));

        $splits = $splitter->splitsOf($project, $owner, [$line => 196]);

        self::assertEquals([$line => [new LaunchJobGroup('Alpha', 98, 2)]], $splits);
    }

    #[Group('issue-2186')]
    public function testIntermediateLineOfAFixedRunsProjectIsStillSpreadOverTheFreeSlots(): void
    {
        [$project, $owner, $line] = $this->fixedRunsProjectWithOneLine('component');
        $splitter = new LaunchJobSplitter($this->blueprints([self::ALLOY => 544]), new InMemoryFreeJobSlots([], ['Alpha' => 2]));

        $splits = $splitter->splitsOf($project, $owner, [$line => 196]);

        self::assertEquals([$line => [new LaunchJobGroup('Alpha', 98, 2)]], $splits);
    }

    public function testLineWithoutKnownRunLimitHasNoSplit(): void
    {
        [$project, $owner, $reaction] = $this->projectWithOneReactionLine();

        self::assertSame([], (new LaunchJobSplitter($this->blueprints([]), new NoFreeJobSlots()))->splitsOf($project, $owner, [$reaction => 693]));
    }

    public function testLineThatIsNotAManufacturingOrReactionJobHasNoSplit(): void
    {
        $owner = $this->pilot();
        $project = $this->workshopProject('Copies', ProjectStatus::InProgress, $owner);
        $copy = $this->jobOf($project, self::ISHTAR, 'Ishtar', 'blueprint', 30, 30, 0)->setActivityType('copy');

        $splits = (new LaunchJobSplitter($this->blueprints([self::ISHTAR => 10]), new NoFreeJobSlots()))->splitsOf($project, $owner, [$copy->getId()->toRfc4122() => 30]);

        self::assertSame([], $splits);
    }

    public function testLineAbsentFromTheProjectIsIgnored(): void
    {
        [$project, $owner] = $this->projectWithOneReactionLine();

        self::assertSame([], (new LaunchJobSplitter($this->blueprints([self::ALLOY => 544]), new NoFreeJobSlots()))->splitsOf($project, $owner, ['unknown-line' => 693]));
    }

    public function testSlotsAreNotReadWhenNoLineHasRunsToSplit(): void
    {
        [$project, $owner] = $this->projectWithOneReactionLine();
        $slots = $this->createMock(FreeJobSlots::class);
        $slots->expects(self::never())->method('of');

        self::assertSame([], (new LaunchJobSplitter($this->blueprints([self::ALLOY => 544]), $slots))->splitsOf($project, $owner, []));
    }

    /**
     * @return array{IndustryProject, User, string}
     */
    private function projectWithOneReactionLine(): array
    {
        $owner = $this->pilot();
        $project = $this->workshopProject('Reactions', ProjectStatus::InProgress, $owner);
        $line = $this->jobOf($project, self::ALLOY, 'Crystallite Alloy', 'component', 693, 693, 0)->setActivityType('reaction');

        return [$project, $owner, $line->getId()->toRfc4122()];
    }

    /**
     * @return array{IndustryProject, User, string}
     */
    private function fixedRunsProjectWithOneLine(string $jobGroup): array
    {
        $owner = $this->pilot();
        $project = $this->workshopProject('Precise reactions', ProjectStatus::InProgress, $owner);
        $project->changeProductionSettings($project->getProductionSettings()->withFixedRuns(true));
        $line = $this->jobOf($project, self::ALLOY, 'Crystallite Alloy', $jobGroup, 196, 196, 0)->setActivityType('reaction');

        return [$project, $owner, $line->getId()->toRfc4122()];
    }

    /**
     * @param array<int, int> $limits
     */
    private function blueprints(array $limits): IndustryBlueprintRepository
    {
        $blueprints = $this->createStub(IndustryBlueprintRepository::class);
        $blueprints->method('maxProductionLimitsByProduct')->willReturn($limits);

        return $blueprints;
    }
}
