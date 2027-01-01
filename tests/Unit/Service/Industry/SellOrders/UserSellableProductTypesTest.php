<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\SellOrders;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectParticipant;
use App\Entity\ProjectLifecycle;
use App\Entity\ProjectUsage;
use App\Entity\User;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Enum\ProjectStatus;
use App\Entity\IndustryStockpileTarget;
use App\Repository\IndustryProjectParticipantRepository;
use App\Repository\IndustryStockpileTargetRepository;
use App\Service\Industry\SellOrders\ProjectProductTypes;
use App\Service\Industry\SellOrders\UserSellableProductTypes;
use App\Service\Planetary\PlanetaryProductTypes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

#[CoversClass(UserSellableProductTypes::class)]
#[CoversClass(ProjectProductTypes::class)]
#[Group('issue-350')]
final class UserSellableProductTypesTest extends TestCase
{
    private const int HAMMERHEAD_TYPE_ID = 2185;
    private const int SABRE_TYPE_ID = 22456;
    private const int TRITANIUM_TYPE_ID = 34;
    private const int GILA_TYPE_ID = 17715;
    private const int COOLANT_TYPE_ID = 9832;
    private const int ROBOTICS_TYPE_ID = 9848;

    public function testProductsOfSellableProjectsAreListedOnceWithoutMaterialsAndWithoutIntermediateJobs(): void
    {
        $selling = $this->project(ProjectStatus::Selling, false);
        $this->line($selling, self::HAMMERHEAD_TYPE_ID, 'Hammerhead II', 'final');
        $this->line($selling, self::SABRE_TYPE_ID, 'Sabre', 'final');
        $this->line($selling, self::TRITANIUM_TYPE_ID, 'Tritanium', null, false);
        $this->line($selling, 11_399, 'Morphite', 'intermediate');
        $inProgress = $this->project(ProjectStatus::InProgress, false);
        $this->line($inProgress, self::HAMMERHEAD_TYPE_ID, 'Hammerhead II', 'final');

        $types = $this->typesOf($selling, $inProgress);

        self::assertSame([self::HAMMERHEAD_TYPE_ID, self::SABRE_TYPE_ID], $types);
    }

    public function testCompletedAndPersonalUseProjectsAreIgnored(): void
    {
        $completed = $this->project(ProjectStatus::Completed, false);
        $this->line($completed, self::GILA_TYPE_ID, 'Gila', 'final');
        $personal = $this->project(ProjectStatus::Selling, true);
        $this->line($personal, self::SABRE_TYPE_ID, 'Sabre', 'final');

        self::assertSame([], $this->typesOf($completed, $personal));
    }

    public function testProjectNamesTheTypesOfItsFinalJobs(): void
    {
        $project = $this->project(ProjectStatus::Selling, false);
        $this->line($project, self::HAMMERHEAD_TYPE_ID, 'Hammerhead II', 'final');
        $this->line($project, self::TRITANIUM_TYPE_ID, 'Tritanium', null, false);

        self::assertSame([self::HAMMERHEAD_TYPE_ID => 'Hammerhead II'], (new ProjectProductTypes())->of($project));
    }

    #[Group('issue-1401')]
    public function testPlanetaryProductsAreAddedToTheProjectProductsEachTypeOnce(): void
    {
        $selling = $this->project(ProjectStatus::Selling, false);
        $this->line($selling, self::HAMMERHEAD_TYPE_ID, 'Hammerhead II', 'final');
        $this->line($selling, self::COOLANT_TYPE_ID, 'Coolant', 'final');

        $types = $this->typesWithPlanetaryProducts([self::COOLANT_TYPE_ID => 'Coolant', self::ROBOTICS_TYPE_ID => 'Robotics'], $selling);

        self::assertSame([self::HAMMERHEAD_TYPE_ID, self::COOLANT_TYPE_ID, self::ROBOTICS_TYPE_ID], $types);
    }

    #[Group('issue-1401')]
    public function testPlanetaryProductsAloneAreSellableWithoutAnyProject(): void
    {
        self::assertSame([self::ROBOTICS_TYPE_ID], $this->typesWithPlanetaryProducts([self::ROBOTICS_TYPE_ID => 'Robotics']));
    }

