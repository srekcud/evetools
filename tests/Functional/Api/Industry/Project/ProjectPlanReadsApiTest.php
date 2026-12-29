<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry\Project;

use App\Constant\EveConstants;
use App\Entity\IndustryProjectProduct;
use App\Entity\IndustryStructureConfig;
use App\Entity\IndustryUserSettings;
use App\Entity\Sde\InvType;
use App\Entity\User;
use App\Tests\Functional\Api\Industry\SeedsJitaOrderBooksAndCostIndices;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-1863')]
final class ProjectPlanReadsApiTest extends WebTestCase
{
    use BuildsIshtarGroupProject;
    use SeedsIshtarBlueprintsAndTheProjectProduct;
    use SeedsJitaOrderBooksAndCostIndices;

    private const float RAM_SELL_PRICE = 1_000.0;
    private const float TRITANIUM_SELL_PRICE = 5.0;
    private const float RAM_ADJUSTED_PRICE = 900.0;
    private const float TRITANIUM_ADJUSTED_PRICE = 4.0;
    private const float JITA_MANUFACTURING_COST_INDEX = 0.05;
    private const string UNKNOWN_PROJECT_ID = '0192f5c2-7c3e-7d4a-9b1e-3f6a2c8d4e63';
    private const string IMPOSSIBLE_PLAN_MESSAGE = 'No blueprint or reaction found for product type ID 34';

    protected function setUp(): void
    {
        $this->setUpIshtarGroupProject();
        $this->seedIshtarBlueprintsAndTheProjectProduct();
        $this->recordEsiRequestsInsteadOfSendingThem();
        $this->em->find(InvType::class, self::RAM_STARSHIP_TECH_TYPE_ID)->setVolume(0.04);
        $this->em->find(InvType::class, self::TRITANIUM_TYPE_ID)->setVolume(0.01);
        $this->em->persist((new IndustryStructureConfig())
            ->setUser($this->owner)
            ->setName('Jita Raitaru')
            ->setStructureType('raitaru')
            ->setSecurityType('highsec')
            ->setSolarSystemId(EveConstants::JITA_SOLAR_SYSTEM_ID)
            ->setFacilityTaxPercent(1.0)
            ->setRigs([]));
        $this->em->persist((new IndustryUserSettings())
            ->setUser($this->owner)
            ->setFavoriteManufacturingSystemId(EveConstants::JITA_SOLAR_SYSTEM_ID)
            ->setExportCostPerM3(800.0)
            ->setJumpBridgeCostPerM3(0.0));
        $this->em->flush();
    }

    public function testRequestedPartsEqualTheirEndpointsAndTheOthersAreNull(): void
    {
        $workStations = $this->read('/work-stations');
        $sourcingDecisions = $this->read('/sourcing-decisions');

        $planReads = $this->read('/plan-reads?parts=workStations,sourcingDecisions&buy='.self::RAM_STARSHIP_TECH_TYPE_ID);

        $this->assertPlanReadsShape($planReads);
        self::assertSame($workStations, $planReads['workStations']);
        self::assertSame($sourcingDecisions, $planReads['sourcingDecisions']);
        self::assertNull($planReads['stationQuantities']);
        self::assertNull($planReads['transportLegs']);
        $this->assertErrorsIsAnEmptyObject();
    }

    public function testWithoutPartsTheFourPartsAreReadAndTheLegsOfAProjectWithoutStationStayUncomputed(): void
    {
        $workStations = $this->read('/work-stations');
        $sourcingDecisions = $this->read('/sourcing-decisions');
        $stationQuantities = $this->read('/station-quantities');

        $planReads = $this->read('/plan-reads');

        $this->assertPlanReadsShape($planReads);
        self::assertSame($workStations, $planReads['workStations']);
        self::assertSame($sourcingDecisions, $planReads['sourcingDecisions']);
        self::assertSame($stationQuantities, $planReads['stationQuantities']);
        self::assertNull($planReads['transportLegs']);
        $this->assertErrorsIsAnEmptyObject();
    }

