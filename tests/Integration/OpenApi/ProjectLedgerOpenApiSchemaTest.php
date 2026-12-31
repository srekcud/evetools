<?php

declare(strict_types=1);

namespace App\Tests\Integration\OpenApi;

use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use App\ApiResource\Industry\Project\IndustryProjectResource;
use App\ApiResource\Industry\Project\IndustryProjectTemplateResource;
use App\ApiResource\Industry\Project\MaterialValuePreviewResource;
use App\ApiResource\Industry\Project\ProjectContractSuggestionsResource;
use App\ApiResource\Industry\Project\ProjectContributionResource;
use App\ApiResource\Industry\Project\ProjectDistributionResource;
use App\ApiResource\Industry\Project\ProjectParticipantResource;
use App\ApiResource\Industry\Project\ProjectSaleResource;
use App\ApiResource\Industry\Project\ProjectSaleSuggestionListResource;
use App\ApiResource\Industry\Project\ProjectSellForecastResource;
use App\ApiResource\Industry\Project\ProjectSettlementResource;
use App\ApiResource\Industry\Project\ProjectSurplusResource;
use App\ApiResource\Industry\Project\ProjectUnclaimedStockAllocationResource;
use App\Enum\ContributionStatus;
use App\Enum\ContributionType;
use App\Enum\ContributionValueSource;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Enum\PlanStatus;
use App\Enum\ProjectStatus;
use App\Enum\SaleChannel;
use App\Service\Industry\Project\Contract\ContractSaleReader;
use App\Service\Industry\Project\ProjectBreakEven;
use App\Service\Industry\Project\ProjectSurplusSource;
use App\Service\Industry\Project\TransfersUnavailableReason;
use App\Service\Sync\WalletReadingStateReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

#[Group('issue-1984')]
final class ProjectLedgerOpenApiSchemaTest extends KernelTestCase
{
    private const array SCHEMA_NAMES = [
        'IndustryProject', 'IndustryProjectTemplate', 'ProjectParticipant', 'IndustryProjectContribution', 'IndustryProjectSale',
        'IndustryProjectSale.RecordedSalesBatchResource', 'ProjectSaleSuggestionList', 'ProjectSellForecast', 'ProjectDistribution',
        'IndustryProjectSettlement', 'IndustryProjectContractSuggestions', 'IndustryProjectUnclaimedStockAllocation',
        'MaterialValuePreview', 'ProjectSurplus',
    ];

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $schemas = null;

    /** @return iterable<string, array{string}> */
    public static function ledgerSchemas(): iterable
    {
        foreach (self::SCHEMA_NAMES as $name) {
            yield $name => [$name];
        }
    }

