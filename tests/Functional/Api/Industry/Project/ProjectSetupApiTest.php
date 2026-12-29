<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\ProjectLifecycle;
use App\Entity\User;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Enum\PlanStatus;
use App\Enum\ProjectStatus;
use App\Service\Mercure\MercurePublisherService;
use App\Tests\Functional\Api\Industry\SeedsJitaOrderBooksAndCostIndices;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Uid\Uuid;

#[Group('issue-1540')]
final class ProjectSetupApiTest extends WebTestCase
{
    use BuildsIshtarGroupProject;
    use HandlesPlanComputations;
    use SeedsIshtarBlueprintsAndTheProjectProduct;
    use SeedsJitaOrderBooksAndCostIndices;

    private const int OVER_INT4 = 2_147_483_648;
    private const int MAXIMUM_BLACKLIST_ENTRIES = 200;
    private const int MAXIMUM_MARKETS = 500;

    private array $publishedUpdates = [];

    protected function setUp(): void
    {
        $this->setUpIshtarGroupProject();
        $this->seedIshtarBlueprintsAndTheProjectProduct();
        $this->recordEsiRequestsInsteadOfSendingThem();
        $this->seedNoJitaSellOrderFor(self::RAM_STARSHIP_TECH_TYPE_ID, self::TRITANIUM_TYPE_ID);
        $this->em->remove($this->memberMorphiteContribution);
        $this->em->flush();
        $hub = $this->createStub(HubInterface::class);
        $hub->method('publish')->willReturnCallback(function (Update $update): string {
            $this->publishedUpdates[] = $update;

            return 'urn:uuid:published';
        });
        self::getContainer()->set(MercurePublisherService::class, new MercurePublisherService($hub, new NullLogger()));
    }

    public function testOwnerSavesTwoMarketsWithoutRebuildingAndLinesOfAnotherProjectKeepTheirChoice(): void
    {
        $this->setupAs($this->owner, $this->ishtarBatch, ['markets' => [self::MORPHITE_TYPE_ID => 'structure', self::TRITANIUM_TYPE_ID => 'jita']]);

        self::assertResponseStatusCodeSame(200);
        $setup = $this->responseJson();
        self::assertSame([$this->ishtarBatch->getId()->toRfc4122(), false, 2, 'ready'], [$setup['id'], $setup['bomRebuilt'], $setup['marketsApplied'], $setup['planStatus']]);
        self::assertSame([], $this->sentPlanMessages());
        self::assertSame(
            ['structure', 'jita', null, null],
            [$this->storedMarketOf($this->morphiteLine), $this->storedMarketOf($this->tritaniumLine), $this->storedMarketOf($this->nocxiumLine), $this->storedMarketOf($this->hecateTritaniumLine)],
        );
    }

    public function testBodyWithoutAnyFieldIsAcceptedAndChangesNothing(): void
    {
        $this->setupAs($this->owner, $this->ishtarBatch, []);

        self::assertResponseStatusCodeSame(200);
        $setup = $this->responseJson();
        self::assertSame([false, 0], [$setup['bomRebuilt'], $setup['marketsApplied']]);
        self::assertSame([[], null], [$this->ishtarBatch->getBlacklistTypeIds(), $this->storedMarketOf($this->morphiteLine)]);
    }

    #[Group('issue-1572')]
    public function testSwitchOfAComponentToBuyAndTheMarketOfItsNewMaterialLineAreSavedByThePlanComputation(): void
    {
        $this->em->remove($this->memberRamJobInstall);
        $this->em->flush();

        $this->setupAs($this->owner, $this->ishtarBatch, ['blacklistTypeIds' => [self::RAM_STARSHIP_TECH_TYPE_ID], 'markets' => [self::RAM_STARSHIP_TECH_TYPE_ID => 'structure']]);

        self::assertResponseStatusCodeSame(200);
        $setup = $this->responseJson();
        self::assertArrayHasKey('marketsApplied', $setup);
        self::assertNull($setup['marketsApplied']);
        self::assertSame([false, 'computing'], [$setup['bomRebuilt'], $setup['planStatus']]);
        $messages = $this->sentPlanMessages();
        self::assertCount(1, $messages);
        self::assertSame([], $this->em->find($this->ishtarBatch::class, $this->ishtarBatch->getId())->getBlacklistTypeIds());
        $this->handlePlanComputation($messages[0]);
        self::assertSame([self::RAM_STARSHIP_TECH_TYPE_ID], $this->em->find($this->ishtarBatch::class, $this->ishtarBatch->getId())->getBlacklistTypeIds());
        self::assertSame('structure', $this->storedMarketOfType($this->ishtarBatch->getId()->toRfc4122(), self::RAM_STARSHIP_TECH_TYPE_ID));
    }

