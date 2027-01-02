<?php

declare(strict_types=1);

namespace App\Tests\Integration\Serializer;

use App\ApiResource\Industry\Project\PlacedActionResource;
use App\ApiResource\Industry\Project\ProjectBomLineResource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Serializer\SerializerInterface;

#[Group('issue-2044')]
final class ProjectReadSerializationTest extends KernelTestCase
{
    private const array BOM_LINE_FIELDS = [
        'id', 'typeId', 'typeName', 'requiredQuantity', 'fulfilledQuantity', 'remainingQuantity', 'safetyMarginQuantity', 'fulfillmentPercent',
        'containerQuantity', 'containerStockState', 'estimatedPrice', 'launchPrice', 'unclaimedQuantity', 'unclaimedValue',
        'estimatedTotal', 'estimatedPriceSource', 'isJob', 'jobGroup', 'activityType', 'blueprintName', 'parentTypeId',
        'meLevel', 'teLevel', 'runs', 'expectedBlueprintCopies', 'inventionConfidence', 'isFulfilled', 'jobMatches',
        'matchedRuns', 'deliveredRuns', 'purchases', 'purchasedQuantity', 'reservations', 'pendingContributions', 'reservedQuantity', 'freeQuantity',
    ];

    private const array PLACED_ACTION_FIELDS = [
        'id', 'projectId', 'projectName', 'code', 'bomLineId', 'typeId', 'typeName', 'quantity', 'activityType',
        'place', 'here', 'access', 'reservedByOthers', 'jobs', 'splitOverhead',
    ];

    private SerializerInterface $serializer;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->serializer = self::getContainer()->get('serializer');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function formats(): iterable
    {
        yield 'json' => ['json'];
        yield 'jsonld' => ['jsonld'];
    }

    #[DataProvider('formats')]
    public function testBomLineIsWrittenWithItsFieldsInDeclarationOrderAndNullsKept(string $format): void
    {
        $payload = $this->decode($this->serializer->serialize([self::bomLine()], $format, ['skip_null_values' => false]), $format);

        self::assertSame(self::BOM_LINE_FIELDS, array_keys($payload[0]));
        self::assertNull($payload[0]['containerQuantity']);
        self::assertEquals(100, $payload[0]['fulfillmentPercent']);
        self::assertSame([['participantId' => 'p1', 'characterName' => null, 'quantity' => 3, 'isMine' => true]], $payload[0]['reservations']);
    }

    #[DataProvider('formats')]
    public function testPlacedActionIsWrittenWithItsFieldsInDeclarationOrderAndNullsKept(string $format): void
    {
        $payload = $this->decode($this->serializer->serialize([self::placedAction()], $format, ['skip_null_values' => false]), $format);

        self::assertSame(self::PLACED_ACTION_FIELDS, array_keys($payload[0]));
        self::assertNull($payload[0]['projectName']);
        self::assertSame(['kind' => 'station', 'locationId' => 60003760, 'name' => 'Jita IV', 'solarSystemId' => 30000142, 'solarSystemName' => 'Jita', 'unknownReason' => null], $payload[0]['place']);
        self::assertSame([['characterName' => 'Aria', 'quantity' => 2]], $payload[0]['reservedByOthers']);
    }

    private function decode(string $json, string $format): array
    {
        $decoded = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        return 'jsonld' === $format ? $decoded['member'] ?? $decoded : $decoded;
    }

    private static function bomLine(): ProjectBomLineResource
    {
        $line = new ProjectBomLineResource();
        $line->id = '0198f0a2-6f3b-7c1e-9a55-3d2a1b9c0e11';
        $line->typeId = 34;
        $line->typeName = 'Tritanium';
        $line->requiredQuantity = 12_000;
        $line->fulfilledQuantity = 12_000;
        $line->remainingQuantity = 0;
        $line->fulfillmentPercent = 100.0;
        $line->isJob = false;
        $line->isFulfilled = true;
        $line->reservations = [['participantId' => 'p1', 'characterName' => null, 'quantity' => 3, 'isMine' => true]];

        return $line;
    }

    private static function placedAction(): PlacedActionResource
    {
        $action = new PlacedActionResource();
        $action->id = 'buy:line-1';
        $action->projectId = '0198f0a2-6f3b-7c1e-9a55-3d2a1b9c0e11';
        $action->code = 'buy';
        $action->typeId = 34;
        $action->typeName = 'Tritanium';
        $action->quantity = 500;
        $action->place = ['kind' => 'station', 'locationId' => 60003760, 'name' => 'Jita IV', 'solarSystemId' => 30000142, 'solarSystemName' => 'Jita', 'unknownReason' => null];
        $action->here = true;
        $action->reservedByOthers = [['characterName' => 'Aria', 'quantity' => 2]];

        return $action;
    }
}
