<?php

declare(strict_types=1);

namespace App\Tests\Integration\Industry\Infrastructure\Cache;

use App\Entity\SdeBuildState;
use App\Industry\Application\FavoriteSystems;
use App\Industry\Application\PlannedProduction;
use App\Industry\Application\ProductionPlanRequest;
use App\Industry\Application\StoredPlans;
use App\Industry\Domain\Plan;
use App\Industry\Infrastructure\Cache\PooledStoredPlans;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Yaml\Yaml;

#[CoversNothing]
#[Group('issue-2187')]
final class StoredPlansWiringTest extends IntegrationTestCase
{
    private const int BUILD = 3_100_000;
    private const int SEVEN_DAYS = 604_800;

    public function testTheContainerServesAStoredPlanThroughTheDedicatedPool(): void
    {
        $container = self::getContainer();
        self::assertTrue($container->has(StoredPlans::class));
        self::assertTrue($container->has('stored_plan.cache'));
        $storedPlans = $container->get(StoredPlans::class);
        self::assertInstanceOf(PooledStoredPlans::class, $storedPlans);

        $state = $this->em->find(SdeBuildState::class, SdeBuildState::SINGLE_ROW_ID) ?? new SdeBuildState();
        $this->em->persist($state->setImportedBuildNumber(self::BUILD));
        $this->em->flush();
        $projectId = Uuid::v7()->toRfc4122();
        $ownerId = Uuid::v7()->toRfc4122();
        $computations = 0;
        $compute = static function () use (&$computations): PlannedProduction {
            ++$computations;

            return new PlannedProduction(new Plan([], [], []), []);
        };
        $request = new ProductionPlanRequest([], [], FavoriteSystems::none());

        $storedPlans->remember($projectId, $ownerId, $request, $compute);
        $storedPlans->remember($projectId, $ownerId, $request, $compute);

        self::assertSame(1, $computations);
    }

    public function testTheStoredPlanLivesInTheDedicatedPoolAndNotInTheApplicationCache(): void
    {
        $container = self::getContainer();
        $storedPlans = $container->get(StoredPlans::class);
        $state = $this->em->find(SdeBuildState::class, SdeBuildState::SINGLE_ROW_ID) ?? new SdeBuildState();
        $this->em->persist($state->setImportedBuildNumber(self::BUILD));
        $this->em->flush();
        $projectId = Uuid::v7()->toRfc4122();
        $ownerId = Uuid::v7()->toRfc4122();
        $computations = 0;
        $compute = static function () use (&$computations): PlannedProduction {
            ++$computations;

            return new PlannedProduction(new Plan([], [], []), []);
        };
        $request = new ProductionPlanRequest([], [], FavoriteSystems::none());
        $storedPlans->remember($projectId, $ownerId, $request, $compute);

        $container->get('cache.app')->clear();
        $storedPlans->remember($projectId, $ownerId, $request, $compute);
        self::assertSame(1, $computations);

        $container->get('stored_plan.cache')->clear();
        $storedPlans->remember($projectId, $ownerId, $request, $compute);
        self::assertSame(2, $computations);
    }

    public function testSeedingTheRigCategoriesEmptiesTheStoredPlans(): void
    {
        $pool = self::getContainer()->get('stored_plan.cache');
        $pool->save($pool->getItem('plan_computed_with_the_previous_categories')->set('plan'));
        self::assertTrue($pool->hasItem('plan_computed_with_the_previous_categories'));
        $command = new CommandTester((new Application(self::$kernel))->find('app:seed-rig-categories'));

        $command->execute(['--force' => true]);

        $command->assertCommandIsSuccessful();
        self::assertFalse($pool->hasItem('plan_computed_with_the_previous_categories'));
    }

    public function testThePoolIsARedisPoolKeptSevenDays(): void
    {
        $configuration = Yaml::parseFile(\dirname(__DIR__, 5).'/config/packages/cache.yaml');

        self::assertArrayHasKey('stored_plan.cache', $configuration['framework']['cache']['pools']);
        self::assertSame(
            ['adapter' => 'cache.adapter.redis', 'default_lifetime' => self::SEVEN_DAYS],
            $configuration['framework']['cache']['pools']['stored_plan.cache'],
        );
    }
}
