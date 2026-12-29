<?php

declare(strict_types=1);

namespace App\Tests\Integration\OpenApi;

use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use App\ApiResource\Industry\CharacterSkillResource;
use App\ApiResource\Industry\Project\IndustryActionResource;
use App\ApiResource\Industry\Project\IndustryWorkshopProjectResource;
use App\ApiResource\Industry\StockpileTargetResource;
use App\ApiResource\Me\SkillGainsResource;
use App\Enum\CharacterSyncFailureReason;
use App\Enum\OrderPositionState;
use App\Enum\OrderPositionUnknownReason;
use App\Enum\ParticipantRole;
use App\Enum\ProjectStatus;
use App\Enum\SkillEffect;
use App\Enum\SkillGainUnknownReason;
use App\Enum\SkillTrainingUnknownReason;
use App\Service\Industry\Project\ActionSeverity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

#[Group('issue-1984')]
final class IndustryWorkspaceOpenApiSchemaTest extends KernelTestCase
{
    /** @var array<string, array<string, mixed>>|null */
    private static ?array $schemas = null;

    /** @return iterable<string, array{class-string}> */
    public static function resourcesThatKeepNullValues(): iterable
    {
        yield 'stockpile target' => [StockpileTargetResource::class];
        yield 'character skill' => [CharacterSkillResource::class];
        yield 'skill gains' => [SkillGainsResource::class];
        yield 'industry action' => [IndustryActionResource::class];
        yield 'workshop project' => [IndustryWorkshopProjectResource::class];
    }