    /** @return iterable<string, array{class-string}> */
    public static function ledgerResources(): iterable
    {
        foreach ([
            IndustryProjectResource::class, IndustryProjectTemplateResource::class, ProjectParticipantResource::class,
            ProjectContributionResource::class, ProjectSaleResource::class, ProjectSaleSuggestionListResource::class, ProjectSellForecastResource::class, ProjectDistributionResource::class,
            ProjectSettlementResource::class, ProjectContractSuggestionsResource::class, ProjectUnclaimedStockAllocationResource::class,
            MaterialValuePreviewResource::class, ProjectSurplusResource::class,
        ] as $resourceClass) {
            yield $resourceClass => [$resourceClass];
        }
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function enumsOfThePhpDomain(): iterable
    {
        yield 'project status' => ['projectStatus', array_column(ProjectStatus::cases(), 'value')];
        yield 'plan status' => ['planStatus', array_column(PlanStatus::cases(), 'value')];
        yield 'participant role' => ['participantRole', array_column(ParticipantRole::cases(), 'value')];
        yield 'viewer role' => ['viewerRole', array_column(ParticipantRole::cases(), 'value')];
        yield 'participant status' => ['participantStatus', array_column(ParticipantStatus::cases(), 'value')];
        yield 'contribution type' => ['contributionType', array_column(ContributionType::cases(), 'value')];
        yield 'contribution status' => ['contributionStatus', array_column(ContributionStatus::cases(), 'value')];
        yield 'contribution value source' => ['contributionValueSource', array_column(ContributionValueSource::cases(), 'value')];
        yield 'sale channel' => ['saleChannel', array_column(SaleChannel::cases(), 'value')];
        yield 'wallet reading status' => ['walletReadingStatus', [
            WalletReadingStateReader::STATUS_NO_TOKEN, WalletReadingStateReader::STATUS_MISSING_SCOPE,
            WalletReadingStateReader::STATUS_NEVER_READ, WalletReadingStateReader::STATUS_READ,
        ]];
        yield 'break even unknown reason' => ['breakEvenUnknownReason', [
            ProjectBreakEven::NO_FINAL_PRODUCT, ProjectBreakEven::SEVERAL_FINAL_PRODUCTS, ProjectBreakEven::JOBS_NOT_DELIVERED,
            ProjectBreakEven::COST_UNKNOWN, ProjectBreakEven::UNCLAIMED_STOCK, ProjectBreakEven::NO_COST, ProjectBreakEven::FEES_UNKNOWN,
        ]];
        yield 'cost per unit unknown reason' => ['costPerUnitUnknownReason', [
            ProjectBreakEven::NO_FINAL_PRODUCT, ProjectBreakEven::SEVERAL_FINAL_PRODUCTS, ProjectBreakEven::JOBS_NOT_DELIVERED,
            ProjectBreakEven::COST_UNKNOWN, ProjectBreakEven::UNCLAIMED_STOCK, ProjectBreakEven::NO_COST, ProjectBreakEven::FEES_UNKNOWN,
        ]];
        yield 'transfers unavailable reason' => ['transfersUnavailableReason', array_column(TransfersUnavailableReason::cases(), 'value')];
        yield 'contract unreadable reason' => ['contractUnreadableReason', [ContractSaleReader::REASON_NO_TOKEN, ContractSaleReader::REASON_ESI_ERROR]];
        yield 'surplus source' => ['surplusSource', array_column(ProjectSurplusSource::cases(), 'value')];
        yield 'unclaimed stock mode' => ['unclaimedStockMode', ['assign', 'donate']];
    }

    #[DataProvider('ledgerSchemas')]
    public function testEveryPropertyOfTheSchemaIsDeclaredRequired(string $schemaName): void
    {
        $schema = $this->schemas()[$schemaName];

        $required = $schema['required'] ?? [];
        $properties = array_keys($schema['properties']);
        sort($required);
        sort($properties);

        self::assertSame($properties, $required);
    }

    #[DataProvider('ledgerSchemas')]
    public function testNoArrayOrObjectPropertyOfTheSchemaIsLeftUntyped(string $schemaName): void
    {
        self::assertSame([], $this->untypedPaths($this->schemas()[$schemaName], ''));
    }

    /** @param class-string $resourceClass */
    #[DataProvider('ledgerResources')]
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
        $documented = $this->withoutNull($this->documentedEnums()[$enumKey]);
        sort($documented);
        sort($cases);

        self::assertSame($cases, $documented);
    }

    public function testTheProjectDocumentsItsItemsWorkStationsAndViewerMembership(): void
    {
        $properties = $this->schemas()['IndustryProject']['properties'];

        self::assertSame(['typeId', 'typeName', 'meLevel', 'teLevel', 'runs'], $properties['items']['items']['required']);
        self::assertSame(['array', 'null'], $properties['producerCharacterIds']['type']);
        self::assertSame(['object', 'null'], $properties['lineRentalRatesOverride']['type']);
        self::assertSame(['structureId', 'recommendedStructureId'], $properties['workStations']['additionalProperties']['required']);
        self::assertContains(null, $properties['myRole']['enum']);
        self::assertSame(['accepted', 'pending', null], $properties['myStatus']['enum']);
        self::assertSame(['string', 'null'], $properties['planError']['type']);
    }

