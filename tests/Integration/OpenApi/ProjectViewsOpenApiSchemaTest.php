<?php

declare(strict_types=1);

namespace App\Tests\Integration\OpenApi;

use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use App\ApiResource\Industry\Project\ProjectActivityResource;
use App\ApiResource\Industry\Project\ProjectChainResource;
use App\ApiResource\Industry\Project\ProjectCockpitResource;
use App\ApiResource\Industry\Project\ProjectInventionResource;
use App\ApiResource\Industry\Project\ProjectMaterialSourcingResource;
use App\ApiResource\Industry\Project\ProjectMineralPlanResource;
use App\ApiResource\Industry\Project\ProjectPurchasesToDeliverResource;
use App\ApiResource\Industry\Project\ProjectReactionStepsResource;
use App\ApiResource\Industry\Project\ProjectReferencesResource;
use App\ApiResource\Industry\Project\ProjectResearchResource;
use App\ApiResource\Industry\Project\ProjectSellOrdersResource;
use App\ApiResource\Industry\Project\ProjectStructureHealthResource;
use App\Enum\BomLineMarkState;
use App\Enum\ContributionType;
use App\Enum\MineralPlan;
use App\Enum\ProjectActivityKind;
use App\Enum\ProjectStatus;
use App\Industry\Application\OreMixUnavailableReason;
use App\Industry\Application\ResearchVerdict;
use App\Industry\Application\SourcingSide;
use App\Industry\Application\StructureHealthState;
use App\Industry\Application\StructureStock;
use App\Service\Industry\Project\ContainerStockState;
use App\Service\Industry\Project\InventorPlanningFallback;
use App\Service\Industry\Project\PurchaseDeliveryState;
use App\Service\Industry\Project\PurchaseOriginKind;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

#[Group('issue-1984')]
final class ProjectViewsOpenApiSchemaTest extends KernelTestCase
{
    private const array SCHEMA_NAMES = [
        'ProjectMaterialSourcing', 'ProjectMineralPlan', 'ProjectReactionSteps', 'ProjectChain', 'ProjectResearch',
        'ProjectInvention', 'ProjectStructureHealth', 'ProjectPurchasesToDeliver', 'ProjectActivity', 'ProjectReferences',
        'ProjectCockpit', 'ProjectSellOrders',
    ];

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $schemas = null;

    /** @return iterable<string, array{string}> */
    public static function projectViewSchemas(): iterable
    {
        foreach (self::SCHEMA_NAMES as $name) {
            yield $name => [$name];
        }
    }

