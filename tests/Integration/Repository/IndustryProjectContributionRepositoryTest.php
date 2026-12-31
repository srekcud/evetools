<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectContribution;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectParticipant;
use App\Entity\ProjectLifecycle;
use App\Entity\User;
use App\Enum\ContributionStatus;
use App\Enum\ContributionType;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Enum\ProjectStatus;
use App\Repository\IndustryProjectContributionRepository;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\Group;

#[Group('issue-156')]
final class IndustryProjectContributionRepositoryTest extends IntegrationTestCase
{
    private IndustryProjectContributionRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = self::getContainer()->get(IndustryProjectContributionRepository::class);
    }

    public function testApprovedValueOfEachProjectAddsOnlyItsApprovedContributionsOfEveryMemberAndType(): void
    {
        $sabre = $this->createProject('Sabre batch');
        $sabreOwner = $this->addMember($sabre, ParticipantRole::Owner);
        $sabreAdmin = $this->addMember($sabre, ParticipantRole::Admin);
        $this->addContribution($sabreOwner, ContributionType::Material, 1_000_000.0, ContributionStatus::Approved);
        $this->addContribution($sabreAdmin, ContributionType::LineRental, 250_000.0, ContributionStatus::Approved);
        $this->addContribution($sabreAdmin, ContributionType::Material, 500_000.0, ContributionStatus::Pending);
        $this->addContribution($sabreOwner, ContributionType::JobInstall, 100_000.0, ContributionStatus::Rejected);

        $jackdaw = $this->createProject('Jackdaw batch');
        $jackdawOwner = $this->addMember($jackdaw, ParticipantRole::Owner);
        $this->addContribution($jackdawOwner, ContributionType::Bpc, 820_000.0, ContributionStatus::Approved);
        $this->addContribution($jackdawOwner, ContributionType::JobInstall, 37_500.0, ContributionStatus::Approved);

        $this->em->flush();

        $expected = [(string) $sabre->getId() => 1_250_000.0, (string) $jackdaw->getId() => 857_500.0];
        ksort($expected);
        $approvedValues = $this->repository->sumApprovedValueByProject([$sabre, $jackdaw]);
        ksort($approvedValues);

        self::assertSame($expected, $approvedValues);
    }

    public function testProjectWithoutApprovedContributionHasAnApprovedValueOfZero(): void
    {
        $ishtar = $this->createProject('Ishtar fleet');
        $ishtarOwner = $this->addMember($ishtar, ParticipantRole::Owner);
        $this->addContribution($ishtarOwner, ContributionType::Material, 500_000.0, ContributionStatus::Pending);
        $this->addContribution($ishtarOwner, ContributionType::Material, 100_000.0, ContributionStatus::Rejected);
        $hurricane = $this->createProject('Hurricane line');
        $this->addMember($hurricane, ParticipantRole::Owner);
        $this->em->flush();

        $expected = [(string) $ishtar->getId() => 0.0, (string) $hurricane->getId() => 0.0];
        ksort($expected);
        $approvedValues = $this->repository->sumApprovedValueByProject([$ishtar, $hurricane]);
        ksort($approvedValues);

        self::assertSame($expected, $approvedValues);
    }

    public function testApprovedValueIsReadOnlyForTheGivenProjects(): void
    {
        $sabre = $this->createProject('Sabre batch');
        $this->addContribution($this->addMember($sabre, ParticipantRole::Owner), ContributionType::Material, 2_400_000.0, ContributionStatus::Approved);
        $otherProject = $this->createProject('Other project');
        $this->addContribution($this->addMember($otherProject, ParticipantRole::Owner), ContributionType::Material, 9_900_000.0, ContributionStatus::Approved);
        $this->em->flush();

        self::assertSame(
            [(string) $sabre->getId() => 2_400_000.0],
            $this->repository->sumApprovedValueByProject([$sabre]),
        );
    }

    #[Group('issue-363')]
    public function testApprovedValueIsUnknownForAProjectWhoseApprovedContributionHasAnUnknownValueNeverPartial(): void
    {
        $sabre = $this->createProject('Sabre batch');
        $sabreOwner = $this->addMember($sabre, ParticipantRole::Owner);
        $this->addContribution($sabreOwner, ContributionType::Material, 1_000_000.0, ContributionStatus::Approved);
        $this->addContribution($sabreOwner, ContributionType::JobInstall, null, ContributionStatus::Approved);
        $jackdaw = $this->createProject('Jackdaw batch');
        $jackdawOwner = $this->addMember($jackdaw, ParticipantRole::Owner);
        $this->addContribution($jackdawOwner, ContributionType::Bpc, 857_500.0, ContributionStatus::Approved);
        $this->addContribution($jackdawOwner, ContributionType::JobInstall, null, ContributionStatus::Pending);
        $this->em->flush();

        $expected = [(string) $sabre->getId() => null, (string) $jackdaw->getId() => 857_500.0];
        ksort($expected);
        $approvedValues = $this->repository->sumApprovedValueByProject([$sabre, $jackdaw]);
        ksort($approvedValues);

        self::assertSame($expected, $approvedValues);
    }

    #[Group('issue-1008')]
    public function testContributionsAreCountedPerProjectWhateverTheirStatusAndMember(): void
    {
        $sabre = $this->createProject('Sabre batch');
        $sabreOwner = $this->addMember($sabre, ParticipantRole::Owner);
        $sabreAdmin = $this->addMember($sabre, ParticipantRole::Admin);
        $this->addContribution($sabreOwner, ContributionType::Material, 1_000_000.0, ContributionStatus::Approved);
        $this->addContribution($sabreAdmin, ContributionType::LineRental, 250_000.0, ContributionStatus::Pending);
        $this->addContribution($sabreAdmin, ContributionType::JobInstall, null, ContributionStatus::Rejected);
        $jackdaw = $this->createProject('Jackdaw batch');
        $this->addContribution($this->addMember($jackdaw, ParticipantRole::Owner), ContributionType::Bpc, 820_000.0, ContributionStatus::Approved);
        $hurricane = $this->createProject('Hurricane line');
        $this->addMember($hurricane, ParticipantRole::Owner);
        $otherProject = $this->createProject('Other project');
        $this->addContribution($this->addMember($otherProject, ParticipantRole::Owner), ContributionType::Material, 9_900_000.0, ContributionStatus::Approved);
        $this->em->flush();

        $expected = [(string) $sabre->getId() => 3, (string) $jackdaw->getId() => 1, (string) $hurricane->getId() => 0];
        ksort($expected);
        $counts = $this->repository->countByProject([$sabre, $jackdaw, $hurricane]);
        ksort($counts);

        self::assertSame($expected, $counts);
    }

    #[Group('issue-510')]
    public function testDuplicateLookupOfAMemberOnALineSeesTheDerivedContribution(): void
    {
        $ishtar = $this->createProject('Ishtar fleet');
        $owner = $this->addMember($ishtar, ParticipantRole::Owner);
        $tritanium = $this->addBomLine($ishtar, 34, 'Tritanium', 1_000);
        $derived = $this->addContributionOn($owner, $tritanium, ContributionStatus::Approved);
        $derived->setIsAutoDetected(true)->setIsVerified(true);
        $this->em->flush();
        $statuses = [ContributionStatus::Pending, ContributionStatus::Approved];

        self::assertSame($derived, $this->repository->findByMemberBomItemAndType($owner, $tritanium, ContributionType::Material, $statuses));
    }

    #[Group('issue-510')]
    public function testDuplicateLookupOfAMemberOnALineStillSeesTheDeclaredContribution(): void
    {
        $ishtar = $this->createProject('Ishtar fleet');
        $owner = $this->addMember($ishtar, ParticipantRole::Owner);
        $tritanium = $this->addBomLine($ishtar, 34, 'Tritanium', 1_000);
        $declared = $this->addContributionOn($owner, $tritanium, ContributionStatus::Pending);
        $this->em->flush();
        $statuses = [ContributionStatus::Pending, ContributionStatus::Approved];

        self::assertSame($declared, $this->repository->findByMemberBomItemAndType($owner, $tritanium, ContributionType::Material, $statuses));
    }

    #[Group('issue-510')]
    public function testDuplicateLookupIgnoresTheDerivedContributionOfAnotherMemberOnTheSameLine(): void
    {
        $ishtar = $this->createProject('Ishtar fleet');
        $owner = $this->addMember($ishtar, ParticipantRole::Owner);
        $admin = $this->addMember($ishtar, ParticipantRole::Admin);
        $tritanium = $this->addBomLine($ishtar, 34, 'Tritanium', 1_000);
        $this->addContributionOn($owner, $tritanium, ContributionStatus::Approved)->setIsAutoDetected(true)->setIsVerified(true);
        $this->em->flush();
        $statuses = [ContributionStatus::Pending, ContributionStatus::Approved];

        self::assertNull($this->repository->findByMemberBomItemAndType($admin, $tritanium, ContributionType::Material, $statuses));
    }

    #[Group('issue-363')]
    public function testASecondDerivedContributionOfTheSameMemberLineAndTypeIsRejectedByTheDatabase(): void
    {
        $ishtar = $this->createProject('Ishtar fleet');
        $owner = $this->addMember($ishtar, ParticipantRole::Owner);
        $tritanium = $this->addBomLine($ishtar, 34, 'Tritanium', 1_000);
        $this->addContributionOn($owner, $tritanium, ContributionStatus::Approved)->setIsAutoDetected(true);
        $this->em->flush();

        $this->addContributionOn($owner, $tritanium, ContributionStatus::Approved)->setIsAutoDetected(true);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->em->flush();
    }

    public function testNoProjectGivesNoApprovedValue(): void
    {
        self::assertSame([], $this->repository->sumApprovedValueByProject([]));
    }

    #[Group('issue-257')]
    public function testContributedBomItemIdsAreTheLinesOfTheProjectCarryingAContributionOfAnyStatusEachOnce(): void
    {
        $sabre = $this->createProject('Sabre batch');
        $sabreOwner = $this->addMember($sabre, ParticipantRole::Owner);
        $sabreAdmin = $this->addMember($sabre, ParticipantRole::Admin);
        $tritanium = $this->addBomLine($sabre, 34, 'Tritanium', 120_000);
        $pyerite = $this->addBomLine($sabre, 35, 'Pyerite', 45_000);
        $mexallon = $this->addBomLine($sabre, 36, 'Mexallon', 9_600);
        $this->addBomLine($sabre, 37, 'Isogen', 2_700);
        $this->addContributionOn($sabreOwner, $tritanium, ContributionStatus::Approved);
        $this->addContributionOn($sabreOwner, $pyerite, ContributionStatus::Pending);
        $this->addContributionOn($sabreAdmin, $pyerite, ContributionStatus::Rejected);
        $this->addContributionOn($sabreAdmin, $mexallon, ContributionStatus::Rejected);
        $this->addContribution($sabreAdmin, ContributionType::LineRental, 250_000.0, ContributionStatus::Approved);
        $this->em->flush();

        $expected = [$tritanium->getId()->toRfc4122(), $pyerite->getId()->toRfc4122(), $mexallon->getId()->toRfc4122()];
        sort($expected);
        $contributedBomItemIds = $this->repository->findContributedBomItemIds($sabre);
        sort($contributedBomItemIds);

        self::assertSame($expected, $contributedBomItemIds);
    }

    #[Group('issue-257')]
    public function testContributedBomItemIdsAreReadOnlyForTheGivenProject(): void
    {
        $sabre = $this->createProject('Sabre batch');
        $morphite = $this->addBomLine($sabre, 11399, 'Morphite', 150);
        $this->addContributionOn($this->addMember($sabre, ParticipantRole::Owner), $morphite, ContributionStatus::Pending);
        $jackdaw = $this->createProject('Jackdaw batch');
        $zydrine = $this->addBomLine($jackdaw, 39, 'Zydrine', 820);
        $this->addContributionOn($this->addMember($jackdaw, ParticipantRole::Owner), $zydrine, ContributionStatus::Approved);
        $this->em->flush();

        self::assertSame([$morphite->getId()->toRfc4122()], $this->repository->findContributedBomItemIds($sabre));
    }

    #[Group('issue-257')]
    public function testProjectWhoseOnlyContributionHasNoBomLineGivesNoContributedBomItemId(): void
    {
        $ishtar = $this->createProject('Ishtar fleet');
        $this->addBomLine($ishtar, 38, 'Nocxium', 1_350);
        $this->addContribution($this->addMember($ishtar, ParticipantRole::Owner), ContributionType::LineRental, 400_000.0, ContributionStatus::Approved);
        $this->em->flush();

        self::assertSame([], $this->repository->findContributedBomItemIds($ishtar));
    }

    #[Group('issue-706')]
    public function testIntermediateStockByTypeIdAddsOnlyTheApprovedMaterialContributionsOfJobLinesOfTheProject(): void
    {
        $project = $this->createProject('Ishtar');
        $member = $this->addMember($project, ParticipantRole::Owner);
        $firstJobLine = $this->addJobLine($project, 4_246, 'Hydrogen Fuel Block');
        $secondJobLine = $this->addJobLine($project, 4_246, 'Hydrogen Fuel Block');
        $otherJobLine = $this->addJobLine($project, 16_673, 'Fernite Carbide');
        $materialLine = $this->addBomLine($project, 34, 'Tritanium', 500);
        $this->addContributionOn($member, $firstJobLine, ContributionStatus::Approved)->setQuantity(30);
        $this->addContributionOn($member, $secondJobLine, ContributionStatus::Approved)->setQuantity(12);
        $this->addContributionOn($member, $otherJobLine, ContributionStatus::Pending)->setQuantity(7);
        $this->addContributionOn($member, $materialLine, ContributionStatus::Approved);
        $this->addJobInstallContributionOn($member, $firstJobLine);

        $otherProject = $this->createProject('Revenant');
        $otherMember = $this->addMember($otherProject, ParticipantRole::Owner);
        $this->addContributionOn($otherMember, $this->addJobLine($otherProject, 4_246, 'Hydrogen Fuel Block'), ContributionStatus::Approved)->setQuantity(99);
        $this->em->flush();

        self::assertSame([4_246 => 42], $this->repository->findIntermediateStockByTypeId($project));
    }

    #[Group('issue-1318')]
    public function testIntermediateStockByTypeIdCanBeRestrictedToTheApprovedContributionsOfOneContributor(): void
    {
        $project = $this->createProject('Ishtar');
        $owner = $this->addMember($project, ParticipantRole::Owner);
        $member = $this->addMember($project, ParticipantRole::Member);
        $jobLine = $this->addJobLine($project, 4_246, 'Hydrogen Fuel Block');
        $this->addContributionOn($owner, $jobLine, ContributionStatus::Approved)->setQuantity(30);
        $this->addContributionOn($member, $jobLine, ContributionStatus::Approved)->setQuantity(12);
        $this->em->flush();

        self::assertSame(
            [[4_246 => 42], [4_246 => 12], [4_246 => 30]],
            [
                $this->repository->findIntermediateStockByTypeId($project),
                $this->repository->findIntermediateStockByTypeId($project, $member->getUser()),
                $this->repository->findIntermediateStockByTypeId($project, $owner->getUser()),
            ],
        );
    }

    #[Group('issue-803')]
    public function testMaterialContributionsOnInventionAndCopyLinesNeverCountAsIntermediateStock(): void
    {
        $project = $this->createProject('Ishtar');
        $member = $this->addMember($project, ParticipantRole::Owner);
        $inventionLine = $this->addJobLine($project, 12_005, 'Ishtar', 'invention');
        $copyLine = $this->addJobLine($project, 11_999, 'Ishtar Blueprint', 'copy');
        $this->addContributionOn($member, $inventionLine, ContributionStatus::Approved)->setQuantity(15);
        $this->addContributionOn($member, $copyLine, ContributionStatus::Approved)->setQuantity(8);
        $this->em->flush();

        self::assertSame([], $this->repository->findIntermediateStockByTypeId($project));
    }

    #[Group('issue-803')]
    public function testInventionLineSharingTheTypeOfAManufacturingLineDoesNotAddToItsIntermediateStock(): void
    {
        $project = $this->createProject('Ishtar');
        $member = $this->addMember($project, ParticipantRole::Owner);
        $manufacturingLine = $this->addJobLine($project, 12_005, 'Ishtar');
        $reactionLine = $this->addJobLine($project, 16_673, 'Fernite Carbide', 'reaction');
        $inventionLine = $this->addJobLine($project, 12_005, 'Ishtar', 'invention');
        $this->addContributionOn($member, $manufacturingLine, ContributionStatus::Approved)->setQuantity(4);
        $this->addContributionOn($member, $reactionLine, ContributionStatus::Approved)->setQuantity(9);
        $this->addContributionOn($member, $inventionLine, ContributionStatus::Approved)->setQuantity(15);
        $this->em->flush();

        $stockByTypeId = $this->repository->findIntermediateStockByTypeId($project);
        ksort($stockByTypeId);

        self::assertSame([12_005 => 4, 16_673 => 9], $stockByTypeId);
    }

    #[Group('issue-706')]
    public function testProjectWithoutIntermediateContributionHasNoIntermediateStock(): void
    {
        $project = $this->createProject('Ishtar');
        $this->addMember($project, ParticipantRole::Owner);
        $this->em->flush();

        self::assertSame([], $this->repository->findIntermediateStockByTypeId($project));
    }

    #[Group('issue-1005')]
    public function testPendingQuantityAddsOnlyThePendingContributionsOfEachMemberOnEachLine(): void
    {
        $project = $this->createProject('Ishtar');
        $owner = $this->addMember($project, ParticipantRole::Owner);
        $admin = $this->addMember($project, ParticipantRole::Admin);
        $nocxium = $this->addBomLine($project, 38, 'Nocxium', 150);
        $isogen = $this->addBomLine($project, 37, 'Isogen', 200);
        $this->addContributionOn($owner, $nocxium, ContributionStatus::Pending)->setQuantity(20);
        $this->addContributionOn($owner, $nocxium, ContributionStatus::Pending)->setQuantity(5);
        $this->addContributionOn($owner, $nocxium, ContributionStatus::Approved)->setQuantity(60);
        $this->addContributionOn($owner, $nocxium, ContributionStatus::Rejected)->setQuantity(70);
        $this->addContributionOn($admin, $nocxium, ContributionStatus::Pending)->setQuantity(9);
        $this->addContributionOn($owner, $isogen, ContributionStatus::Pending)->setQuantity(40);
        $this->addContribution($owner, ContributionType::LineRental, 100.0, ContributionStatus::Pending);

        $otherProject = $this->createProject('Revenant');
        $this->addContributionOn($this->addMember($otherProject, ParticipantRole::Owner), $this->addBomLine($otherProject, 38, 'Nocxium', 150), ContributionStatus::Pending)->setQuantity(99);
        $this->em->flush();

        self::assertEquals(
            [
                $nocxium->getId()->toRfc4122() => [$owner->getId()->toRfc4122() => 25, $admin->getId()->toRfc4122() => 9],
                $isogen->getId()->toRfc4122() => [$owner->getId()->toRfc4122() => 40],
            ],
            $this->repository->sumPendingQuantityByLineAndParticipant($project),
        );
    }

    #[Group('issue-1005')]
    public function testProjectWithoutPendingContributionHasNoPendingQuantity(): void
    {
        $project = $this->createProject('Ishtar');
        $owner = $this->addMember($project, ParticipantRole::Owner);
        $this->addContributionOn($owner, $this->addBomLine($project, 38, 'Nocxium', 150), ContributionStatus::Approved);
        $this->em->flush();

        self::assertSame([], $this->repository->sumPendingQuantityByLineAndParticipant($project));
    }

    private function addJobLine(IndustryProject $project, int $typeId, string $typeName, string $activityType = 'manufacturing'): IndustryProjectBomLine
    {
        $line = (new IndustryProjectBomLine())
            ->setTypeId($typeId)
            ->setTypeName($typeName)
            ->setRequiredQuantity(100)
            ->setIsJob(true)
            ->setJobGroup('component')
            ->setActivityType($activityType)
            ->setRuns(1);
        $project->addBomLine($line);

        return $line;
    }

    private function addJobInstallContributionOn(IndustryProjectParticipant $member, IndustryProjectBomLine $line): void
    {
        $member->getProject()->receiveContribution(
            (new IndustryProjectContribution())
                ->setMember($member)
                ->setBomItem($line)
                ->setType(ContributionType::JobInstall)
                ->setQuantity(5)
                ->setEstimatedValue(1_000.0)
                ->setStatus(ContributionStatus::Approved),
        );
    }

    #[Group('issue-2162')]
    public function testApprovedValueChargesOnlyTheRequiredShareOfStockDeclaredBeyondTheRequirement(): void
    {
        $project = $this->createProject('Phenolic batch');
        $owner = $this->addMember($project, ParticipantRole::Owner);
        $admin = $this->addMember($project, ParticipantRole::Admin);
        $overDeclaredLine = $this->addBomLine($project, 16670, 'Phenolic Composites', 72);
        $exactLine = $this->addBomLine($project, 16671, 'Crystallite Alloy', 300);
        $this->addMaterial($owner, $overDeclaredLine, 200, 2_000_000.0);
        $this->addMaterial($admin, $overDeclaredLine, 100, 1_000_000.0);
        $this->addMaterial($owner, $exactLine, 300, 600_000.0);
        $this->addContribution($owner, ContributionType::JobInstall, 50_000.0, ContributionStatus::Approved);
        $this->em->flush();

        $approvedValue = $this->repository->sumApprovedValueByProject([$project])[(string) $project->getId()];

        self::assertEqualsWithDelta(720_000.0 + 600_000.0 + 50_000.0, $approvedValue, 0.001);
    }

    #[Group('issue-2162')]
    public function testApprovedValueKeepsTheFullValueOfStockDeclaredBeyondTheRequirementOnceTheSurplusIsStored(): void
    {
        $project = $this->createProject('Stored batch')->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Selling));
        $owner = $this->addMember($project, ParticipantRole::Owner);
        $line = $this->addBomLine($project, 16674, 'Phenolic Composites', 72);
        $this->addMaterial($owner, $line, 300, 3_000_000.0);
        $project->markSurplusStored($project->getOwner(), new \DateTimeImmutable('2026-12-31T10:00:00+00:00'));
        $this->em->flush();

        self::assertSame(
            [(string) $project->getId() => 3_000_000.0],
            $this->repository->sumApprovedValueByProject([$project]),
        );
    }

    #[Group('issue-2162')]
    public function testApprovedValueIgnoresPendingStockWhenCappingTheRequirement(): void
    {
        $project = $this->createProject('Photonic batch');
        $owner = $this->addMember($project, ParticipantRole::Owner);
        $line = $this->addBomLine($project, 16672, 'Photonic Metamaterials', 72);
        $this->addMaterial($owner, $line, 72, 720_000.0);
        $this->addMaterial($owner, $line, 228, 2_280_000.0, ContributionStatus::Pending);
        $this->em->flush();

        self::assertSame(
            [(string) $project->getId() => 720_000.0],
            $this->repository->sumApprovedValueByProject([$project]),
        );
    }

    #[Group('issue-2162')]
    public function testApprovedValueStaysUnknownWhenAStockContributionOnALineHasNoValue(): void
    {
        $project = $this->createProject('Unpriced batch');
        $owner = $this->addMember($project, ParticipantRole::Owner);
        $line = $this->addBomLine($project, 16673, 'Fernite Carbide', 10);
        $this->addMaterial($owner, $line, 40, null);
        $this->em->flush();

        self::assertSame(
            [(string) $project->getId() => null],
            $this->repository->sumApprovedValueByProject([$project]),
        );
    }

    private function addMaterial(IndustryProjectParticipant $member, IndustryProjectBomLine $line, int $quantity, ?float $value, ContributionStatus $status = ContributionStatus::Approved): void
    {
        $member->getProject()->receiveContribution(
            (new IndustryProjectContribution())
                ->setMember($member)
                ->setBomItem($line)
                ->setType(ContributionType::Material)
                ->setQuantity($quantity)
                ->setEstimatedValue($value)
                ->setStatus($status),
        );
    }

    private function createProject(string $name): IndustryProject
    {
        $project = (new IndustryProject($this->createUser()))->rename($name);
        $this->em->persist($project);

        return $project;
    }

    private function addMember(IndustryProject $project, ParticipantRole $role): IndustryProjectParticipant
    {
        $member = (new IndustryProjectParticipant())
            ->setUser($role === ParticipantRole::Owner ? $project->getOwner() : $this->createUser())
            ->setRole($role)
            ->setStatus(ParticipantStatus::Accepted);
        $project->enrol($member);

        return $member;
    }

    private function addBomLine(IndustryProject $project, int $typeId, string $typeName, int $requiredQuantity): IndustryProjectBomLine
    {
        $line = (new IndustryProjectBomLine())
            ->setTypeId($typeId)
            ->setTypeName($typeName)
            ->setRequiredQuantity($requiredQuantity)
            ->setIsJob(false);
        $project->addBomLine($line);

        return $line;
    }

    private function addContributionOn(IndustryProjectParticipant $member, IndustryProjectBomLine $line, ContributionStatus $status): IndustryProjectContribution
    {
        $contribution = (new IndustryProjectContribution())
            ->setMember($member)
            ->setBomItem($line)
            ->setType(ContributionType::Material)
            ->setQuantity($line->getRequiredQuantity())
            ->setEstimatedValue(0.0)
            ->setStatus($status);
        $member->getProject()->receiveContribution($contribution);

        return $contribution;
    }

    private function addContribution(IndustryProjectParticipant $member, ContributionType $type, ?float $estimatedValue, ContributionStatus $status): void
    {
        $member->getProject()->receiveContribution(
            (new IndustryProjectContribution())
                ->setMember($member)
                ->setType($type)
                ->setQuantity(1)
                ->setEstimatedValue($estimatedValue)
                ->setStatus($status),
        );
    }
}
