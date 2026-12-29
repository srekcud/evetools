<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry\Project;

use App\Constant\EveConstants;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectJobMatch;
use App\Entity\IndustryStructureConfig;
use App\Entity\IndustryUserSettings;
use App\Entity\ProjectLifecycle;
use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Message\ComputeProjectPlan;
use App\Service\Mercure\MercurePublisherService;
use App\State\Mapper\Industry\Project\ProjectResourceMapper;
use App\Tests\Functional\Api\Industry\SeedsJitaOrderBooksAndCostIndices;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Uid\Uuid;

#[Group('issue-1572')]
final class ProjectPlanComputationApiTest extends WebTestCase
{
    use BuildsIshtarGroupProject;
    use HandlesPlanComputations;
    use SeedsIshtarBlueprintsAndTheProjectProduct;
    use SeedsJitaOrderBooksAndCostIndices;

    private const int LAST_RETRY = 3;
    private const int LINKED_ESI_JOB_ID = 515_720_001;
    private const string WORKED_LINE_REFUSAL = 'The line "R.A.M.- Starship Tech" carries a linked job, a purchase or a contribution and cannot be removed from the plan.';

    private string $structureId;

    private string $annexId;

    private array $publishedUpdates = [];

    protected function setUp(): void
    {
        $this->setUpIshtarGroupProject();
        $this->seedIshtarBlueprintsAndTheProjectProduct();
        $this->recordEsiRequestsInsteadOfSendingThem();
        $this->seedNoJitaSellOrderFor(self::RAM_STARSHIP_TECH_TYPE_ID, self::TRITANIUM_TYPE_ID);
        $this->em->remove($this->memberMorphiteContribution);
        $structure = (new IndustryStructureConfig())
            ->setUser($this->owner)
            ->setName('Raitaru Jita')
            ->setStructureType('raitaru')
            ->setSecurityType('highsec')
            ->setSolarSystemId(EveConstants::JITA_SOLAR_SYSTEM_ID)
            ->setFacilityTaxPercent(1.0)
            ->setRigs([]);
        $annex = (new IndustryStructureConfig())
            ->setUser($this->owner)
            ->setName('Raitaru Annex')
            ->setStructureType('raitaru')
            ->setSecurityType('highsec')
            ->setSolarSystemId(EveConstants::JITA_SOLAR_SYSTEM_ID)
            ->setFacilityTaxPercent(2.5)
            ->setRigs([]);
        $this->em->persist($structure);
        $this->em->persist($annex);
        $this->em->persist((new IndustryUserSettings())
            ->setUser($this->owner)
            ->setFavoriteManufacturingSystemId(EveConstants::JITA_SOLAR_SYSTEM_ID)
            ->setExportCostPerM3(800.0)
            ->setJumpBridgeCostPerM3(50.0));
        $this->em->flush();
        $this->structureId = $structure->getId()->toRfc4122();
        $this->annexId = $annex->getId()->toRfc4122();
        $hub = $this->createStub(HubInterface::class);
        $hub->method('publish')->willReturnCallback(function (Update $update): string {
            $this->publishedUpdates[] = $update;

            return 'urn:uuid:published';
        });
        self::getContainer()->set(MercurePublisherService::class, new MercurePublisherService($hub, new NullLogger()));
    }

    public function testDraftSetupWithNewStationsAnswersComputingLeavesTheBomAndSendsOneMessage(): void
    {
        $this->makeDraft();
        $bomBefore = $this->storedBom();

        $this->setupAs($this->owner, ['workStations' => ['final_products' => $this->structureId], 'markets' => [self::TRITANIUM_TYPE_ID => 'structure']]);

        self::assertResponseStatusCodeSame(200);
        $setup = $this->responseJson();
        self::assertArrayHasKey('marketsApplied', $setup);
        self::assertNull($setup['marketsApplied']);
        self::assertSame([false, 'computing'], [$setup['bomRebuilt'], $setup['planStatus']]);
        $messages = $this->sentPlanMessages();
        self::assertSame([$this->ishtarBatch->getId()->toRfc4122()], array_map(static fn (ComputeProjectPlan $message): string => $message->projectId, $messages));
        self::assertSame($bomBefore, $this->storedBom());
        self::assertSame([[], []], $this->storedSettings());
        self::assertSame(['computing', null], $this->planOfProject());
    }

