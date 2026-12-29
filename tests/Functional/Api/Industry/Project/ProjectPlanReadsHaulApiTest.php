<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry\Project;

use App\Dto\Transfer\TransferEndpoint;
use App\Dto\Transfer\TransferLine;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectStationTransfer;
use App\Entity\User;
use App\Enum\TransferCarrierKind;
use App\Tests\Integration\RecordsSqlQueries;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

#[Group('issue-1863')]
final class ProjectPlanReadsHaulApiTest extends WebTestCase
{
    use BuildsIshtarGroupProject;
    use RecordsSqlQueries;
    use SeedsHaulBetweenTwoStations;

    private const string STATION_TRANSFERS_TABLE_PATTERN = '/industry_project_station_transfers/';

    protected function setUp(): void
    {
        $this->setUpIshtarGroupProject();
        $this->seedHaulBetweenTwoStations();
    }

    public function testProjectWithTwoStationsReadsQuantitiesAndLegsEqualToTheirEndpoints(): void
    {
        $this->sendTritaniumBackToTheFirstStation();
        $stationQuantities = $this->read('/station-quantities');
        $transportLegs = $this->read('/transport-legs');
        self::assertCount(2, $this->locationIdsOf($stationQuantities));

        $planReads = $this->read('/plan-reads?parts=stationQuantities,transportLegs');

        self::assertSame($stationQuantities, $planReads['stationQuantities']);
        self::assertSame($transportLegs, $planReads['transportLegs']);
        self::assertArrayHasKey('workStations', $planReads);
        self::assertNull($planReads['workStations']);
        self::assertArrayHasKey('sourcingDecisions', $planReads);
        self::assertNull($planReads['sourcingDecisions']);
    }

    public function testProjectWithOneStationGetsNoLegsAlongWithItsQuantitiesButReadsThemWhenAskedAlone(): void
    {
        $this->keepOnlyTheFirstStation();
        $stationQuantities = $this->read('/station-quantities');
        $transportLegs = $this->read('/transport-legs');
        self::assertSame([self::STATION_A_LOCATION_ID], $this->locationIdsOf($stationQuantities));

        $together = $this->read('/plan-reads?parts=stationQuantities,transportLegs');

        self::assertSame($stationQuantities, $together['stationQuantities']);
        self::assertArrayHasKey('transportLegs', $together);
        self::assertNull($together['transportLegs']);

        $alone = $this->read('/plan-reads?parts=transportLegs');

        self::assertSame($transportLegs, $alone['transportLegs']);
        self::assertArrayHasKey('stationQuantities', $alone);
        self::assertNull($alone['stationQuantities']);
    }

    public function testFailingPartFailsTheWholeRead(): void
    {
        $this->actAs($this->member);
        $this->request('GET', $this->projectUri($this->ishtarBatch).'/plan-reads?parts=stationQuantities,workStations');

        self::assertResponseStatusCodeSame(500);
    }

    public function testQuantitiesAreComputedOnceWhenTheLegsAreReadWithThem(): void
    {
        $this->sendTritaniumBackToTheFirstStation();
        $legsAlone = $this->queriesMatching($this->queriesOfRead('/transport-legs'), self::STATION_TRANSFERS_TABLE_PATTERN);

        $together = $this->queriesMatching($this->queriesOfRead('/plan-reads?parts=stationQuantities,transportLegs'), self::STATION_TRANSFERS_TABLE_PATTERN);

        self::assertCount(\count($legsAlone), $together);
    }

    private function sendTritaniumBackToTheFirstStation(): void
    {
        $this->em->persist(new IndustryProjectStationTransfer(
            $this->em->getReference(IndustryProject::class, $this->ishtarBatch->getId()),
            $this->em->getReference(User::class, $this->member->getId()),
            Uuid::v7(),
            0,
            TransferCarrierKind::Courier,
            new TransferEndpoint(self::AMARR_SYSTEM_ID, self::STATION_B_LOCATION_ID),
            new TransferEndpoint(self::PERIMETER_SYSTEM_ID, self::STATION_A_LOCATION_ID),
            [new TransferLine(self::TRITANIUM_TYPE_ID, 200, null, null)],
            new \DateTimeImmutable('2026-11-22T10:00:00+00:00'),
        ));
        $this->em->flush();
    }

    private function keepOnlyTheFirstStation(): void
    {
        $structureId = $this->ishtarBatch->getWorkStations()['components']['structureId'];
        $this->ishtarBatch->changeProductionSettings($this->ishtarBatch->getProductionSettings()->withWorkStations([
            'final_products' => ['structureId' => $structureId, 'recommendedStructureId' => null],
            'components' => ['structureId' => $structureId, 'recommendedStructureId' => null],
        ]));
        $this->ramJobLine->setPlannedStructureId($structureId);
        $this->em->createQuery('DELETE FROM App\Entity\IndustryProjectStationTransfer t')->execute();
        $this->em->flush();
    }

    private function locationIdsOf(array $stationQuantities): array
    {
        $locationIds = [];
        foreach ($stationQuantities as $typeQuantities) {
            foreach ($typeQuantities['stations'] ?? [] as $station) {
                if (null !== $station['locationId']) {
                    $locationIds[$station['locationId']] = $station['locationId'];
                }
            }
        }
        sort($locationIds);

        return $locationIds;
    }

    private function read(string $path): array
    {
        $this->actAs($this->member);
        $this->request('GET', $this->projectUri($this->ishtarBatch).$path);
        self::assertResponseStatusCodeSame(200);

        return $this->responseJson();
    }

    private function queriesOfRead(string $path): array
    {
        $uri = $this->projectUri($this->ishtarBatch).$path;
        $this->em->clear();
        $this->actAs($this->member);
        $queries = $this->sqlExecutedDuring(fn () => $this->request('GET', $uri));
        self::assertResponseStatusCodeSame(200);

        return $queries;
    }
}