    public function testTheTemplateDocumentsTheSameItemsAsTheProject(): void
    {
        $template = $this->schemas()['IndustryProjectTemplate']['properties'];
        $project = $this->schemas()['IndustryProject']['properties'];

        self::assertSame($project['items'], $template['items']);
        self::assertSame($project['blacklistGroupIds'], $template['blacklistGroupIds']);
        self::assertSame($project['blacklistTypeIds'], $template['blacklistTypeIds']);
    }

    public function testTheContributionDocumentsItsPriceSourceAndItsNullableValueSource(): void
    {
        $properties = $this->schemas()['IndustryProjectContribution']['properties'];

        self::assertSame(['object', 'null'], $properties['estimatedValueSource']['type']);
        self::assertSame(['market', 'side', 'method', 'coveragePercent'], $properties['estimatedValueSource']['required']);
        self::assertContains(null, $properties['valueSource']['enum']);
        self::assertSame(['integer', 'null'], $properties['walletBackedQuantity']['type']);
    }

    public function testTheSaleAndTheRecordedBatchShareTheSameSaleShape(): void
    {
        $sale = $this->schemas()['IndustryProjectSale'];
        $batch = $this->schemas()['IndustryProjectSale.RecordedSalesBatchResource']['properties'];

        self::assertSame($sale['required'], $batch['recorded']['items']['required']);
        self::assertSame(array_keys($sale['properties']), array_keys($batch['recorded']['items']['properties']));
        self::assertSame(['transactionId', 'message'], $batch['failures']['items']['required']);
    }

    public function testTheSaleSuggestionListDocumentsItsSuggestionsAndWalletReadings(): void
    {
        $properties = $this->schemas()['ProjectSaleSuggestionList']['properties'];

        self::assertContains('possibleDuplicateSaleIds', $properties['suggestions']['items']['required']);
        self::assertSame('string', $properties['suggestions']['items']['properties']['possibleDuplicateSaleIds']['items']['type']);
        self::assertSame(['characterName', 'status', 'readAt', 'nextReadAt'], $properties['walletReadings']['items']['required']);
    }

    public function testTheSellForecastDocumentsItsMarketsAndTotals(): void
    {
        $properties = $this->schemas()['ProjectSellForecast']['properties'];
        $product = $properties['products']['items'];

        self::assertSame(['object', 'null'], $properties['sellStructure']['type']);
        self::assertSame(['object', 'null'], $product['properties']['structure']['type']);
        self::assertSame('object', $product['properties']['jita']['type']);
        self::assertSame($product['properties']['jita']['required'], $product['properties']['structure']['required']);
        self::assertContains('daysToSell', $product['properties']['jita']['required']);
        self::assertContains('remainingCostUnknownLineCount', $properties['totals']['required']);
        self::assertContains('undeclaredConsumption', $properties['totals']['required']);
        self::assertContains('undeclaredConsumptionValue', $properties['totals']['required']);
    }

    public function testTheDistributionDocumentsItsProductsSalesStockLinesAndMembers(): void
    {
        $properties = $this->schemas()['ProjectDistribution']['properties'];

        self::assertSame(['typeId', 'typeName', 'unsoldQuantity', 'lastUnitPrice'], $properties['unsoldProducts']['items']['required']);
        self::assertSame(['typeId', 'typeName', 'quantity', 'revenue'], $properties['unmatchedSales']['items']['required']);
        self::assertSame(['bomLineId', 'typeId', 'typeName', 'quantity'], $properties['unclaimedStockLines']['items']['required']);
        self::assertContains('payoutTotal', $properties['members']['items']['required']);
        self::assertSame(['number', 'null'], $properties['members']['items']['properties']['payoutTotal']['type']);
        self::assertSame(['number', 'null'], $properties['contractFees']['type']);
    }

