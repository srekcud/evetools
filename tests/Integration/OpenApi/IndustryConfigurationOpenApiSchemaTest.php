<?php

declare(strict_types=1);

namespace App\Tests\Integration\OpenApi;

use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use App\ApiResource\Industry\BlueprintLibraryResource;
use App\ApiResource\Industry\CorporationStructureResource;
use App\ApiResource\Industry\FactoryProjectStockResource;
use App\ApiResource\Industry\FactoryStationResource;
use App\ApiResource\Industry\PersonalStockContainerResource;
use App\ApiResource\Industry\ProductionOpportunitiesResource;
use App\ApiResource\Industry\SellMarketResource;
use App\ApiResource\Industry\RunningJobsResource;
use App\ApiResource\Industry\SlotTrackerResource;
use App\ApiResource\Industry\StructureBonusPreviewResource;
use App\ApiResource\Industry\StructureConfigResource;
use App\ApiResource\Industry\StructureListExportResource;
use App\ApiResource\Industry\StructureListImportResource;
use App\ApiResource\Industry\StructureSearchResource;
use App\ApiResource\Industry\UserSettingsResource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

#[Group('issue-1984')]
final class IndustryConfigurationOpenApiSchemaTest extends KernelTestCase
{
    /** @var array<string, array<string, mixed>>|null */
    private static ?array $schemas = null;

    /** @return iterable<string, array{class-string}> */
    public static function resourcesThatKeepNullValues(): iterable
    {
        yield 'structure' => [StructureConfigResource::class];
        yield 'structure search' => [StructureSearchResource::class];
        yield 'structure bonus preview' => [StructureBonusPreviewResource::class];
        yield 'structure list export' => [StructureListExportResource::class];
        yield 'structure list import' => [StructureListImportResource::class];
        yield 'corporation structure' => [CorporationStructureResource::class];
        yield 'blueprint library' => [BlueprintLibraryResource::class];
        yield 'slot tracker' => [SlotTrackerResource::class];
        yield 'running jobs' => [RunningJobsResource::class];
        yield 'sell market' => [SellMarketResource::class];
        yield 'opportunities' => [ProductionOpportunitiesResource::class];
        yield 'factory station' => [FactoryStationResource::class];
        yield 'factory project stock' => [FactoryProjectStockResource::class];
        yield 'personal stock container' => [PersonalStockContainerResource::class];
        yield 'user settings' => [UserSettingsResource::class];
    }

