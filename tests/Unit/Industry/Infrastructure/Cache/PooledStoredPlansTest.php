<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Infrastructure\Cache;

use App\Industry\Application\FavoriteSystems;
use App\Industry\Application\PlannedProduction;
use App\Industry\Application\ProductionPlanning;
use App\Industry\Application\ProductionPlanRequest;
use App\Industry\Domain\BlueprintEfficiency;
use App\Industry\Domain\MaterialEfficiency;
use App\Industry\Domain\PlanTarget;
use App\Industry\Domain\Runs;
use App\Industry\Domain\SecurityClass;
use App\Industry\Domain\TimeEfficiency;
use App\Industry\Infrastructure\Cache\PooledStoredPlans;
use App\Repository\SdeBuildStateRepository;
use App\Tests\Unit\Industry\Application\Double\InMemoryRigCategories;
use App\Tests\Unit\Industry\Application\Double\InMemorySystemCostIndices;
use App\Tests\Unit\Industry\Application\Double\ProductionStructures;
use App\Tests\Unit\Industry\Domain\Double\InMemoryBlueprintCatalog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Marshaller\DefaultMarshaller;
use Symfony\Component\Cache\Marshaller\DeflateMarshaller;

#[CoversClass(PooledStoredPlans::class)]
#[Group('issue-2187')]
final class PooledStoredPlansTest extends TestCase
{
    private const int BUILD = 3_100_000;
    private const int NEXT_BUILD = 3_100_001;
    private const int FERNITE_CARBIDE = 16673;
    private const int REACTION_SYSTEM = 30002187;
    private const string PROJECT = '01890a5d-ac96-774b-bcce-b302099a8001';
    private const string OTHER_PROJECT = '01890a5d-ac96-774b-bcce-b302099a8002';
    private const string OWNER = '01890a5d-ac96-774b-bcce-b302099a8057';
    private const string OTHER_OWNER = '01890a5d-ac96-774b-bcce-b302099a8058';

    private ArrayAdapter $pool;
    private string $containerFile;
    private AbstractLogger $logger;
    private int $computations = 0;