    /** @return iterable<string, array{string}> */
    public static function schemasWhoseEveryPropertyIsRequired(): iterable
    {
        foreach ([
            'IndustryBlacklist', 'BpcPrice', 'ScannerFavorite', 'StockpileTarget', 'IndustryCharacterSkill',
            'IndustryCharacterSkill.CharacterSkillCollectionResource', 'ProductSearch',
            'ProductSearch.ProductSearchListResource', 'ManufacturableType', 'SkillGains', 'IndustryAction',
            'IndustryWorkshopProject',
        ] as $name) {
            yield $name => [$name];
        }
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function enumsOfThePhpDomain(): iterable
    {
        yield 'character sync failure reason' => ['characterSyncFailureReason', array_column(CharacterSyncFailureReason::cases(), 'value')];
        yield 'skill effect' => ['skillEffect', array_column(SkillEffect::cases(), 'value')];
        yield 'skill gain unknown reason' => ['skillGainUnknownReason', array_column(SkillGainUnknownReason::cases(), 'value')];
        yield 'skill training unknown reason' => ['skillTrainingUnknownReason', array_column(SkillTrainingUnknownReason::cases(), 'value')];
        yield 'project status' => ['projectStatus', array_column(ProjectStatus::cases(), 'value')];
        yield 'participant role' => ['participantRole', array_column(ParticipantRole::cases(), 'value')];
        yield 'action severity' => ['actionSeverity', array_column(ActionSeverity::cases(), 'value')];
        yield 'order position state' => ['orderPositionState', array_column(OrderPositionState::cases(), 'value')];
        yield 'order position unknown reason' => ['orderPositionUnknownReason', array_column(OrderPositionUnknownReason::cases(), 'value')];
    }

    #[DataProvider('schemasWhoseEveryPropertyIsRequired')]
    public function testEveryPropertyOfTheSchemaIsDeclaredRequired(string $schemaName): void
    {
        $schema = $this->schemas()[$schemaName];

        $required = $schema['required'] ?? [];
        $properties = array_keys($schema['properties']);
        sort($required);
        sort($properties);

        self::assertSame($properties, $required);
    }

    /** @param class-string $resourceClass */
    #[DataProvider('resourcesThatKeepNullValues')]
    public function testTheResourceSerialisesItsNullPropertiesSoThatItsRequiredPropertiesAreAlwaysPresent(string $resourceClass): void
    {
        $metadata = self::getContainer()->get(ResourceMetadataCollectionFactoryInterface::class)->create($resourceClass);

        foreach ($metadata as $resource) {
            self::assertFalse($resource->getNormalizationContext()['skip_null_values'] ?? true);
        }
    }

    /** @param list<string> $cases */
    #[DataProvider('enumsOfThePhpDomain')]
    public function testTheSchemaEnumsMatchTheValuesOfThePhpEnums(string $enumKey, array $cases): void
    {
        $documented = $this->documentedEnums()[$enumKey];
        sort($documented);
        sort($cases);

        self::assertSame($cases, $documented);
    }

    public function testTheBlacklistDocumentsItsCategoriesAndItems(): void
    {
        $properties = $this->schemas()['IndustryBlacklist']['properties'];

        self::assertSame(['key', 'label', 'groupIds', 'blacklisted', 'partiallyBlacklisted'], $properties['categories']['items']['required']);
        self::assertSame(['typeId', 'typeName'], $properties['items']['items']['required']);
        self::assertSame('integer', $properties['groupIds']['items']['type']);
    }

    public function testTheStockpileTargetDocumentsItsStage(): void
    {
        $properties = $this->schemas()['StockpileTarget']['properties'];

        self::assertSame(['raw_material', 'intermediate', 'component', 'final_product'], $properties['stage']['enum']);
        self::assertSame(['integer', 'null'], $properties['sourceProductTypeId']['type']);
    }

    public function testTheCharacterSkillDocumentsItsSourceAndSyncFailures(): void
    {
        $skill = $this->schemas()['IndustryCharacterSkill']['properties'];
        $collection = $this->schemas()['IndustryCharacterSkill.CharacterSkillCollectionResource']['properties'];
        $failure = $collection['failedCharacters']['items'];

        self::assertSame(['esi', 'manual', 'none'], $skill['source']['enum']);
        self::assertSame(['characterName', 'reason', 'statusCode'], $failure['required']);
        self::assertSame(['integer', 'null'], $failure['properties']['statusCode']['type']);
        self::assertSame('integer', $failure['properties']['corporationId']['type']);
    }

    public function testTheSkillGainsDocumentTheLinesAndThePeriod(): void
    {
        $properties = $this->schemas()['SkillGains']['properties'];
        $line = $properties['lines']['items'];

        self::assertSame(['from', 'to', 'days'], $properties['period']['required']);
        self::assertContains('gainPerTrainingDay', $line['required']);
        self::assertContains(null, $line['properties']['gainUnknownReason']['enum']);
        self::assertContains('science_slot', $line['properties']['effect']['enum']);
    }

    public function testTheActionDocumentsItsCodeTabAndUndercutOrder(): void
    {
        $properties = $this->schemas()['IndustryAction']['properties'];

        self::assertContains('undercut_sell_order', $properties['code']['enum']);
        self::assertContains('price_below_break_even', $properties['code']['enum']);
        self::assertContains('launch_job', $properties['code']['enum']);
        self::assertContains(null, $properties['tab']['enum']);
        self::assertSame(['object', 'null'], $properties['undercutOrder']['type']);
        self::assertContains('suggestedPrice', $properties['undercutOrder']['required']);
        self::assertSame(['first', 'undercut', 'unknown'], $properties['undercutOrder']['properties']['state']['enum']);
    }

    public function testTheWorkshopProjectDocumentsItsMembersPhasesAndProfit(): void
    {
        $properties = $this->schemas()['IndustryWorkshopProject']['properties'];
        $phase = $properties['phases']['items'];

        self::assertSame(['owner', 'admin', 'member'], $properties['members']['items']['properties']['role']['enum']);
        self::assertSame(['prepare', 'supply', 'produce', 'sell', 'close'], $phase['properties']['key']['enum']);
        self::assertSame(['object', 'null'], $phase['properties']['blockedReason']['type']);
        self::assertSame(['amount', 'status'], $properties['profit']['required']);
        self::assertContains('forecast', $properties['profit']['properties']['status']['enum']);
    }

    /** @return array<string, list<string>> */
    private function documentedEnums(): array
    {
        $schemas = $this->schemas();
        $withoutNull = static fn (array $values): array => array_values(array_filter($values, static fn (mixed $value): bool => null !== $value));
        $line = $schemas['SkillGains']['properties']['lines']['items']['properties'];
        $action = $schemas['IndustryAction']['properties'];
        $order = $action['undercutOrder']['properties'];

        return [
            'characterSyncFailureReason' => $schemas['IndustryCharacterSkill.CharacterSkillCollectionResource']['properties']['failedCharacters']['items']['properties']['reason']['enum'],
            'skillEffect' => $line['effect']['enum'],
            'skillGainUnknownReason' => $withoutNull($line['gainUnknownReason']['enum']),
            'skillTrainingUnknownReason' => $withoutNull($line['trainingUnknownReason']['enum']),
            'projectStatus' => $withoutNull($action['targetStatus']['enum']),
            'participantRole' => $schemas['IndustryWorkshopProject']['properties']['members']['items']['properties']['role']['enum'],
            'actionSeverity' => $action['severity']['enum'],
            'orderPositionState' => $order['state']['enum'],
            'orderPositionUnknownReason' => $withoutNull($order['unknownReason']['enum']),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private function schemas(): array
    {
        if (null === self::$schemas) {
            $application = new Application(self::bootKernel());
            $command = new CommandTester($application->find('api:openapi:export'));
            $command->execute([]);
            $document = json_decode($command->getDisplay(), true, 512, \JSON_THROW_ON_ERROR);
            self::$schemas = $document['components']['schemas'];
        }

        return self::$schemas;
    }
}
