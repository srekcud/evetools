<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry\Project;

use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-1364')]
final class ProjectTransportLegsApiTest extends WebTestCase
{
    use BuildsIshtarGroupProject;
    use SeedsHaulBetweenTwoStations;

    private const string UNKNOWN_PROJECT_ID = '0192f5c2-7c3e-7d4a-9b1e-3f6a2c8d4e64';

    protected function setUp(): void
    {
        $this->setUpIshtarGroupProject();
        $this->seedHaulBetweenTwoStations();
    }

    public function testAcceptedMemberReadsTheHaulLegsWithNullsKeptInTheResponse(): void
    {
        $this->actAs($this->member);
        $this->request('GET', $this->transportLegsUri());

        self::assertResponseStatusCodeSame(200);
        $response = $this->responseJson();
        self::assertSame(['id', 'legs', 'personalStockUnknownReason', 'unreadable'], $this->sortedKeys($response));
        self::assertSame($this->ishtarBatch->getId()->toRfc4122(), $response['id']);
        self::assertSame('personal_assets_not_synced', $response['personalStockUnknownReason']);
        self::assertSame(
            [['typeId' => self::TRITANIUM_TYPE_ID, 'typeName' => 'Tritanium', 'locationId' => self::STATION_B_LOCATION_ID, 'reason' => 'container_location_unknown']],
            $response['unreadable'],
        );

        self::assertCount(1, $response['legs']);
        $leg = $response['legs'][0];
        self::assertSame(['access', 'arrival', 'carrierCharacterIds', 'departure', 'key', 'lines', 'volume'], $this->sortedKeys($leg));
        self::assertSame('1042000000011>1042000000022', $leg['key']);
        self::assertSame(
            ['locationId' => self::STATION_A_LOCATION_ID, 'stationName' => 'Structure A', 'solarSystemId' => self::PERIMETER_SYSTEM_ID, 'solarSystemName' => 'Perimeter'],
            $leg['departure'],
        );
        self::assertSame(
            ['locationId' => self::STATION_B_LOCATION_ID, 'stationName' => 'Structure B', 'solarSystemId' => self::AMARR_SYSTEM_ID, 'solarSystemName' => 'Amarr'],
            $leg['arrival'],
        );
        self::assertSame('granted', $leg['access']);
        self::assertSame([$this->member->getMainCharacter()->getEveCharacterId()], $leg['carrierCharacterIds']);
        self::assertSame(5.0, $leg['volume']);

        self::assertCount(1, $leg['lines']);
        $line = $leg['lines'][0];
        self::assertSame(['quantity', 'readyAt', 'source', 'state', 'typeId', 'typeName', 'unitVolume', 'unknownReason', 'volume'], $this->sortedKeys($line));
        self::assertSame(
            [self::TRITANIUM_TYPE_ID, 'Tritanium', self::TRITANIUM_QUANTITY_ON_THE_ROAD, 'in_transit', 'transfer', 0.01, 5.0],
            [$line['typeId'], $line['typeName'], $line['quantity'], $line['state'], $line['source'], $line['unitVolume'], $line['volume']],
        );
        self::assertArrayHasKey('readyAt', $line);
        self::assertNull($line['readyAt']);
        self::assertArrayHasKey('unknownReason', $line);
        self::assertNull($line['unknownReason']);
    }

    public function testPilotOutsideTheProjectIsRefusedTheHaulLegs(): void
    {
        $this->actAs($this->outsider);
        $this->request('GET', $this->transportLegsUri());

        self::assertResponseStatusCodeSame(403);
        self::assertSame([403, 'You do not have access to this project'], $this->errorDetail());
    }

    public function testProjectIdentifierThatIsNotAUuidOrMatchesNoProjectIsNotFound(): void
    {
        foreach ([self::NOT_A_UUID, self::UNKNOWN_PROJECT_ID] as $projectId) {
            $this->actAs($this->owner);
            $this->request('GET', '/api/industry/projects/'.$projectId.'/transport-legs');

            self::assertResponseStatusCodeSame(404);
            self::assertSame([404, 'Project not found'], $this->errorDetail());
        }
    }

    public function testHaulLegsAreRefusedWithoutConnectedUser(): void
    {
        $this->request('GET', $this->transportLegsUri());

        self::assertResponseStatusCodeSame(401);
    }

    private function transportLegsUri(): string
    {
        return $this->projectUri($this->ishtarBatch).'/transport-legs';
    }

    private function sortedKeys(array $entry): array
    {
        $keys = array_keys($entry);
        sort($keys);

        return $keys;
    }
}