    public function testMarketForATypeThatNoMaterialLineBuysIsUnprocessableAndTheValidMarketOfTheSameCallIsNotStored(): void
    {
        $this->setupAs($this->owner, $this->ishtarBatch, ['markets' => [self::MORPHITE_TYPE_ID => 'structure', self::ISHTAR_TYPE_ID => 'jita']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([422, 'No material line of the project buys the type '.self::ISHTAR_TYPE_ID], $this->errorDetail());
        self::assertNull($this->storedMarketOf($this->morphiteLine));
        self::assertSame([], $this->publishedUpdates);
    }

    public function testMarketOtherThanJitaOrStructureIsUnprocessableAndNothingIsStored(): void
    {
        $this->setupAs($this->owner, $this->ishtarBatch, ['markets' => [self::MORPHITE_TYPE_ID => 'moon']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['markets'], $this->violatedFields());
        self::assertNull($this->storedMarketOf($this->morphiteLine));
    }

    public function testBoundsOfTheBodyAreUnprocessableAndNeverAServerError(): void
    {
        $bodies = [
            'blacklist over its limit' => ['blacklistTypeIds' => range(1, self::MAXIMUM_BLACKLIST_ENTRIES + 1)],
            'blacklisted type over int4' => ['blacklistTypeIds' => [self::OVER_INT4]],
            'blacklisted type not positive' => ['blacklistTypeIds' => [0]],
            'markets over their limit' => ['markets' => array_fill_keys(range(1, self::MAXIMUM_MARKETS + 1), 'jita')],
            'market type over int4' => ['markets' => [self::OVER_INT4 => 'jita']],
            'market type not positive' => ['markets' => [0 => 'jita']],
        ];

        foreach ($bodies as $label => $body) {
            $this->setupAs($this->owner, $this->ishtarBatch, $body);
            self::assertResponseStatusCodeSame(422, $label);
        }

        self::assertSame([], $this->ishtarBatch->getBlacklistTypeIds());
    }

    #[Group('issue-1572')]
    public function testStructureThatIsNotOfTheOwnerFailsTheComputationAndTheBlacklistOfTheSameCallIsNotStored(): void
    {
        $this->setupAs($this->owner, $this->ishtarBatch, ['workStations' => ['components' => Uuid::v7()->toRfc4122()], 'blacklistTypeIds' => [self::RAM_STARSHIP_TECH_TYPE_ID]]);

        self::assertResponseStatusCodeSame(200);
        self::assertSame('computing', $this->responseJson()['planStatus']);
        $messages = $this->sentPlanMessages();
        self::assertCount(1, $messages);
        $this->handlePlanComputation($messages[0]);
        $project = $this->em->find($this->ishtarBatch::class, $this->ishtarBatch->getId());
        self::assertSame(PlanStatus::Failed, $project->getPlanStatus());
        self::assertSame([[], []], [$project->getWorkStations(), $project->getBlacklistTypeIds()]);
    }

    #[Group('issue-1572')]
    public function testUnknownWorkTypeKeyIsUnprocessableAtOnceAndNothingIsStoredNorSent(): void
    {
        $this->setupAs($this->owner, $this->ishtarBatch, ['workStations' => ['moon_mining' => Uuid::v7()->toRfc4122()], 'blacklistTypeIds' => [self::RAM_STARSHIP_TECH_TYPE_ID]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->sentPlanMessages());
        $this->em->clear();
        self::assertSame([], $this->em->find($this->ishtarBatch::class, $this->ishtarBatch->getId())->getBlacklistTypeIds());
    }

    public function testAcceptedAdminSavesWhileAMemberWhoIsNotAdminAPendingMemberAndAPilotOfAnotherCorporationAreRefused(): void
    {
        $admin = $this->persistPilot('Fenn Ador', self::OWNER_CORPORATION_ID);
        $this->addMembership($this->ishtarBatch, $admin, ParticipantRole::Admin, ParticipantStatus::Accepted);
        $this->em->flush();
        $body = ['markets' => [self::MORPHITE_TYPE_ID => 'structure']];

        foreach ([$this->member, $this->pendingMember, $this->outsider] as $user) {
            $this->setupAs($user, $this->ishtarBatch, $body);
            self::assertResponseStatusCodeSame(403);
        }
        self::assertNull($this->storedMarketOf($this->morphiteLine));

        $this->setupAs($admin, $this->ishtarBatch, $body);

        self::assertResponseStatusCodeSame(200);
        self::assertSame('structure', $this->storedMarketOf($this->morphiteLine));
    }

    public function testAnonymousVisitorIsUnauthorizedAndUnknownOrMalformedProjectsAreNotFound(): void
    {
        $this->request('POST', $this->setupUri($this->ishtarBatch), []);
        self::assertResponseStatusCodeSame(401);

        $this->actAs($this->owner);
        $this->request('POST', '/api/industry/projects/'.Uuid::v7()->toRfc4122().'/setup', []);
        self::assertResponseStatusCodeSame(404);

        $this->actAs($this->owner);
        $this->request('POST', '/api/industry/projects/'.self::NOT_A_UUID.'/setup', []);
        self::assertResponseStatusCodeSame(404);
    }

    public function testCompletedProjectIsRefusedWithABadRequestAndKeepsItsMarkets(): void
    {
        $this->ishtarBatch->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Completed));
        $this->em->flush();

        $this->setupAs($this->owner, $this->ishtarBatch, ['markets' => [self::MORPHITE_TYPE_ID => 'structure']]);

        self::assertResponseStatusCodeSame(400);
        self::assertSame([400, 'The setup of a completed project cannot be saved'], $this->errorDetail());
        self::assertNull($this->storedMarketOf($this->morphiteLine));
    }

    public function testEveryAcceptedParticipantIsToldOnceAndAPendingOneIsNot(): void
    {
        $this->setupAs($this->owner, $this->ishtarBatch, ['markets' => [self::MORPHITE_TYPE_ID => 'structure', self::TRITANIUM_TYPE_ID => 'jita', self::NOCXIUM_TYPE_ID => 'jita']]);

        self::assertResponseStatusCodeSame(200);
        $data = ['projectId' => $this->ishtarBatch->getId()->toRfc4122()];
        $expected = array_map(
            fn (User $user): array => ['/user/'.$user->getId()->toRfc4122().'/sync/industry-project', $data],
            [$this->owner, $this->member],
        );
        sort($expected);
        $published = array_map(
            static fn (Update $update): array => [$update->getTopics()[0], json_decode($update->getData(), true, flags: JSON_THROW_ON_ERROR)['data']],
            $this->publishedUpdates,
        );
        sort($published);
        self::assertSame($expected, $published);
    }

    private function setupAs(User $user, IndustryProject $project, array $body): void
    {
        $this->actAs($user);
        $this->request('POST', $this->setupUri($project), $body);
    }

    private function setupUri(IndustryProject $project): string
    {
        return $this->projectUri($project).'/setup';
    }

    private function storedMarketOf(IndustryProjectBomLine $line): ?string
    {
        $stored = $this->em->getConnection()->fetchOne('SELECT sourcing_market FROM industry_project_bom_lines WHERE id = ?', [$this->idOf($line)]);

        return false === $stored ? throw new \LogicException('The line is not stored.') : $stored;
    }

    private function storedMarketOfType(string $projectId, int $typeId): ?string
    {
        $stored = $this->em->getConnection()->fetchOne('SELECT sourcing_market FROM industry_project_bom_lines WHERE project_id = ? AND type_id = ? AND is_job = false', [$projectId, $typeId]);

        return false === $stored ? throw new \LogicException('The material line is not stored.') : $stored;
    }

    private function violatedFields(): array
    {
        $fields = array_map(static fn (string $path): string => preg_replace('/\[.*$/', '', $path), $this->violatedPaths());

        return array_values(array_unique($fields));
    }
}
