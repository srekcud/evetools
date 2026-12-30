<?php

declare(strict_types=1);

namespace App\Tests\Integration\OpenApi;

use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use App\ApiResource\Industry\AvailableJobResource;
use App\ApiResource\Industry\Project\LineRentalRatesResource;
use App\ApiResource\Industry\Project\LineRentalSuggestionResource;
use App\ApiResource\Industry\Project\PlacedActionResource;
use App\ApiResource\Industry\Project\ProjectBomLineMarkResource;
use App\ApiResource\Industry\Project\ProjectBomLineSourcingMarketResource;
use App\ApiResource\Industry\Project\ProjectContainerReadingResource;
use App\ApiResource\Industry\Project\ProjectContainerStationResource;
use App\ApiResource\Industry\Project\ProjectContainerVerificationResource;
use App\ApiResource\Industry\Project\ProjectIntermediateStockProposalResource;
use App\ApiResource\Industry\Project\ProjectJobsSyncResource;
use App\ApiResource\Industry\Project\ProjectLineBlueprintCandidateResource;
use App\ApiResource\Industry\Project\ProjectLineBlueprintResource;
use App\ApiResource\Industry\Project\ProjectLineReservationResource;
use App\ApiResource\Industry\Project\ProjectMineralPlanChoiceResource;
use App\ApiResource\Industry\Project\ProjectOverviewResource;
use App\ApiResource\Industry\Project\ProjectSetupResource;
use App\ApiResource\Industry\Project\ProjectStationAccessResource;
use App\ApiResource\Industry\Project\ProjectStationTransferResource;
use App\ApiResource\Industry\Project\ProjectStructureAccessRefreshResource;
use App\ApiResource\Industry\Project\ProjectT2BlueprintCopyProposalResource;
use App\ApiResource\Industry\Project\ProjectT2BlueprintsToProvideResource;
use App\ApiResource\Industry\Project\ProjectWalletRefreshResource;
use App\ApiResource\Industry\ProjectPurchaseResource;
use App\ApiResource\Industry\PurchaseSuggestionListResource;
use App\ApiResource\Industry\UnassignedJobResource;
use App\Enum\BomLineMarkState;
use App\Enum\MineralPlan;
use App\Enum\ParticipantRole;
use App\Enum\PlanStatus;
use App\Enum\SourcingMarket;
use App\Enum\TransferCarrierKind;
use App\Industry\Domain\LineRentalCategory;
use App\Service\Industry\Project\Action\ActionPlace;
use App\Service\Industry\Project\Action\PlacedActionCode;
use App\Service\Industry\Project\Blueprint\LineBlueprintPosition;
use App\Service\Industry\Project\IntermediateStockProposal;
use App\Service\Industry\Project\LineRentalUnknownReason;
use App\Service\Industry\Project\Overview\ProjectFlow;
use App\Service\Industry\Project\ProjectContainerReading;
use App\Service\Industry\Project\T2BlueprintCopyProposal;
use App\Service\Industry\Project\Transfer\StationTransferLineState;
use App\Service\Industry\Project\Transfer\StationTransferState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

#[Group('issue-1984')]
final class ProjectOperationOpenApiSchemaTest extends KernelTestCase
{
    private const array SCHEMA_NAMES = [
        'ProjectContainerReading', 'ProjectContainerStation', 'ProjectContainerVerification', 'ProjectIntermediateStockProposal',
        'ProjectT2BlueprintCopyProposal', 'ProjectT2BlueprintsToProvide', 'PlacedAction', 'ProjectLineBlueprint',
        'ProjectLineBlueprintCandidate', 'ProjectLineReservation', 'ProjectStationTransfer', 'ProjectStationAccess',
        'ProjectStructureAccessRefresh', 'ProjectJobsSync', 'IndustryProjectOverview', 'ProjectSetup', 'LineRentalRates',
        'LineRentalSuggestion', 'ProjectWalletRefresh', 'ProjectBomLineMark', 'ProjectBomLineSourcingMarket',
        'ProjectMineralPlanChoice', 'ProjectPurchase', 'PurchaseSuggestionList', 'AvailableJob', 'UnassignedJob',
    ];

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $schemas = null;