    public function testHandledComputationRebuildsTheBomAppliesTheMarketsAndTellsEveryAcceptedMember(): void
    {
        $this->makeDraft();
        $message = $this->computationOf(['workStations' => ['final_products' => $this->structureId], 'markets' => [self::TRITANIUM_TYPE_ID => 'structure']]);
        $this->publishedUpdates = [];

        $this->handlePlanComputation($message);

        self::assertSame([
            [self::TRITANIUM_TYPE_ID, false, 10_680, 'structure'],
            [self::RAM_STARSHIP_TECH_TYPE_ID, true, 300, null],
            [self::ISHTAR_TYPE_ID, true, 2, null],
        ], $this->storedLineSummary());
        self::assertSame($this->publicationsForTheAcceptedMembers(), $this->projectPublications());
        self::assertSame(['ready', null], $this->planOfProject());
        self::assertSame(['final_products' => $this->structureId], $this->storedStations());

        $this->setupAs($this->owner, ['markets' => [self::TRITANIUM_TYPE_ID => 'jita']]);
        self::assertSame([1, 'ready'], [$this->responseJson()['marketsApplied'], $this->responseJson()['planStatus']]);
        self::assertSame([], $this->sentPlanMessages());
    }

    public function testSecondSetupWhileComputingSendsANewRequestAndTheLaterMarketWins(): void
    {
        $this->makeDraft();
        $first = $this->computationOf(['blacklistTypeIds' => [self::RAM_STARSHIP_TECH_TYPE_ID], 'markets' => [self::RAM_STARSHIP_TECH_TYPE_ID => 'structure', self::TRITANIUM_TYPE_ID => 'structure']]);
        $second = $this->computationOf(['workStations' => ['final_products' => $this->structureId], 'markets' => [self::TRITANIUM_TYPE_ID => 'jita']]);

        self::assertNotSame($first->requestId, $second->requestId);
        self::assertSame([[], []], $this->storedSettings());
        $this->handlePlanComputation($second);

        self::assertSame(['ready', null], $this->planOfProject());
        self::assertSame('jita', $this->storedMarketOfMaterial(self::TRITANIUM_TYPE_ID));
        self::assertSame('structure', $this->storedMarketOfMaterial(self::RAM_STARSHIP_TECH_TYPE_ID));
        self::assertSame(['final_products' => $this->structureId], $this->storedStations());
        self::assertSame([self::RAM_STARSHIP_TECH_TYPE_ID], $this->storedSettings()[1]);
    }

    public function testStationsOfTwoSetupsWhileComputingAreBothApplied(): void
    {
        $this->makeDraft();
        $this->computationOf(['workStations' => ['final_products' => $this->structureId]]);
        $second = $this->computationOf(['workStations' => ['components' => $this->annexId]]);
        self::assertSame([[], []], $this->storedSettings());

        $this->handlePlanComputation($second);

        self::assertSame(['components' => $this->annexId, 'final_products' => $this->structureId], $this->storedStations());
        self::assertSame(['ready', null], $this->planOfProject());
    }

    public function testRefusalOfAMergedComputationAppliesNeitherRequest(): void
    {
        $this->makeDraft();
        $this->computationOf(['blacklistTypeIds' => [self::RAM_STARSHIP_TECH_TYPE_ID]]);
        $second = $this->computationOf(['workStations' => ['final_products' => $this->structureId], 'markets' => [self::MORPHITE_TYPE_ID => 'jita']]);

        $this->handlePlanComputation($second);

        self::assertSame('failed', $this->planOfProject()[0]);
        self::assertSame([[], []], $this->storedSettings());
    }

    public function testMessageOfASupersededRequestChangesAndPublishesNothing(): void
    {
        $this->makeDraft();
        $first = $this->computationOf(['blacklistTypeIds' => [self::RAM_STARSHIP_TECH_TYPE_ID]]);
        $this->computationOf(['workStations' => ['final_products' => $this->structureId]]);
        $bomBefore = $this->storedBom();
        $this->publishedUpdates = [];

        $this->handlePlanComputation($first);

        self::assertSame($bomBefore, $this->storedBom());
        self::assertSame([[], []], $this->storedSettings());
        self::assertSame([], $this->projectPublications());
        self::assertSame(['computing', null], $this->planOfProject());
    }