    /** @return iterable<string, array{class-string}> */
    public static function projectViewResources(): iterable
    {
        foreach ([
            ProjectMaterialSourcingResource::class, ProjectMineralPlanResource::class, ProjectReactionStepsResource::class,
            ProjectChainResource::class, ProjectResearchResource::class, ProjectInventionResource::class,
            ProjectStructureHealthResource::class, ProjectPurchasesToDeliverResource::class, ProjectActivityResource::class,
            ProjectReferencesResource::class, ProjectCockpitResource::class, ProjectSellOrdersResource::class,
        ] as $resourceClass) {
            yield $resourceClass => [$resourceClass];
        }
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function enumsOfThePhpDomain(): iterable
    {
        yield 'sourcing side' => ['sourcingSide', array_column(SourcingSide::cases(), 'value')];
        yield 'structure stock' => ['structureStock', array_column(StructureStock::cases(), 'value')];
        yield 'mineral plan' => ['mineralPlan', array_column(MineralPlan::cases(), 'value')];
        yield 'research verdict' => ['researchVerdict', array_column(ResearchVerdict::cases(), 'value')];
        yield 'inventor planning fallback' => ['inventorPlanningFallback', array_column(InventorPlanningFallback::cases(), 'value')];
        yield 'structure health state' => ['structureHealthState', array_column(StructureHealthState::cases(), 'value')];
        yield 'container stock state' => ['containerStockState', array_column(ContainerStockState::cases(), 'value')];
        yield 'purchase origin kind' => ['purchaseOriginKind', array_column(PurchaseOriginKind::cases(), 'value')];
        yield 'purchase delivery state' => ['purchaseDeliveryState', array_column(PurchaseDeliveryState::cases(), 'value')];
        yield 'project activity kind' => ['projectActivityKind', array_column(ProjectActivityKind::cases(), 'value')];
        yield 'bom line mark state' => ['bomLineMarkState', array_column(BomLineMarkState::cases(), 'value')];
        yield 'contribution type' => ['contributionType', array_column(ContributionType::cases(), 'value')];
        yield 'project status' => ['projectStatus', array_column(ProjectStatus::cases(), 'value')];
    }

    #[DataProvider('projectViewSchemas')]
    public function testEveryPropertyOfTheSchemaIsDeclaredRequired(string $schemaName): void
    {
        $schema = $this->schemas()[$schemaName];

        $required = $schema['required'] ?? [];
        $properties = array_keys($schema['properties']);
        sort($required);
        sort($properties);

        self::assertSame($properties, $required);
    }

    #[DataProvider('projectViewSchemas')]
    public function testNoArrayOrObjectPropertyOfTheSchemaIsLeftUntyped(string $schemaName): void
    {
        self::assertSame([], $this->untypedPaths($this->schemas()[$schemaName], ''));
    }

    /** @param class-string $resourceClass */
    #[DataProvider('projectViewResources')]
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

    public function testTheMineralPlanDocumentsTheUnavailableReasonsOfTheOrePlannerAndOfTheReprocessingProfile(): void
    {
        $documented = $this->withoutNull($this->schemas()['ProjectMineralPlan']['properties']['unavailableReason']['enum']);
        $planner = array_values(array_diff(array_column(OreMixUnavailableReason::cases(), 'value'), [OreMixUnavailableReason::NoKnownYield->value]));

        self::assertSame([], array_diff($planner, $documented));
        self::assertSame(['profile_failed', 'profile_levels_unknown', 'profile_missing'], $this->sorted(array_diff($documented, $planner)));
        self::assertNotContains(OreMixUnavailableReason::NoKnownYield->value, $documented);
    }

    public function testTheMaterialSourcingRowDocumentsTheChosenMarketAndTheStructureStock(): void
    {
        $row = $this->schemas()['ProjectMaterialSourcing']['properties']['rows']['items'];

        self::assertContains('lineId', $row['required']);
        self::assertContains(null, $row['properties']['chosenMarket']['enum']);
        self::assertSame(['integer', 'null'], $row['properties']['structureAvailableQuantity']['type']);
        self::assertSame(['reason', 'typeId'], $row['properties']['missingData']['items']['required']);
        self::assertSame(['jitaWithImport', 'structure', 'structureDelivered', 'best', 'selected'], $this->schemas()['ProjectMaterialSourcing']['properties']['totals']['required']);
    }

    public function testTheChainNodeDocumentsItsJobsLocationsSuppliersAndSkillGaps(): void
    {
        $node = $this->schemas()['ProjectChain']['properties']['nodes']['items'];
        $job = $node['properties']['jobs']['items'];

        self::assertContains('locations', $job['required']);
        self::assertSame(['object', 'null'], $job['properties']['locations']['type']);
        self::assertSame(['inside', 'outside', 'unknown'], $job['properties']['locations']['properties']['output']['properties']['status']['enum']);
        self::assertSame(['participantId', 'characterName', 'type', 'quantity'], $node['properties']['suppliers']['items']['required']);
        self::assertSame(['skillId', 'skillName', 'requiredLevel', 'heldLevel'], $node['properties']['skillGaps']['items']['required']);
        self::assertSame(['blueprint', 'material', 'component', 'product', 'sale'], $node['properties']['stage']['enum']);
        self::assertNotContains('not_configured', $node['properties']['plannedStructure']['properties']['status']['enum']);
    }

    public function testTheReactionStepDocumentsItsInputs(): void
    {
        $step = $this->schemas()['ProjectReactionSteps']['properties']['steps']['items'];

        self::assertSame(['array', 'null'], $step['properties']['inputs']['type']);
        self::assertSame(['typeId', 'typeName', 'quantityPerRun', 'totalQuantity', 'isFuelBlock'], $step['properties']['inputs']['items']['required']);
    }

    public function testTheInventionProductDocumentsItsDatacoresAndDecryptorOptions(): void
    {
        $invention = $this->schemas()['ProjectInvention']['properties']['products']['items']['properties']['invention'];

        self::assertSame('object', $invention['type']);
        self::assertSame(['string', 'null'], $invention['properties']['datacores']['items']['type']);
        self::assertContains('costPerUnitDelta', $invention['properties']['options']['items']['required']);
        self::assertSame(['characterId', 'characterName'], $this->schemas()['ProjectInvention']['properties']['appliedInventor']['required']);
    }

    public function testTheActivityDocumentsItsEventsAndRunningJobs(): void
    {
        $properties = $this->schemas()['ProjectActivity']['properties'];

        self::assertSame(['id', 'kind', 'occurredAt', 'data'], $properties['events']['items']['required']);
        self::assertSame(['string', 'null'], $properties['runningJobs']['items']['properties']['endsAt']['type']);
        self::assertSame(['string', 'null'], $properties['runningJobs']['items']['properties']['characterName']['type']);
    }

    public function testTheCockpitDocumentsItsNextActionPriceAlertAndUndercutOrders(): void
    {
        $properties = $this->schemas()['ProjectCockpit']['properties'];

        self::assertContains('launch_job', $properties['nextAction']['properties']['code']['enum']);
        self::assertSame(['object', 'null'], $properties['priceAlert']['type']);
        self::assertSame(['first', 'undercut', 'unknown'], $properties['undercutOrders']['items']['properties']['state']['enum']);
        self::assertSame(['prepare', 'supply', 'produce', 'sell', 'close'], $properties['phases']['items']['properties']['key']['enum']);
    }

    /** @return array<string, list<string>> */
    private function documentedEnums(): array
    {
        $schemas = $this->schemas();
        $row = $schemas['ProjectMaterialSourcing']['properties']['rows']['items']['properties'];
        $node = $schemas['ProjectChain']['properties']['nodes']['items']['properties'];
        $product = $schemas['ProjectInvention']['properties']['products']['items']['properties'];

        return [
            'sourcingSide' => $row['side']['enum'],
            'structureStock' => $row['structureStock']['enum'],
            'mineralPlan' => $schemas['ProjectMineralPlan']['properties']['choice']['enum'],
            'researchVerdict' => $schemas['ProjectResearch']['properties']['rows']['items']['properties']['verdict']['enum'],
            'inventorPlanningFallback' => $product['planningFallback']['enum'],
            'structureHealthState' => $schemas['ProjectStructureHealth']['properties']['rows']['items']['properties']['state']['enum'],
            'containerStockState' => $schemas['ProjectPurchasesToDeliver']['properties']['stockState']['enum'],
            'purchaseOriginKind' => $schemas['ProjectPurchasesToDeliver']['properties']['rows']['items']['properties']['originKind']['enum'],
            'purchaseDeliveryState' => $schemas['ProjectPurchasesToDeliver']['properties']['rows']['items']['properties']['deliveryState']['enum'],
            'projectActivityKind' => $schemas['ProjectActivity']['properties']['events']['items']['properties']['kind']['enum'],
            'bomLineMarkState' => $node['mark']['properties']['state']['enum'],
            'contributionType' => $node['suppliers']['items']['properties']['type']['enum'],
            'projectStatus' => $schemas['ProjectCockpit']['properties']['status']['enum'],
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

    /**
     * @param array<mixed> $values
     *
     * @return list<mixed>
     */
    private function sorted(array $values): array
    {
        $values = array_values($values);
        sort($values);

        return $values;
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