    public function testImpossiblePlanIsReportedPerPartAndTheOtherPartsAreStillRead(): void
    {
        $this->ishtarBatch->addProduct((new IndustryProjectProduct())
            ->setTypeId(self::TRITANIUM_TYPE_ID)
            ->setTypeName('Tritanium')
            ->setRuns(1)
            ->setSortOrder(1));
        $this->em->flush();
        foreach (['/work-stations', '/sourcing-decisions'] as $endpoint) {
            $this->requestAsOwner($endpoint);
            self::assertSame([422, self::IMPOSSIBLE_PLAN_MESSAGE], $this->errorDetail());
        }
        $stationQuantities = $this->read('/station-quantities');

        $planReads = $this->read('/plan-reads?parts=workStations,sourcingDecisions,stationQuantities,transportLegs');

        $this->assertPlanReadsShape($planReads);
        self::assertNull($planReads['workStations']);
        self::assertNull($planReads['sourcingDecisions']);
        self::assertSame($stationQuantities, $planReads['stationQuantities']);
        self::assertNull($planReads['transportLegs']);
        self::assertEquals(
            ['workStations' => self::IMPOSSIBLE_PLAN_MESSAGE, 'sourcingDecisions' => self::IMPOSSIBLE_PLAN_MESSAGE],
            $planReads['errors'],
        );
    }

    public function testUnknownOrEmptyPartsAreRefused(): void
    {
        foreach (['bom', 'workStations,bom', ''] as $parts) {
            $this->requestAsOwner('/plan-reads?parts='.$parts);

            self::assertResponseStatusCodeSame(400);
        }
    }

    public function testPlanReadsAreRefusedWithoutConnectedUser(): void
    {
        $this->request('GET', $this->projectUri($this->ishtarBatch).'/plan-reads');

        self::assertResponseStatusCodeSame(401);
    }

    public function testPilotOutsideTheProjectIsRefusedThePlanReads(): void
    {
        $this->assertAccessIsForbiddenTo($this->outsider);
    }

    public function testPilotWithAPendingInvitationIsRefusedThePlanReads(): void
    {
        $this->assertAccessIsForbiddenTo($this->pendingMember);
    }

    public function testPlanReadsOfAnUnknownProjectAreNotFound(): void
    {
        foreach ([self::NOT_A_UUID, self::UNKNOWN_PROJECT_ID] as $projectId) {
            $this->actAs($this->owner);
            $this->request('GET', '/api/industry/projects/'.$projectId.'/plan-reads');

            self::assertResponseStatusCodeSame(404);
            self::assertSame([404, 'Project not found'], $this->errorDetail());
        }
    }

    private function assertAccessIsForbiddenTo(User $pilot): void
    {
        $this->actAs($pilot);
        $this->request('GET', $this->projectUri($this->ishtarBatch).'/plan-reads');

        self::assertResponseStatusCodeSame(403);
        self::assertSame([403, 'You do not have access to this project'], $this->errorDetail());
    }

    private function assertPlanReadsShape(array $planReads): void
    {
        $keys = array_keys($planReads);
        sort($keys);
        self::assertSame(['errors', 'id', 'sourcingDecisions', 'stationQuantities', 'transportLegs', 'workStations'], $keys);
        self::assertSame($this->ishtarBatch->getId()->toRfc4122(), $planReads['id']);
    }

    private function assertErrorsIsAnEmptyObject(): void
    {
        $body = json_decode((string) $this->client->getResponse()->getContent(), flags: JSON_THROW_ON_ERROR);

        self::assertEquals(new \stdClass(), $body->errors);
    }

    private function read(string $path): array
    {
        $this->requestAsOwner($path);
        self::assertResponseStatusCodeSame(200);

        return $this->responseJson();
    }

    private function requestAsOwner(string $path): void
    {
        $this->actAs($this->owner);
        $this->seedPrices();
        $this->request('GET', $this->projectUri($this->ishtarBatch).$path);
    }

    private function seedPrices(): void
    {
        $this->seedAdjustedPrices([
            self::RAM_STARSHIP_TECH_TYPE_ID => self::RAM_ADJUSTED_PRICE,
            self::TRITANIUM_TYPE_ID => self::TRITANIUM_ADJUSTED_PRICE,
        ]);
        $this->seedJitaCostIndex('manufacturing', self::JITA_MANUFACTURING_COST_INDEX);
        $this->seedJitaSellOrderBooks([
            self::RAM_STARSHIP_TECH_TYPE_ID => [['price' => self::RAM_SELL_PRICE, 'volume' => 100_000]],
            self::TRITANIUM_TYPE_ID => [['price' => self::TRITANIUM_SELL_PRICE, 'volume' => 1_000_000]],
        ]);
    }
}