    /** @return iterable<string, array{string}> */
    public static function operationSchemas(): iterable
    {
        foreach (self::SCHEMA_NAMES as $name) {
            yield $name => [$name];
        }
    }

    /** @return iterable<string, array{class-string}> */
    public static function operationResources(): iterable
    {
        foreach ([
            ProjectContainerReadingResource::class, ProjectContainerStationResource::class, ProjectContainerVerificationResource::class,
            ProjectIntermediateStockProposalResource::class, ProjectT2BlueprintCopyProposalResource::class, ProjectT2BlueprintsToProvideResource::class,
            PlacedActionResource::class, ProjectLineBlueprintResource::class, ProjectLineBlueprintCandidateResource::class,
            ProjectLineReservationResource::class, ProjectStationTransferResource::class, ProjectStationAccessResource::class,
            ProjectStructureAccessRefreshResource::class, ProjectJobsSyncResource::class, ProjectOverviewResource::class,
            ProjectSetupResource::class, LineRentalRatesResource::class, LineRentalSuggestionResource::class,
            ProjectWalletRefreshResource::class, ProjectBomLineMarkResource::class, ProjectBomLineSourcingMarketResource::class,
            ProjectMineralPlanChoiceResource::class, ProjectPurchaseResource::class, PurchaseSuggestionListResource::class,
            AvailableJobResource::class, UnassignedJobResource::class,
        ] as $resourceClass) {
            yield $resourceClass => [$resourceClass];
        }
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function enumsOfThePhpDomain(): iterable
    {
        yield 'intermediate stock state' => ['intermediateStockState', [
            IntermediateStockProposal::STATE_READY, IntermediateStockProposal::STATE_NOT_SOLO, IntermediateStockProposal::STATE_ASSETS_UNKNOWN,
        ]];
        yield 't2 copy state' => ['t2CopyState', [
            T2BlueprintCopyProposal::STATE_READY, T2BlueprintCopyProposal::STATE_NOT_SOLO,
            T2BlueprintCopyProposal::STATE_ASSETS_UNKNOWN, T2BlueprintCopyProposal::STATE_INVENTION_EXCLUDED,
        ]];
        yield 'placed action code' => ['placedActionCode', array_column(PlacedActionCode::cases(), 'value')];
        yield 'placed action place kind' => ['placedActionPlaceKind', [ActionPlace::KIND_STATION, ActionPlace::KIND_ANYWHERE, ActionPlace::KIND_UNKNOWN]];
        yield 'line blueprint place kind' => ['lineBlueprintPlaceKind', [ActionPlace::KIND_STATION, ActionPlace::KIND_ANYWHERE, ActionPlace::KIND_UNKNOWN]];
        yield 'line blueprint state' => ['lineBlueprintState', [LineBlueprintPosition::HERE, LineBlueprintPosition::ELSEWHERE, LineBlueprintPosition::UNKNOWN]];
        yield 'candidate state' => ['lineBlueprintCandidateState', [LineBlueprintPosition::HERE, LineBlueprintPosition::ELSEWHERE, LineBlueprintPosition::UNKNOWN]];
        yield 'transfer carrier kind' => ['transferCarrierKind', array_column(TransferCarrierKind::cases(), 'value')];
        yield 'transfer state' => ['transferState', array_column(StationTransferState::cases(), 'value')];
        yield 'transfer departure source' => ['transferDepartureSource', [StationTransferLineState::SOURCE_ASSETS, StationTransferLineState::SOURCE_DECLARED]];
        yield 'transfer arrival source' => ['transferArrivalSource', [
            StationTransferLineState::SOURCE_ASSETS, StationTransferLineState::SOURCE_DECLARED, StationTransferLineState::SOURCE_PENDING,
        ]];
        yield 'container verification status' => ['containerVerificationStatus', [
            'verified', 'partial', 'missing', 'container_not_found', 'container_in_hidden_division', 'corporation_assets_stale', 'unknown',
        ]];
        yield 'container reading status' => ['containerReadingStatus', [ProjectContainerReading::STATUS_KNOWN, ProjectContainerReading::STATUS_UNKNOWN]];
        yield 'line rental category' => ['lineRentalCategory', array_column(LineRentalCategory::cases(), 'value')];
        yield 'line rental unknown reason' => ['lineRentalUnknownReason', array_column(LineRentalUnknownReason::cases(), 'value')];
        yield 'overview role' => ['overviewRole', array_column(ParticipantRole::cases(), 'value')];
        yield 'overview team role' => ['overviewTeamRole', array_column(ParticipantRole::cases(), 'value')];
        yield 'overview flow reason' => ['overviewFlowReason', [ProjectFlow::REASON_NOT_STARTED, ProjectFlow::REASON_COMPLETED]];
        yield 'setup plan status' => ['setupPlanStatus', array_column(PlanStatus::cases(), 'value')];
        yield 'bom line mark state' => ['bomLineMarkState', array_column(BomLineMarkState::cases(), 'value')];
        yield 'sourcing market' => ['sourcingMarket', array_column(SourcingMarket::cases(), 'value')];
        yield 'mineral plan' => ['mineralPlan', array_column(MineralPlan::cases(), 'value')];
    }

    #[DataProvider('operationSchemas')]
    public function testEveryPropertyOfTheSchemaIsDeclaredRequired(string $schemaName): void
    {
        $schema = $this->schemas()[$schemaName];

        $required = $schema['required'] ?? [];
        $properties = array_keys($schema['properties']);
        sort($required);
        sort($properties);

        self::assertSame($properties, $required);
    }

    #[DataProvider('operationSchemas')]
    public function testNoArrayOrObjectPropertyOfTheSchemaIsLeftUntyped(string $schemaName): void
    {
        self::assertSame([], $this->untypedPaths($this->schemas()[$schemaName], ''));
    }

    /** @param class-string $resourceClass */
    #[DataProvider('operationResources')]
    public function testTheResourceSerialisesItsNullPropertiesSoThatItsRequiredPropertiesAreAlwaysPresent(string $resourceClass): void
    {
        $metadata = self::getContainer()->get(ResourceMetadataCollectionFactoryInterface::class)->create($resourceClass);

        foreach ($metadata as $resource) {
            self::assertFalse($resource->getNormalizationContext()['skip_null_values'] ?? true);
        }
    }

    /** @param list<string> $cases */
    #[DataProvider('enumsOfThePhpDomain')]
    public function testTheSchemaEnumsMatchTheValuesOfThePhpDomain(string $enumKey, array $cases): void
    {
        $documented = $this->withoutNull($this->documentedEnums()[$enumKey]);
        sort($documented);
        sort($cases);

        self::assertSame($cases, $documented);
    }

    public function testTheNullableEnumsListNullAmongTheirValues(): void
    {
        $schemas = $this->schemas();

        self::assertContains(null, $schemas['PlacedAction']['properties']['access']['enum']);
        self::assertContains(null, $schemas['IndustryProjectOverview']['properties']['flowReason']['enum']);
        self::assertContains(null, $schemas['LineRentalSuggestion']['properties']['category']['enum']);
        self::assertContains(null, $schemas['LineRentalSuggestion']['properties']['unknownReason']['enum']);
        self::assertSame(['bpc', 'bpo', null], $schemas['ProjectLineBlueprint']['properties']['kind']['enum']);
        self::assertSame($schemas['ProjectLineBlueprint']['properties']['kind'], $schemas['ProjectLineBlueprintCandidate']['properties']['kind']);
    }

    public function testThePlacedActionAndTheLineBlueprintDocumentTheSamePlaceShape(): void
    {
        $schemas = $this->schemas();
        $place = $schemas['PlacedAction']['properties']['place'];

        self::assertSame(['kind', 'locationId', 'name', 'solarSystemId', 'solarSystemName', 'unknownReason'], $place['required']);
        self::assertSame($place, $schemas['ProjectLineBlueprint']['properties']['stepPlace']);
        self::assertSame(['locationId', 'name', 'solarSystemName'], $schemas['ProjectLineBlueprint']['properties']['blueprintPlace']['required']);
    }

    public function testTheLineBlueprintAndItsCandidateDocumentTheTransferToMake(): void
    {
        $schemas = $this->schemas();
        $transfer = $schemas['ProjectLineBlueprint']['properties']['transferToMake'];

        self::assertSame(['object', 'null'], $transfer['type']);
        $required = $transfer['required'];
        sort($required);
        self::assertSame(['from', 'itemId', 'quantity', 'to', 'typeId', 'typeName'], $required);
        self::assertSame($transfer, $schemas['ProjectLineBlueprintCandidate']['properties']['transferToMake']);
    }

    public function testTheStockProposalsDocumentTheirLines(): void
    {
        $schemas = $this->schemas();
        $intermediate = $schemas['ProjectIntermediateStockProposal']['properties'];
        $copies = $schemas['ProjectT2BlueprintCopyProposal']['properties'];
        $toProvide = $schemas['ProjectT2BlueprintsToProvide']['properties'];

        self::assertSame(['string', 'null'], $intermediate['unknownReason']['type']);
        self::assertContains('stockByStation', $intermediate['lines']['items']['required']);
        self::assertSame(['locationId', 'locationName', 'systemName', 'quantity', 'onSite'], $intermediate['lines']['items']['properties']['stockByStation']['items']['required']);
        self::assertContains('declaredRuns', $copies['lines']['items']['required']);
        self::assertSame(['productTypeId', 'typeName', 'runs'], $toProvide['lines']['items']['required']);
    }

    public function testTheTransferDocumentsItsPlacesCarrierAndLines(): void
    {
        $properties = $this->schemas()['ProjectStationTransfer']['properties'];

        self::assertSame(['solarSystemId', 'solarSystemName', 'locationId', 'stationName'], $properties['from']['required']);
        self::assertSame($properties['from'], $properties['to']);
        self::assertSame(['kind', 'characterId', 'contractId'], $properties['carrier']['required']);
        self::assertSame(['string', 'null'], $properties['declaredBy']['type']);
        self::assertContains('arrivalSource', $properties['lines']['items']['required']);
    }

    public function testTheContainerVerificationDocumentsItsStationsAndMissingNames(): void
    {
        $properties = $this->schemas()['ProjectContainerVerification']['properties'];

        self::assertSame(['array', 'null'], $properties['stockStations']['type']);
        self::assertSame(['locationId', 'stationName', 'quantity'], $properties['stockStations']['items']['required']);
        self::assertSame('string', $properties['missingContainerNames']['items']['type']);
        self::assertSame('string', $properties['unknownLineNames']['items']['type']);
    }

    public function testTheContainerReadingDocumentsItsItems(): void
    {
        $items = $this->schemas()['ProjectContainerReading']['properties']['items'];

        self::assertSame(['array', 'null'], $items['type']);
        self::assertSame(['typeId', 'typeName', 'quantity'], $items['items']['required']);
    }

    public function testTheOverviewDocumentsItsTeamFlowAndAwaitedMembers(): void
    {
        $properties = $this->schemas()['IndustryProjectOverview']['properties'];

        self::assertSame(['name', 'role'], $properties['team']['items']['required']);
        self::assertSame(['object', 'null'], $properties['flow']['type']);
        self::assertSame(['toBring', 'onSite', 'inProduction', 'out', 'done'], $properties['flow']['required']);
        self::assertSame(['name', 'mine', 'count'], $properties['awaited']['items']['required']);
    }

    public function testThePurchaseSuggestionListDocumentsItsSuggestionsAndWalletReadings(): void
    {
        $properties = $this->schemas()['PurchaseSuggestionList']['properties'];

        self::assertContains('remainingQuantity', $properties['suggestions']['items']['required']);
        self::assertSame(['string', 'null'], $properties['suggestions']['items']['properties']['typeName']['type']);
        self::assertSame(['characterName', 'status', 'readAt', 'nextReadAt'], $properties['walletReadings']['items']['required']);
    }

    public function testTheLineRentalRatesAreDocumentedAsAMapOfNumbers(): void
    {
        $rates = $this->schemas()['LineRentalRates']['properties']['rates'];

        self::assertSame('object', $rates['type']);
        self::assertSame(['type' => 'number'], $rates['additionalProperties']);
    }

    public function testTheUnassignedJobDocumentsItsCandidatesAndSignals(): void
    {
        $candidates = $this->schemas()['UnassignedJob']['properties']['candidates'];

        self::assertContains('signals', $candidates['items']['required']);
        self::assertSame('string', $candidates['items']['properties']['signals']['items']['type']);
    }

    public function testTheAvailableJobDocumentsItsLinkableLines(): void
    {
        self::assertSame('string', $this->schemas()['AvailableJob']['properties']['linkableBomLineIds']['items']['type']);
    }

    public function testTheStructureListImportInputDocumentsItsEntries(): void
    {
        $entries = $this->schemas()['IndustryStructureListImport.ImportStructureListInput']['properties']['entries'];

        self::assertSame('object', $entries['items']['type']);
        self::assertContains('name', $entries['items']['required']);
        self::assertContains('rigs', $entries['items']['required']);
    }

    public function testTheWalletSalesInputDocumentsItsTransactions(): void
    {
        $transactions = $this->schemas()['IndustryProjectSale.RecordSalesFromWalletTransactionsInput']['properties']['transactions'];

        self::assertSame('object', $transactions['items']['type']);
        self::assertSame(['transactionId'], $transactions['items']['required']);
        self::assertSame(['integer', 'null'], $transactions['items']['properties']['quantity']['type']);
    }

    public function testTheStationTransferInputDocumentsItsLinesAndPlaces(): void
    {
        $properties = $this->schemas()['ProjectStationTransfer.DeclareStationTransferInput']['properties'];

        self::assertSame(['typeId', 'quantity'], $properties['lines']['items']['required']);
        self::assertSame('integer', $properties['fromSolarSystemId']['type']);
        self::assertSame(['integer', 'null'], $properties['fromLocationId']['type']);
        self::assertSame(['integer', 'null'], $properties['carrierCharacterId']['type']);
    }

    /** @return array<string, list<mixed>> */
    private function documentedEnums(): array
    {
        $schemas = $this->schemas();
        $transferLine = $schemas['ProjectStationTransfer']['properties']['lines']['items']['properties'];

        return [
            'intermediateStockState' => $schemas['ProjectIntermediateStockProposal']['properties']['state']['enum'],
            't2CopyState' => $schemas['ProjectT2BlueprintCopyProposal']['properties']['state']['enum'],
            'placedActionCode' => $schemas['PlacedAction']['properties']['code']['enum'],
            'placedActionPlaceKind' => $schemas['PlacedAction']['properties']['place']['properties']['kind']['enum'],
            'lineBlueprintPlaceKind' => $schemas['ProjectLineBlueprint']['properties']['stepPlace']['properties']['kind']['enum'],
            'lineBlueprintState' => $schemas['ProjectLineBlueprint']['properties']['state']['enum'],
            'lineBlueprintCandidateState' => $schemas['ProjectLineBlueprintCandidate']['properties']['state']['enum'],
            'transferCarrierKind' => $schemas['ProjectStationTransfer']['properties']['carrier']['properties']['kind']['enum'],
            'transferState' => $schemas['ProjectStationTransfer']['properties']['state']['enum'],
            'transferDepartureSource' => $transferLine['departureSource']['enum'],
            'transferArrivalSource' => $transferLine['arrivalSource']['enum'],
            'containerVerificationStatus' => $schemas['ProjectContainerVerification']['properties']['status']['enum'],
            'containerReadingStatus' => $schemas['ProjectContainerReading']['properties']['status']['enum'],
            'lineRentalCategory' => $schemas['LineRentalSuggestion']['properties']['category']['enum'],
            'lineRentalUnknownReason' => $schemas['LineRentalSuggestion']['properties']['unknownReason']['enum'],
            'overviewRole' => $schemas['IndustryProjectOverview']['properties']['myRole']['enum'],
            'overviewTeamRole' => $schemas['IndustryProjectOverview']['properties']['team']['items']['properties']['role']['enum'],
            'overviewFlowReason' => $schemas['IndustryProjectOverview']['properties']['flowReason']['enum'],
            'setupPlanStatus' => $schemas['ProjectSetup']['properties']['planStatus']['enum'],
            'bomLineMarkState' => $schemas['ProjectBomLineMark']['properties']['state']['enum'],
            'sourcingMarket' => $schemas['ProjectBomLineSourcingMarket']['properties']['market']['enum'],
            'mineralPlan' => $schemas['ProjectMineralPlanChoice']['properties']['plan']['enum'],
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