    public function testSecondSetupWithIdenticalSettingsWhileComputingSendsAnotherMessage(): void
    {
        $this->makeDraft();
        $body = ['blacklistTypeIds' => [self::RAM_STARSHIP_TECH_TYPE_ID]];
        $first = $this->computationOf($body);

        $second = $this->computationOf($body);

        self::assertSame('computing', $this->responseJson()['planStatus']);
        self::assertNotSame($first->requestId, $second->requestId);
    }

    public function testSameMessageHandledTwiceDoesNothingTheSecondTime(): void
    {
        $this->makeDraft();
        $message = $this->computationOf(['blacklistTypeIds' => [self::RAM_STARSHIP_TECH_TYPE_ID]]);
        $this->handlePlanComputation($message);
        $bomAfterTheFirst = $this->storedBom();
        $this->publishedUpdates = [];

        $this->handlePlanComputation($message);

        self::assertSame($bomAfterTheFirst, $this->storedBom());
        self::assertSame([], $this->projectPublications());
        self::assertSame(['ready', null], $this->planOfProject());
    }

    public function testMessageOfADeletedProjectIsAcknowledgedAndPublishesNothing(): void
    {
        $this->makeDraft();
        $message = $this->computationOf(['blacklistTypeIds' => [self::RAM_STARSHIP_TECH_TYPE_ID]]);
        $this->actAs($this->owner);
        $this->request('DELETE', $this->projectUri($this->ishtarBatch));
        self::assertResponseStatusCodeSame(204);
        $this->publishedUpdates = [];

        $this->handlePlanComputation($message);

        self::assertSame([], $this->projectPublications());
    }

    public function testRefusedDropOfAWorkedLineFailsTheComputationAndLeavesTheBlacklist(): void
    {
        $bomBefore = $this->storedBom();
        $message = $this->computationOf(['blacklistTypeIds' => [self::RAM_STARSHIP_TECH_TYPE_ID]]);
        $this->publishedUpdates = [];

        $this->handlePlanComputation($message);

        self::assertSame(['failed', self::WORKED_LINE_REFUSAL], $this->planOfProject());
        self::assertSame([[], []], $this->storedSettings());
        self::assertSame($bomBefore, $this->storedBom());
        self::assertSame($this->publicationsForTheAcceptedMembers(), $this->projectPublications());
    }

    public function testMarketForATypeTheRebuiltPlanDoesNotBuyFailsTheComputationAndKeepsTheBom(): void
    {
        $this->makeDraft();
        $bomBefore = $this->storedBom();
        $message = $this->computationOf(['workStations' => ['final_products' => $this->structureId], 'blacklistTypeIds' => [self::RAM_STARSHIP_TECH_TYPE_ID], 'markets' => [self::MORPHITE_TYPE_ID => 'jita']]);

        $this->handlePlanComputation($message);

        self::assertSame(['failed', 'No material line of the project buys the type '.self::MORPHITE_TYPE_ID], $this->planOfProject());
        self::assertSame([[], []], $this->storedSettings());
        self::assertSame($bomBefore, $this->storedBom());
    }

    public function testUnexpectedErrorFailsTheComputationWithoutMessageOnlyOnceNoRetryIsLeft(): void
    {
        $this->makeDraft();
        $bomBefore = $this->storedBom();
        $message = $this->computationOf(['workStations' => ['final_products' => $this->structureId], 'blacklistTypeIds' => [self::RAM_STARSHIP_TECH_TYPE_ID]]);

        $this->failPlanComputation(new Envelope($message));

        self::assertSame(['computing', null], $this->planOfProject());
        $this->publishedUpdates = [];

        $this->failPlanComputation(new Envelope($message, [new RedeliveryStamp(self::LAST_RETRY)]));

        self::assertSame(['failed', null], $this->planOfProject());
        self::assertSame([[], []], $this->storedSettings());
        self::assertSame($bomBefore, $this->storedBom());
        self::assertSame($this->publicationsForTheAcceptedMembers(), $this->projectPublications());
    }

