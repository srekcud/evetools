<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\ProjectLifecycle;
use App\Entity\User;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Enum\ProjectStatus;
use App\Service\Mercure\MercurePublisherService;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Uid\Uuid;

#[Group('issue-1804')]
final class ChooseMineralPlanApiTest extends WebTestCase
{
    use BuildsIshtarGroupProject;
    use SeedsMineralPlanScenario;

    private array $publishedUpdates = [];

    protected function setUp(): void
    {
        $this->setUpMineralPlanScenario();
        $this->persistReprocessingProfile($this->member, [self::SIMPLE_ORE_PROCESSING => 5]);
        $hub = $this->createStub(HubInterface::class);
        $hub->method('publish')->willReturnCallback(function (Update $update): string {
            $this->publishedUpdates[] = $update;

            return 'urn:uuid:published';
        });
        self::getContainer()->set(MercurePublisherService::class, new MercurePublisherService($hub, new NullLogger()));
    }

    public function testOwnerThenAcceptedAdminChooseThePlanAndTheParticipantsReadItBack(): void
    {
        $this->requestAs($this->owner, 'POST', $this->mineralPlanUri(), ['plan' => 'ore_mix']);

        self::assertResponseStatusCodeSame(200);
        self::assertSame('ore_mix', $this->storedMineralPlan());
        $this->requestAs($this->member, 'GET', $this->mineralPlanUri());
        self::assertResponseStatusCodeSame(200);
        self::assertSame('ore_mix', $this->responseJson()['choice']);

        $admin = $this->persistPilot('Fenn Ador', self::OWNER_CORPORATION_ID);
        $this->addMembership($this->em->find(IndustryProject::class, $this->ishtarBatch->getId()), $admin, ParticipantRole::Admin, ParticipantStatus::Accepted);
        $this->em->flush();

        $this->requestAs($admin, 'POST', $this->mineralPlanUri(), ['plan' => 'minerals']);

        self::assertResponseStatusCodeSame(200);
        self::assertSame('minerals', $this->storedMineralPlan());
        $this->requestAs($this->member, 'GET', $this->mineralPlanUri());
        self::assertSame('minerals', $this->responseJson()['choice']);
    }

    public function testAcceptedMemberWhoIsNotAdminPilotOfAnotherCorporationAndPendingMemberAreRefused(): void
    {
        foreach ([$this->member, $this->outsider, $this->pendingMember] as $refused) {
            $this->requestAs($refused, 'POST', $this->mineralPlanUri(), ['plan' => 'ore_mix']);
            self::assertResponseStatusCodeSame(403);
        }

        self::assertNull($this->storedMineralPlan());
        self::assertSame([], $this->publishedUpdates);
    }

    public function testAnonymousVisitorIsUnauthorized(): void
    {
        $this->request('POST', $this->mineralPlanUri(), ['plan' => 'ore_mix']);

        self::assertResponseStatusCodeSame(401);
        self::assertNull($this->storedMineralPlan());
    }

    public function testUnknownProjectIsNotFound(): void
    {
        $this->requestAs($this->owner, 'POST', $this->mineralPlanUri(Uuid::v7()->toRfc4122()), ['plan' => 'ore_mix']);

        self::assertResponseStatusCodeSame(404);
        self::assertSame([404, 'Project not found'], $this->errorDetail());
    }

    public function testValueOtherThanMineralsOrOreMixIsABadRequestAndBodyWithoutPlanIsUnprocessableAndTheStoredChoiceStays(): void
    {
        $this->requestAs($this->owner, 'POST', $this->mineralPlanUri(), ['plan' => 'ore_mix']);
        self::assertResponseStatusCodeSame(200);

        foreach (['unknown', 'ORE_MIX', ' minerals', 'ore-mix'] as $plan) {
            $this->requestAs($this->owner, 'POST', $this->mineralPlanUri(), ['plan' => $plan]);
            self::assertResponseStatusCodeSame(400, 'plan '.$plan);
        }

        $this->requestAs($this->owner, 'POST', $this->mineralPlanUri(), []);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['plan'], $this->violatedPaths());

        $this->requestAs($this->owner, 'POST', $this->mineralPlanUri(), ['plan' => null]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['plan'], $this->violatedPaths());

        self::assertSame('ore_mix', $this->storedMineralPlan());
    }

    public function testCompletedProjectRefusesTheChoiceAndKeepsTheStoredPlan(): void
    {
        $this->requestAs($this->owner, 'POST', $this->mineralPlanUri(), ['plan' => 'ore_mix']);
        self::assertResponseStatusCodeSame(200);
        $this->ishtarBatch->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Completed));
        $this->em->flush();

        $this->requestAs($this->owner, 'POST', $this->mineralPlanUri(), ['plan' => 'minerals']);

        self::assertResponseStatusCodeSame(400);
        self::assertSame('ore_mix', $this->storedMineralPlan());
    }

    public function testEveryAcceptedParticipantIsToldOnTheIndustryProjectTopicAfterTheChoiceAndAPendingOneIsNot(): void
    {
        $this->requestAs($this->owner, 'POST', $this->mineralPlanUri(), ['plan' => 'ore_mix']);

        $expected = array_map(
            fn (User $user): array => ['/user/'.$user->getId()->toRfc4122().'/sync/industry-project', ['projectId' => $this->ishtarBatch->getId()->toRfc4122()]],
            [$this->owner, $this->member],
        );
        sort($expected);
        self::assertSame($expected, $this->publishedIndustryProjectEvents());
    }

    private function requestAs(User $user, string $method, string $uri, ?array $body = null): void
    {
        $this->actAs($user);
        $this->request($method, $uri, $body);
    }

    private function storedMineralPlan(): ?string
    {
        $stored = $this->em->getConnection()->fetchOne('SELECT mineral_plan FROM industry_projects WHERE id = ?', [$this->ishtarBatch->getId()->toRfc4122()]);

        return false === $stored ? throw new \LogicException('The project is not stored.') : $stored;
    }

    private function publishedIndustryProjectEvents(): array
    {
        $events = array_map(
            static fn (Update $update): array => [$update->getTopics()[0], json_decode($update->getData(), true, flags: JSON_THROW_ON_ERROR)['data']],
            $this->publishedUpdates,
        );
        sort($events);

        return $events;
    }
}