    public function testTheSettlementDocumentsItsTransfersAndClosingChecks(): void
    {
        $properties = $this->schemas()['IndustryProjectSettlement']['properties'];

        self::assertSame(['array', 'null'], $properties['transfers']['type']);
        self::assertContains('canConfirm', $properties['transfers']['items']['required']);
        self::assertSame(
            ['pendingContributionCount', 'unsoldProducts', 'marginPercent', 'transfersTotal', 'transfersReceived'],
            $properties['checks']['required'],
        );
        self::assertSame(['typeId', 'typeName', 'quantity'], $properties['checks']['properties']['unsoldProducts']['items']['required']);
    }

    public function testTheContractSuggestionsDocumentTheirCandidatesAndUnreadableCharacters(): void
    {
        $properties = $this->schemas()['IndustryProjectContractSuggestions']['properties'];

        self::assertContains('contractFees', $properties['candidates']['items']['required']);
        self::assertSame(['characterId', 'reason'], $properties['unreadableCharacters']['items']['required']);
    }

    public function testTheMaterialValuePreviewDocumentsItsMatches(): void
    {
        $properties = $this->schemas()['MaterialValuePreview']['properties'];

        self::assertSame(['date', 'quantity', 'unitPrice'], $properties['matches']['items']['required']);
    }

    /** @return array<string, list<mixed>> */
    private function documentedEnums(): array
    {
        $schemas = $this->schemas();
        $project = $schemas['IndustryProject']['properties'];
        $contribution = $schemas['IndustryProjectContribution']['properties'];
        $distribution = $schemas['ProjectDistribution']['properties'];

        return [
            'projectStatus' => $project['status']['enum'],
            'planStatus' => $project['planStatus']['enum'],
            'participantRole' => $schemas['ProjectParticipant']['properties']['role']['enum'],
            'viewerRole' => $project['myRole']['enum'],
            'participantStatus' => $schemas['ProjectParticipant']['properties']['status']['enum'],
            'contributionType' => $contribution['type']['enum'],
            'contributionStatus' => $contribution['status']['enum'],
            'contributionValueSource' => $contribution['valueSource']['enum'],
            'saleChannel' => $schemas['IndustryProjectSale']['properties']['channel']['enum'],
            'walletReadingStatus' => $schemas['ProjectSaleSuggestionList']['properties']['walletReadings']['items']['properties']['status']['enum'],
            'breakEvenUnknownReason' => $distribution['breakEvenUnknownReason']['enum'],
            'costPerUnitUnknownReason' => $distribution['costPerUnitUnknownReason']['enum'],
            'transfersUnavailableReason' => $schemas['IndustryProjectSettlement']['properties']['transfersUnavailableReason']['enum'],
            'contractUnreadableReason' => $schemas['IndustryProjectContractSuggestions']['properties']['unreadableCharacters']['items']['properties']['reason']['enum'],
            'surplusSource' => $schemas['ProjectSurplus']['properties']['lines']['items']['properties']['source']['enum'],
            'unclaimedStockMode' => $schemas['IndustryProjectUnclaimedStockAllocation']['properties']['mode']['enum'],
        ];
    }

    /**
     * @param array<string, mixed> $node
     *
     * @return list<string> paths of the arrays without a typed item and of the objects without properties
     */
    private function untypedPaths(array $node, string $path): array
    {
        $types = (array) ($node['type'] ?? []);
        $untyped = [];

        if (\in_array('array', $types, true)) {
            if (!isset($node['items']) || [] === $node['items']) {
                return [$path.'[]'];
            }
            $untyped = $this->untypedPaths($node['items'], $path.'[]');
        }
        if (\in_array('object', $types, true) && !isset($node['properties']) && !isset($node['additionalProperties'])) {
            return [$path.'{}'];
        }
        foreach ($node['properties'] ?? [] as $name => $property) {
            $untyped = [...$untyped, ...$this->untypedPaths($property, $path.'.'.$name)];
        }

        return $untyped;
    }

    /**
     * @param list<mixed> $values
     *
     * @return list<mixed>
     */
    private function withoutNull(array $values): array
    {
        return array_values(array_filter($values, static fn (mixed $value): bool => null !== $value));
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