    public function testBlacklistPatchWhileComputingIsRefusedAndChangesNothing(): void
    {
        $this->makeDraft();
        $this->computationOf(['blacklistTypeIds' => [self::RAM_STARSHIP_TECH_TYPE_ID]]);
        $bomBefore = $this->storedBom();

        $this->actAs($this->owner);
        $this->request('PATCH', $this->projectUri($this->ishtarBatch), ['blacklistTypeIds' => [self::RAM_STARSHIP_TECH_TYPE_ID, self::NOCXIUM_TYPE_ID]]);

        self::assertContains($this->client->getResponse()->getStatusCode(), [400, 409]);
        self::assertSame($bomBefore, $this->storedBom());
        self::assertSame([[], []], $this->storedSettings());
        self::assertSame(['computing', null], $this->planOfProject());
    }

    public function testSuccessfulSetupAfterAFailureIsComputingThenReadyWithoutError(): void
    {
        $this->handlePlanComputation($this->computationOf(['blacklistTypeIds' => [self::RAM_STARSHIP_TECH_TYPE_ID]]));
        $this->setupAs($this->owner, ['markets' => [self::MORPHITE_TYPE_ID => 'structure']]);
        self::assertSame([1, 'failed'], [$this->responseJson()['marketsApplied'], $this->responseJson()['planStatus']]);

        $message = $this->computationOf(['workStations' => ['final_products' => $this->structureId]]);
        self::assertSame(['computing', null], $this->planOfProject());

        $this->handlePlanComputation($message);

        self::assertSame(['ready', null], $this->planOfProject());
    }

    public function testStatusChangeWhileComputingIsRefusedAndChangesNothing(): void
    {
        $this->makeDraft();
        $this->computationOf(['workStations' => ['final_products' => $this->structureId]]);

        $this->actAs($this->owner);
        $this->request('PATCH', $this->projectUri($this->ishtarBatch), ['status' => 'published']);

        self::assertResponseStatusCodeSame(409);
        $this->em->clear();
        self::assertSame(ProjectStatus::Draft, $this->em->find(IndustryProject::class, $this->ishtarBatch->getId())?->getStatus());
    }

    public function testFailureMessageIsReadByAcceptedMembersOnly(): void
    {
        $this->makeDraft();
        $this->computationOf(['workStations' => ['final_products' => $this->structureId], 'markets' => [self::ISHTAR_TYPE_ID => 'jita']]);
        $this->handlePlanComputation($this->sentPlanMessages()[0]);
        $project = $this->em->find(IndustryProject::class, $this->ishtarBatch->getId()) ?? throw new \LogicException('The project is gone.');
        $mapper = self::getContainer()->get(ProjectResourceMapper::class);
        $membership = $project->getMembers()->first() ?: throw new \LogicException('The project has no member.');

        self::assertSame(['failed', null], [$mapper->projectToResource($project, null)->planStatus, $mapper->projectToResource($project, null)->planError]);
        self::assertNotNull($mapper->projectToResource($project, $membership)->planError);
    }

    public function testUnknownStructureFailsTheComputationWithTheRefusalAndChangesNothing(): void
    {
        $this->makeDraft();
        $bomBefore = $this->storedBom();
        $message = $this->computationOf(['workStations' => ['final_products' => Uuid::v7()->toRfc4122()], 'blacklistTypeIds' => [self::RAM_STARSHIP_TECH_TYPE_ID]]);
        $this->publishedUpdates = [];

        $this->handlePlanComputation($message);

        self::assertSame(['failed', 'The structure is not one of the structures of the owner of the project.'], $this->planOfProject());
        self::assertSame([[], []], $this->storedSettings());
        self::assertSame($bomBefore, $this->storedBom());
        self::assertSame($this->publicationsForTheAcceptedMembers(), $this->projectPublications());
    }

