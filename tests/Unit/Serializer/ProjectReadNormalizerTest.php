<?php

declare(strict_types=1);

namespace App\Tests\Unit\Serializer;

use App\ApiResource\Industry\Project\PlacedActionResource;
use App\ApiResource\Industry\Project\ProjectBomLineResource;
use App\ApiResource\Industry\ProjectPurchaseResource;
use App\Serializer\ProjectReadNormalizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectReadNormalizer::class)]
#[Group('issue-2044')]
final class ProjectReadNormalizerTest extends TestCase
{
    private ProjectReadNormalizer $normalizer;

    protected function setUp(): void
    {
        $this->normalizer = new ProjectReadNormalizer();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function supportedFormats(): iterable
    {
        yield 'json' => ['json'];
        yield 'jsonld' => ['jsonld'];
    }

    #[DataProvider('supportedFormats')]
    public function testItSupportsTheBomLineAndThePlacedActionInJsonAndJsonLd(string $format): void
    {
        self::assertTrue($this->normalizer->supportsNormalization(new ProjectBomLineResource(), $format));
        self::assertTrue($this->normalizer->supportsNormalization(new PlacedActionResource(), $format));
    }

    public function testItLeavesOtherFormatsAndOtherResourcesToTheDefaultNormalizers(): void
    {
        self::assertFalse($this->normalizer->supportsNormalization(new PlacedActionResource(), 'csv'));
        self::assertFalse($this->normalizer->supportsNormalization(new PlacedActionResource(), null));
        self::assertFalse($this->normalizer->supportsNormalization(new ProjectPurchaseResource(), 'json'));
        self::assertFalse($this->normalizer->supportsNormalization(['id' => 'x'], 'json'));
    }

    public function testItDeclaresTheTwoResourcesAsItsOnlyTypes(): void
    {
        self::assertSame(
            [ProjectBomLineResource::class => true, PlacedActionResource::class => true],
            $this->normalizer->getSupportedTypes('json'),
        );
    }

    public function testItWritesEveryPublicFieldInDeclarationOrderKeepingNulls(): void
    {
        $action = new PlacedActionResource();
        $action->id = 'launch:line-9';
        $action->code = 'launch';
        $action->jobs = [['characterName' => null, 'runs' => 4, 'count' => 2]];

        self::assertSame(
            [
                'id' => 'launch:line-9',
                'projectId' => '',
                'projectName' => null,
                'code' => 'launch',
                'bomLineId' => null,
                'typeId' => null,
                'typeName' => null,
                'quantity' => null,
                'activityType' => null,
                'place' => ['kind' => 'anywhere', 'locationId' => null, 'name' => null, 'solarSystemId' => null, 'solarSystemName' => null, 'unknownReason' => null],
                'here' => null,
                'access' => null,
                'reservedByOthers' => [],
                'jobs' => [['characterName' => null, 'runs' => 4, 'count' => 2]],
                'splitOverhead' => null,
            ],
            $this->normalizer->normalize($action, 'json'),
        );
    }

    public function testItKeepsTheNestedBomRowsAsTheProviderBuiltThem(): void
    {
        $line = new ProjectBomLineResource();
        $line->id = 'line-1';
        $line->purchases = [['id' => 'p1', 'quantity' => 250, 'unitPrice' => 4.15, 'isMine' => true]];
        $line->estimatedPriceSource = ['market' => 'jita', 'side' => 'sell', 'method' => 'weighted', 'coveragePercent' => null];

        $payload = $this->normalizer->normalize($line, 'jsonld');

        self::assertSame([['id' => 'p1', 'quantity' => 250, 'unitPrice' => 4.15, 'isMine' => true]], $payload['purchases']);
        self::assertSame(['market' => 'jita', 'side' => 'sell', 'method' => 'weighted', 'coveragePercent' => null], $payload['estimatedPriceSource']);
        self::assertNull($payload['containerQuantity']);
        self::assertSame('none', $payload['containerStockState']);
    }
}
