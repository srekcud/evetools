<?php

declare(strict_types=1);

namespace App\Tests\Integration\OpenApi;

use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use App\ApiResource\Industry\BatchScanResultResource;
use App\ApiResource\Industry\BuyVsBuildResource;
use App\ApiResource\Industry\PivotAdvisorResource;
use App\ApiResource\Industry\ProfitMarginResource;
use App\ApiResource\Industry\StockpileImportPreviewResource;
use App\ApiResource\Industry\StockpileStatusResource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

#[Group('issue-1984')]
final class IndustryOpenApiSchemaTest extends KernelTestCase
{
    private const array PRICE_SOURCE_PROPERTIES = ['market', 'side', 'method', 'coveragePercent', 'percentile'];

    /** @return iterable<string, array{string, string}> */
    public static function resourcesWithPriceSources(): iterable
    {
        yield 'profit margin' => ['IndustryProfitMargin', 'priceSources'];
        yield 'batch scan' => ['IndustryBatchScan', 'priceSources'];
        yield 'buy vs build' => ['IndustryBuyVsBuild', 'priceSources'];
        yield 'stockpile status' => ['StockpileStatus', 'priceSources'];
        yield 'stockpile import preview' => ['StockpileImportPreview', 'priceSources'];
        yield 'pivot advisor source product' => ['IndustryPivotAdvisor', 'sourceProduct'];
    }

    /** @return iterable<string, array{class-string}> */
    public static function resourcesThatKeepNullValues(): iterable
    {
        yield 'profit margin' => [ProfitMarginResource::class];
        yield 'batch scan' => [BatchScanResultResource::class];
        yield 'buy vs build' => [BuyVsBuildResource::class];
        yield 'pivot advisor' => [PivotAdvisorResource::class];
        yield 'stockpile status' => [StockpileStatusResource::class];
        yield 'stockpile import preview' => [StockpileImportPreviewResource::class];
    }

    #[DataProvider('resourcesWithPriceSources')]
    public function testPriceSourcesAreDocumentedAsObjectsAndNotAsUntypedArrays(string $schemaName, string $propertyName): void
    {
        $property = $this->schemas()[$schemaName]['properties'][$propertyName];

        self::assertSame('object', $property['type']);
        self::assertArrayNotHasKey('anyOf', $property);
        self::assertArrayNotHasKey('oneOf', $property);
    }

    public function testTheProfitMarginPriceSourceListsItsMarketSideAndMethodValues(): void
    {
        $materials = $this->schemas()['IndustryProfitMargin']['properties']['priceSources']['properties']['materials'];

        self::assertSame(['jita', 'structure', 'contracts'], $materials['properties']['market']['enum']);
        self::assertSame(['sell', 'buy', 'mix'], $materials['properties']['side']['enum']);
        self::assertSame(['weighted', 'lowest', 'median', 'percentile'], $materials['properties']['method']['enum']);
        self::assertSame(self::PRICE_SOURCE_PROPERTIES, array_keys($materials['properties']));
        self::assertSame(['market', 'side', 'method', 'coveragePercent'], $materials['required']);
    }

    public function testTheStockpileStatusDocumentsItsKpisItsBottleneckAndItsFourStages(): void
    {
        $properties = $this->schemas()['StockpileStatus']['properties'];

        self::assertSame(['pipelineHealth', 'totalInvested', 'bottleneck', 'estOutput'], $properties['kpis']['required']);
        self::assertSame(['object', 'null'], $properties['kpis']['properties']['bottleneck']['type']);
        self::assertSame(
            ['raw_material', 'intermediate', 'component', 'final_product'],
            $properties['stages']['required'],
        );
        self::assertSame(
            ['met', 'partial', 'critical'],
            $properties['stages']['properties']['component']['properties']['items']['items']['properties']['status']['enum'],
        );
        self::assertSame('object', $properties['shoppingList']['items']['type']);
    }

    public function testTheBuyVsBuildComponentsDocumentTheirVerdictAndTheirPriceSources(): void
    {
        $component = $this->schemas()['IndustryBuyVsBuild']['properties']['components']['items'];

        self::assertSame(['build', 'buy', 'unknown'], $component['properties']['verdict']['enum']);
        self::assertContains('priceSources', $component['required']);
        self::assertSame(['object', 'null'], $component['properties']['priceSources']['properties']['buyStructure']['type']);
    }

    public function testThePivotMatrixDocumentsTheCoverageStatusOfEachCandidate(): void
    {
        $row = $this->schemas()['IndustryPivotAdvisor']['properties']['matrix']['items'];

        self::assertSame('object', $row['properties']['candidates']['type']);
        self::assertSame(
            ['covered', 'partial', 'none'],
            $row['properties']['candidates']['additionalProperties']['properties']['status']['enum'],
        );
    }

    public function testTheProfitMarginDocumentsTheInventionOfItsOptions(): void
    {
        $invention = $this->schemas()['IndustryProfitMargin']['properties']['invention'];

        self::assertSame(['object', 'null'], $invention['type']);
        self::assertContains('relics', $invention['required']);
        self::assertSame('array', $invention['properties']['datacores']['type']);
        self::assertSame(['string', 'null'], $invention['properties']['datacores']['items']['type']);
        self::assertContains('decryptorName', $invention['properties']['options']['items']['required']);
    }

    public function testTheBatchScanDocumentsItsContractSalesAsRequired(): void
    {
        $schema = $this->schemas()['IndustryBatchScan'];

        self::assertContains('contractSales', $schema['required']);
        self::assertSame(['low', 'medium'], $schema['properties']['contractSales']['properties']['confidence']['enum']);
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

    /** @return array<string, array<string, mixed>> */
    private function schemas(): array
    {
        $application = new Application(self::bootKernel());
        $command = new CommandTester($application->find('api:openapi:export'));
        $command->execute([]);
        $document = json_decode($command->getDisplay(), true, 512, \JSON_THROW_ON_ERROR);

        return $document['components']['schemas'];
    }
}