    /** @return iterable<string, array{string}> */
    public static function schemasWhoseEveryPropertyIsRequired(): iterable
    {
        foreach ([
            'IndustryStructure', 'IndustryStructure.StructureConfigListResource', 'StructureSearch',
            'StructureSearch.StructureSearchListResource', 'IndustryStructureBonusPreview', 'IndustryStructureListExport',
            'IndustryStructureListImport', 'CorporationStructure', 'CorporationStructure.CorporationStructureListResource',
            'BlueprintLibrary', 'SlotTracker', 'RunningJobs', 'IndustrySellMarket', 'IndustryOpportunities', 'FactoryStation',
            'FactoryProjectStock', 'PersonalStockContainer', 'IndustryUserSettings',
        ] as $name) {
            yield $name => [$name];
        }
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

    public function testTheStructureDocumentsItsSecurityAndStructureTypes(): void
    {
        $properties = $this->schemas()['IndustryStructure']['properties'];

        self::assertSame(['highsec', 'lowsec', 'nullsec'], $properties['securityType']['enum']);
        self::assertContains('engineering_complex', $properties['structureType']['enum']);
    }

    public function testTheStructureListDocumentsTheRigOptionsOfBothActivities(): void
    {
        $rigOptions = $this->schemas()['IndustryStructure.StructureConfigListResource']['properties']['rigOptions'];

        self::assertSame(['manufacturing', 'reaction'], $rigOptions['required']);
        self::assertSame(['M', 'L', 'XL'], $rigOptions['properties']['reaction']['items']['properties']['size']['enum']);
        self::assertContains('targetCategories', $rigOptions['properties']['manufacturing']['items']['required']);
    }

    public function testTheCorporationStructureDocumentsItsSharedConfig(): void
    {
        $sharedConfig = $this->schemas()['CorporationStructure']['properties']['sharedConfig'];

        self::assertSame(['object', 'null'], $sharedConfig['type']);
        self::assertContains('hullToSpecify', $sharedConfig['required']);
        self::assertSame(['number', 'null'], $sharedConfig['properties']['manufacturingTimeBonus']['type']);
    }

    public function testTheStructureImportDocumentsTheStatusOfEachLine(): void
    {
        $line = $this->schemas()['IndustryStructureListImport']['properties']['entries']['items'];

        self::assertSame(['create', 'update', 'skip', 'invalid'], $line['properties']['status']['enum']);
        self::assertContains('errors', $line['required']);
    }

    public function testTheBlueprintLibraryDocumentsTheKindAndTheScopeOfEachBlueprint(): void
    {
        $properties = $this->schemas()['BlueprintLibrary']['properties'];
        $blueprint = $properties['blueprints']['items'];

        self::assertSame(['known', 'no_director', 'no_visibility'], $properties['corporationState']['enum']);
        self::assertSame(['bpo', 'bpc', 'bpr'], $blueprint['properties']['kind']['enum']);
        self::assertSame(['personal', 'corporation'], $blueprint['properties']['scope']['enum']);
        self::assertContains('usedByRunningJob', $blueprint['required']);
    }

    public function testTheSlotTrackerDocumentsTheSlotsJobsAndSuggestionsOfEachCharacter(): void
    {
        $properties = $this->schemas()['SlotTracker']['properties'];
        $character = $properties['characters']['items'];

        self::assertSame(['manufacturing', 'reaction', 'science'], $properties['globalKpis']['required']);
        self::assertSame(['integer', 'null'], $character['properties']['slots']['properties']['science']['properties']['max']['type']);
        self::assertContains('invention', $character['properties']['jobs']['items']['properties']['activityType']['enum']);
        self::assertSame(
            ['manufacturing', 'reaction', 'science'],
            $character['properties']['freeSlots']['items']['properties']['activityType']['enum'],
        );
        self::assertSame(['object', 'null'], $character['properties']['freeSlots']['items']['properties']['suggestion']['type']);
        self::assertContains('endDate', $properties['timeline']['items']['required']);
    }

    public function testTheRunningJobsDocumentTheSlotCountsAndTheTimelineWithoutSuggestions(): void
    {
        $properties = $this->schemas()['RunningJobs']['properties'];
        $character = $properties['characters']['items'];

        self::assertSame(['integer', 'null'], $character['properties']['slots']['properties']['science']['properties']['max']['type']);
        self::assertArrayNotHasKey('freeSlots', $character['properties']);
        self::assertContains('invention', $properties['timeline']['items']['properties']['activityType']['enum']);
    }

    public function testTheSellMarketDocumentsTheMarketsAndTheImmediateSale(): void
    {
        $properties = $this->schemas()['IndustrySellMarket']['properties'];
        $market = $properties['markets']['items'];

        self::assertSame(['jita', 'capital'], $market['properties']['key']['enum']);
        self::assertSame(['region_history', 'structure_estimate'], $market['properties']['volumeKind']['enum']);
        self::assertSame('object', $properties['immediateSale']['type']);
        self::assertSame(['averageUnitPrice', 'coveragePercent', 'netUnitPrice'], $properties['immediateSale']['required']);
    }

    public function testTheOpportunitiesDocumentTheLimitOfEachRow(): void
    {
        $properties = $this->schemas()['IndustryOpportunities']['properties'];
        $row = $properties['rows']['items'];

        self::assertSame(['market', 'capital', 'slots', null], $row['properties']['limitedBy']['enum']);
        self::assertSame(['jita', 'capital'], $row['properties']['market']['enum']);
        self::assertContains('missingSkills', $row['required']);
        self::assertSame(['object', 'null'], $properties['freeSlots']['type']);
    }

    public function testTheFactoryDocumentsTheSpecialisationsAndTheAccessOfAStation(): void
    {
        $properties = $this->schemas()['FactoryStation']['properties'];

        self::assertSame(['manufacturing', 'reaction'], $properties['specialisations']['items']['enum']);
        self::assertSame(['granted', 'denied', 'unknown'], $properties['access']['items']['properties']['status']['enum']);
    }

    public function testTheFactoryDocumentsTheStateOfTheStockOfAProject(): void
    {
        $properties = $this->schemas()['FactoryProjectStock']['properties'];

        self::assertSame(['reserved', 'consumed', 'returned'], $properties['state']['enum']);
    }

    public function testThePersonalStockContainerDocumentsItsStatus(): void
    {
        $properties = $this->schemas()['PersonalStockContainer']['properties'];

        self::assertSame(['known', 'unknown'], $properties['status']['enum']);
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