    #[Group('issue-2216')]
    public function testTheTypesOfTheStockpileTargetsAreSellableEachTypeOnce(): void
    {
        $selling = $this->project(ProjectStatus::Selling, false);
        $this->line($selling, self::HAMMERHEAD_TYPE_ID, 'Hammerhead II', 'final');

        $types = $this->typesWithStockpileTargets([self::TRITANIUM_TYPE_ID, self::HAMMERHEAD_TYPE_ID], $selling);

        self::assertSame([self::HAMMERHEAD_TYPE_ID, self::TRITANIUM_TYPE_ID], $types);
    }

    private function typesWithStockpileTargets(array $targetTypeIds, IndustryProject ...$projects): array
    {
        $user = new User();
        $repository = $this->createStub(IndustryProjectParticipantRepository::class);
        $repository->method('findAcceptedWithProjectsByUser')->willReturn(array_map(
            fn (IndustryProject $project): IndustryProjectParticipant => (new IndustryProjectParticipant())
                ->setProject($project)
                ->setUser($user)
                ->setRole(ParticipantRole::Owner)
                ->setStatus(ParticipantStatus::Accepted),
            $projects,
        ));
        $planetary = $this->createStub(PlanetaryProductTypes::class);
        $planetary->method('of')->willReturn([]);
        $targets = $this->createStub(IndustryStockpileTargetRepository::class);
        $targets->method('findByUser')->willReturn(array_map(
            static fn (int $typeId): IndustryStockpileTarget => (new IndustryStockpileTarget())->setTypeId($typeId),
            $targetTypeIds,
        ));

        return (new UserSellableProductTypes($repository, new ProjectProductTypes(), $planetary, $targets))->of($user);
    }

    private function typesWithPlanetaryProducts(array $planetaryProducts, IndustryProject ...$projects): array
    {
        $user = new User();
        $repository = $this->createStub(IndustryProjectParticipantRepository::class);
        $repository->method('findAcceptedWithProjectsByUser')->willReturn(array_map(
            fn (IndustryProject $project): IndustryProjectParticipant => (new IndustryProjectParticipant())
                ->setProject($project)
                ->setUser($user)
                ->setRole(ParticipantRole::Owner)
                ->setStatus(ParticipantStatus::Accepted),
            $projects,
        ));
        $planetary = $this->createStub(PlanetaryProductTypes::class);
        $planetary->method('of')->willReturn($planetaryProducts);

        $targets = $this->createStub(IndustryStockpileTargetRepository::class);
        $targets->method('findByUser')->willReturn([]);

        return (new UserSellableProductTypes($repository, new ProjectProductTypes(), $planetary, $targets))->of($user);
    }

    private function typesOf(IndustryProject ...$projects): array
    {
        $user = new User();
        $repository = $this->createStub(IndustryProjectParticipantRepository::class);
        $repository->method('findAcceptedWithProjectsByUser')->willReturn(array_map(
            fn (IndustryProject $project): IndustryProjectParticipant => (new IndustryProjectParticipant())
                ->setProject($project)
                ->setUser($user)
                ->setRole(ParticipantRole::Owner)
                ->setStatus(ParticipantStatus::Accepted),
            $projects,
        ));

        $planetary = $this->createStub(PlanetaryProductTypes::class);
        $planetary->method('of')->willReturn([]);

        $targets = $this->createStub(IndustryStockpileTargetRepository::class);
        $targets->method('findByUser')->willReturn([]);

        return (new UserSellableProductTypes($repository, new ProjectProductTypes(), $planetary, $targets))->of($user);
    }

    private function project(ProjectStatus $status, bool $personalUse): IndustryProject
    {
        $project = (new IndustryProject(new User()))->changeLifecycle(ProjectLifecycle::reaching($status))->changeUsage(ProjectUsage::reaching(true, $personalUse));
        (new \ReflectionProperty(IndustryProject::class, 'id'))->setValue($project, Uuid::v7());

        return $project;
    }

    private function line(IndustryProject $project, int $typeId, string $name, ?string $jobGroup, bool $isJob = true): void
    {
        $project->addBomLine(
            (new IndustryProjectBomLine())
                ->setTypeId($typeId)
                ->setTypeName($name)
                ->setIsJob($isJob)
                ->setJobGroup($jobGroup)
                ->setRequiredQuantity(5),
        );
    }
}