    public function testLockedWorkFailsTheComputationWithTheRefusalAndChangesNothing(): void
    {
        $this->ramJobLine->addJobMatch((new IndustryProjectJobMatch())->setEsiJobId(self::LINKED_ESI_JOB_ID)->setRuns(self::RAM_RUNS)->setStatus('active')->setManual(true));
        $this->em->flush();
        $bomBefore = $this->storedBom();
        $message = $this->computationOf(['workStations' => ['components' => $this->annexId]]);

        $this->handlePlanComputation($message);

        self::assertSame(['failed', 'The station of the components work cannot change once a job is launched or a purchase is made.'], $this->planOfProject());
        self::assertSame([[], []], $this->storedSettings());
        self::assertSame($bomBefore, $this->storedBom());
    }

    private function storedStations(): array
    {
        $stations = array_map(static fn (array $choice): string => $choice['structureId'], $this->storedSettings()[0]);
        ksort($stations);

        return $stations;
    }

    private function makeDraft(): void
    {
        $this->ishtarBatch->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Draft));
        $this->em->flush();
    }

    private function setupAs(User $user, array $body): void
    {
        $this->actAs($user);
        $this->request('POST', $this->projectUri($this->ishtarBatch).'/setup', $body);
    }

    private function computationOf(array $body): ComputeProjectPlan
    {
        $this->setupAs($this->owner, $body);
        self::assertResponseStatusCodeSame(200);
        $messages = $this->sentPlanMessages();
        self::assertCount(1, $messages);

        return $messages[0];
    }

    private function failPlanComputation(Envelope $envelope): void
    {
        $dispatcher = self::getContainer()->get('event_dispatcher');
        $this->em->clear();
        $dispatcher->dispatch(new WorkerMessageFailedEvent($envelope, 'on_demand', new HandlerFailedException($envelope, [new \LogicException('Unexpected')])));
        $this->em->clear();
    }

    private function planOfProject(): array
    {
        $this->actAs($this->owner);
        $this->request('GET', $this->projectUri($this->ishtarBatch));
        self::assertResponseStatusCodeSame(200);
        $project = $this->responseJson();
        self::assertArrayHasKey('planStatus', $project);
        self::assertArrayHasKey('planError', $project);

        return [$project['planStatus'], $project['planError']];
    }

    private function storedSettings(): array
    {
        $this->em->clear();
        $project = $this->em->find(IndustryProject::class, $this->ishtarBatch->getId());

        return [$project->getWorkStations(), $project->getBlacklistTypeIds()];
    }

    private function storedBom(): array
    {
        return $this->em->getConnection()->fetchAllAssociative(
            'SELECT id, type_id, is_job, required_quantity, runs, planned_structure_id, sourcing_market FROM industry_project_bom_lines WHERE project_id = ? ORDER BY id',
            [$this->ishtarBatch->getId()->toRfc4122()],
        );
    }

    private function storedLineSummary(): array
    {
        $lines = array_map(
            static fn (array $line): array => [$line['type_id'], $line['is_job'], $line['required_quantity'], $line['sourcing_market']],
            $this->storedBom(),
        );
        usort($lines, static fn (array $a, array $b): int => [$a[1], $a[0]] <=> [$b[1], $b[0]]);

        return $lines;
    }

    private function storedMarketOfMaterial(int $typeId): ?string
    {
        $stored = $this->em->getConnection()->fetchOne('SELECT sourcing_market FROM industry_project_bom_lines WHERE project_id = ? AND type_id = ? AND is_job = false', [$this->ishtarBatch->getId()->toRfc4122(), $typeId]);

        return false === $stored ? throw new \LogicException('The material line is not stored.') : $stored;
    }

    private function projectPublications(): array
    {
        $publications = array_map(
            static fn (Update $update): array => [$update->getTopics()[0], json_decode($update->getData(), true, flags: JSON_THROW_ON_ERROR)['data']],
            array_filter($this->publishedUpdates, static fn (Update $update): bool => str_ends_with($update->getTopics()[0], '/sync/industry-project')),
        );
        sort($publications);

        return $publications;
    }

    private function publicationsForTheAcceptedMembers(): array
    {
        $data = ['projectId' => $this->ishtarBatch->getId()->toRfc4122()];
        $publications = array_map(
            static fn (User $user): array => ['/user/'.$user->getId()->toRfc4122().'/sync/industry-project', $data],
            [$this->owner, $this->member],
        );
        sort($publications);

        return $publications;
    }
}