    protected function setUp(): void
    {
        $this->pool = new ArrayAdapter();
        $this->containerFile = tempnam(sys_get_temp_dir(), 'container');
        touch($this->containerFile, 1_000_000);
        $this->logger = new class extends AbstractLogger {
            public array $levels = [];

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->levels[] = $level;
            }
        };
    }

    protected function tearDown(): void
    {
        @unlink($this->containerFile);
    }

    public function testASecondReadWithoutChangeServesThePlanComputedByTheFirstOne(): void
    {
        $first = $this->read($this->storedPlans());
        $second = $this->read($this->storedPlans());

        self::assertSame(1, $this->computations);
        self::assertEquals($first, $second);
    }

    public function testAStoredPlanKeepsTheIntermediateJobsAsTheSameInstancesAsThePlanJobs(): void
    {
        $computed = $this->read($this->storedPlans());
        $served = $this->read($this->storedPlans());

        self::assertSame(1, $this->computations);
        self::assertEquals($computed, $served);
        self::assertCount(2, array_intersect([16656, 16660], array_keys($served->plan->intermediates)));
        foreach ($served->plan->intermediates as $productTypeId => $intermediate) {
            self::assertSame($served->plan->jobsFor($productTypeId)[0], $intermediate->jobs[0]);
        }
    }

    public function testACopyCostIndexMovingFromFourToFivePercentComputesThePlanAgain(): void
    {
        $this->read($this->storedPlans(copyIndex: 0.04));
        $this->read($this->storedPlans(copyIndex: 0.04));
        self::assertSame(1, $this->computations);

        $this->read($this->storedPlans(copyIndex: 0.05));

        self::assertSame(2, $this->computations);
    }

    public function testANewSdeBuildOrANewApplicationVersionComputesThePlanAgain(): void
    {
        $this->read($this->storedPlans());
        $this->read($this->storedPlans());
        self::assertSame(1, $this->computations);

        $this->read($this->storedPlans(build: self::NEXT_BUILD));
        self::assertSame(2, $this->computations);

        touch($this->containerFile, 2_000_000);
        $this->read($this->storedPlans(build: self::NEXT_BUILD));
        self::assertSame(3, $this->computations);
    }

    public function testAnotherProjectOrAnotherOwnerNeverReadsTheStoredPlan(): void
    {
        $this->read($this->storedPlans());
        $this->read($this->storedPlans());
        self::assertSame(1, $this->computations);

        $this->read($this->storedPlans(), projectId: self::OTHER_PROJECT);
        $this->read($this->storedPlans(), ownerId: self::OTHER_OWNER);

        self::assertSame(3, $this->computations);
    }

    public function testNothingIsStoredWithoutAnImportedSdeBuildNorWithoutAContainerFile(): void
    {
        $this->read($this->storedPlans());
        self::assertCount(1, $this->pool->getValues());

        $this->read($this->storedPlans(build: null));
        $this->read($this->storedPlans(build: null));
        $missingFile = $this->storedPlans(containerFile: $this->containerFile.'.missing');
        $this->read($missingFile);
        $this->read($missingFile);

        self::assertSame(5, $this->computations);
        self::assertCount(1, $this->pool->getValues());
    }

    public function testAFailingComputationReachesTheCallerEveryTimeAndOnlyTheSuccessfulPlanIsStored(): void
    {
        $storedPlans = $this->storedPlans();
        $failure = static fn (): never => throw new \DomainException('Production cycle on type 16673');

        foreach ([1, 2] as $attempt) {
            try {
                $storedPlans->remember(self::PROJECT, self::OWNER, $this->request(), $failure);
                self::fail('The failure of the computation must reach the caller.');
            } catch (\DomainException $e) {
                self::assertSame('Production cycle on type 16673', $e->getMessage());
            }
        }
        self::assertCount(0, $this->pool->getValues());

        $this->read($storedPlans);
        $this->read($storedPlans);

        self::assertSame(1, $this->computations);
    }

    public function testAnUnreadableStoredPlanIsComputedAgainReplacedAndLoggedAsAWarning(): void
    {
        $original = $this->read($this->storedPlans());
        $keys = array_keys($this->pool->getValues());
        self::assertCount(1, $keys);
        $item = $this->pool->getItem($keys[0]);
        $item->set('garbage');
        $this->pool->save($item);

        $recomputed = $this->read($this->storedPlans());
        $served = $this->read($this->storedPlans());

        self::assertSame(2, $this->computations);
        self::assertEquals($original, $recomputed);
        self::assertEquals($original, $served);
        self::assertSame([LogLevel::WARNING], $this->logger->levels);
    }

    public function testTenRequestsOfAProjectShareOnePoolItemThatKeepsTheFourLatestPlans(): void
    {
        $computed = [];
        foreach (range(191, 200) as $runs) {
            $computed[$runs] = $this->read($this->storedPlans(), runs: $runs);
        }
        self::assertSame(10, $this->computations);
        self::assertCount(1, $this->pool->getValues());

        foreach ([197, 198, 199, 200] as $runs) {
            self::assertEquals($computed[$runs], $this->read($this->storedPlans(), runs: $runs));
        }
        self::assertSame(10, $this->computations);

        $this->read($this->storedPlans(), runs: 191);

        self::assertSame(11, $this->computations);
        self::assertCount(1, $this->pool->getValues());
    }

    public function testThePoolHoldsOneItemPerProjectAndOwnerWhateverTheBuildAndTheVersion(): void
    {
        $this->read($this->storedPlans());
        $this->read($this->storedPlans(build: self::NEXT_BUILD));
        touch($this->containerFile, 2_000_000);
        $this->read($this->storedPlans(build: self::NEXT_BUILD));
        self::assertSame(3, $this->computations);
        self::assertCount(1, $this->pool->getValues());

        $this->read($this->storedPlans(), projectId: self::OTHER_PROJECT);
        $this->read($this->storedPlans(), ownerId: self::OTHER_OWNER);

        self::assertCount(3, $this->pool->getValues());
    }

    #[DataProvider('readableValuesThatAreNoPlan')]
    public function testAStoredValueThatDoesNotGiveBackAPlanIsComputedAgainWithAWarning(string $storedValue): void
    {
        $original = $this->read($this->storedPlans());
        $this->overwriteStoredStrings($storedValue);

        $recomputed = $this->read($this->storedPlans());

        self::assertSame(2, $this->computations);
        self::assertEquals($original, $recomputed);
        self::assertSame([LogLevel::WARNING], $this->logger->levels);
    }

    public static function readableValuesThatAreNoPlan(): iterable
    {
        yield 'an object that is no plan' => [(new DeflateMarshaller(new DefaultMarshaller()))->marshall(['value' => new \stdClass()], $failed)['value']];
        yield 'an object whose deserialization raises an Error' => [\sprintf('O:%d:"%s":1:{s:5:"value";s:3:"abc";}', \strlen(Runs::class), Runs::class)];
    }

    private function overwriteStoredStrings(string $replacement): void
    {
        $keys = array_keys($this->pool->getValues());
        self::assertCount(1, $keys);
        $item = $this->pool->getItem($keys[0]);
        $value = $item->get();
        if (\is_array($value)) {
            array_walk_recursive($value, static function (mixed &$leaf) use ($replacement): void {
                if (\is_string($leaf)) {
                    $leaf = $replacement;
                }
            });
        } else {
            $value = $replacement;
        }
        $this->pool->save($item->set($value));
    }

    private function read(PooledStoredPlans $storedPlans, string $projectId = self::PROJECT, string $ownerId = self::OWNER, int $runs = 196): PlannedProduction
    {
        $request = $this->request($runs);

        return $storedPlans->remember($projectId, $ownerId, $request, function () use ($request): PlannedProduction {
            ++$this->computations;

            return (new ProductionPlanning(InMemoryBlueprintCatalog::fromSdeFixture(), InMemorySystemCostIndices::none(), new InMemoryRigCategories()))
                ->planWithStructuresOf($request);
        });
    }

    private function request(int $runs = 196): ProductionPlanRequest
    {
        return new ProductionPlanRequest(
            [new PlanTarget(self::FERNITE_CARBIDE, new Runs($runs), new BlueprintEfficiency(new MaterialEfficiency(0), new TimeEfficiency(0)))],
            [ProductionStructures::tatara('aaa', SecurityClass::NullSec, self::REACTION_SYSTEM)],
            new FavoriteSystems(null, self::REACTION_SYSTEM),
            keepsEveryTarget: true,
        );
    }

    private function storedPlans(?int $build = self::BUILD, float $copyIndex = 0.04, ?string $containerFile = null): PooledStoredPlans
    {
        $buildState = $this->createStub(SdeBuildStateRepository::class);
        $buildState->method('importedBuildNumber')->willReturn($build);

        return new PooledStoredPlans(
            $this->pool,
            $buildState,
            new InMemorySystemCostIndices([self::REACTION_SYSTEM => ['Copying' => $copyIndex]]),
            $this->logger,
            $containerFile ?? $this->containerFile,
        );
    }
}
