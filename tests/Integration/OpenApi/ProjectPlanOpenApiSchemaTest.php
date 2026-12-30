<?php

declare(strict_types=1);

namespace App\Tests\Integration\OpenApi;

use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use App\ApiResource\Industry\MatchJobsResultResource;
use App\ApiResource\Industry\Project\ProjectBomLineResource;
use App\ApiResource\Industry\Project\ProjectCourierResource;
use App\ApiResource\Industry\Project\ProjectPlanningResource;
use App\ApiResource\Industry\Project\ProjectPlanReadsResource;
use App\ApiResource\Industry\Project\ProjectSourcingDecisionsResource;
use App\ApiResource\Industry\Project\ProjectStationQuantitiesResource;
use App\ApiResource\Industry\Project\ProjectTransportLegsResource;
use App\ApiResource\Industry\Project\ProjectWorkStationsResource;
use App\ApiResource\Industry\ProjectJobMatchResource;
use App\Enum\LineMatchFailureReason;
use App\Enum\StructureAccessStatus;
use App\Industry\Application\SourcingChoice;
use App\Industry\Application\WorkTransportKind;
use App\Industry\Application\WorkType;
use App\Service\Industry\Project\ContainerStockState;
use App\Service\Industry\Project\Courier\CourierContractState;
use App\Service\Industry\Project\Courier\CourierQuoteCalculator;
use App\Service\Industry\Project\Haul\HaulLineSource;
use App\Service\Industry\Project\Haul\HaulLineState;
use App\Service\Industry\Project\PlanningUnscheduled;
use App\Service\Industry\Project\PlanningWait;
use App\Service\Industry\Project\ProjectWorkStationLock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

#[Group('issue-1984')]
final class ProjectPlanOpenApiSchemaTest extends KernelTestCase
{
    private const array SCHEMA_NAMES = [
        'ProjectBomLine', 'ProjectJobMatch', 'MatchJobsResult', 'ProjectCourier', 'ProjectPlanning', 'ProjectSourcingDecisions',
        'ProjectWorkStations', 'ProjectPlanReads', 'ProjectStationQuantities', 'ProjectTransportLegs',
    ];

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $schemas = null;

    /** @return iterable<string, array{string}> */
    public static function planSchemas(): iterable
    {
        foreach (self::SCHEMA_NAMES as $name) {
            yield $name => [$name];
        }
    }

    /** @return iterable<string, array{class-string}> */
    public static function planResources(): iterable
    {
        foreach ([
            ProjectBomLineResource::class, ProjectJobMatchResource::class, MatchJobsResultResource::class, ProjectCourierResource::class,
            ProjectPlanningResource::class, ProjectSourcingDecisionsResource::class, ProjectWorkStationsResource::class,
            ProjectPlanReadsResource::class, ProjectStationQuantitiesResource::class, ProjectTransportLegsResource::class,
        ] as $resourceClass) {
            yield $resourceClass => [$resourceClass];
        }
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function enumsOfThePhpDomain(): iterable
    {
        yield 'container stock state' => ['containerStockState', array_column(ContainerStockState::cases(), 'value')];
        yield 'work type' => ['workType', array_column(WorkType::cases(), 'value')];
        yield 'work station lock' => ['workStationLock', array_column(ProjectWorkStationLock::cases(), 'value')];
        yield 'work transport kind' => ['workTransportKind', array_column(WorkTransportKind::cases(), 'value')];
        yield 'sourcing choice' => ['sourcingChoice', array_column(SourcingChoice::cases(), 'value')];
        yield 'sourcing recommended' => ['sourcingRecommended', array_column(SourcingChoice::cases(), 'value')];
        yield 'courier transport state' => ['courierTransportState', array_column(CourierContractState::cases(), 'value')];
        yield 'courier quote status' => ['courierQuoteStatus', [
            CourierQuoteCalculator::STATUS_READY, CourierQuoteCalculator::STATUS_NO_PURCHASES, CourierQuoteCalculator::STATUS_VOLUME_UNKNOWN,
            CourierQuoteCalculator::STATUS_WORKSHOP_UNKNOWN, CourierQuoteCalculator::STATUS_ROUTE_UNKNOWN,
        ]];
        yield 'planning wait kind' => ['planningWaitKind', [PlanningWait::WAITING_JOB, PlanningWait::WAITING_MATERIALS, PlanningWait::UNKNOWN]];
        yield 'haul line state' => ['haulLineState', array_column(HaulLineState::cases(), 'value')];
        yield 'haul line source' => ['haulLineSource', array_column(HaulLineSource::cases(), 'value')];
        yield 'structure access status' => ['structureAccessStatus', array_column(StructureAccessStatus::cases(), 'value')];
        yield 'line match failure reason' => ['lineMatchFailureReason', array_column(LineMatchFailureReason::cases(), 'value')];
    }

    #[DataProvider('planSchemas')]
    public function testEveryPropertyOfTheSchemaIsDeclaredRequired(string $schemaName): void
    {
        $schema = $this->schemas()[$schemaName];

        $required = $schema['required'] ?? [];
        $properties = array_keys($schema['properties']);
        sort($required);
        sort($properties);

        self::assertSame($properties, $required);
    }

    #[DataProvider('planSchemas')]
    public function testNoArrayOrObjectPropertyOfTheSchemaIsLeftUntyped(string $schemaName): void
    {
        self::assertSame([], $this->untypedPaths($this->schemas()[$schemaName], ''));
    }

    /** @param class-string $resourceClass */
    #[DataProvider('planResources')]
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

    public function testThePlanReadsDocumentItsFourPartsAndTheErrorsOfTheSetupParts(): void
    {
        $properties = $this->schemas()['ProjectPlanReads']['properties'];

        self::assertSame(['object', 'null'], $properties['workStations']['type']);
        self::assertSame(['object', 'null'], $properties['sourcingDecisions']['type']);
        self::assertSame(['array', 'null'], $properties['stationQuantities']['type']);
        self::assertSame(['object', 'null'], $properties['transportLegs']['type']);
        self::assertSame(['workStations', 'sourcingDecisions'], array_keys($properties['errors']['properties']));
        self::assertSame($this->schemas()['ProjectWorkStations']['required'], $properties['workStations']['required']);
        self::assertSame($this->schemas()['ProjectSourcingDecisions']['required'], $properties['sourcingDecisions']['required']);
        self::assertSame($this->schemas()['ProjectTransportLegs']['required'], $properties['transportLegs']['required']);
    }

    public function testTheBomLineDocumentsItsJobMatchesPurchasesReservationsAndPendingContributions(): void
    {
        $properties = $this->schemas()['ProjectBomLine']['properties'];

        self::assertSame($this->schemas()['ProjectJobMatch']['required'], $properties['jobMatches']['items']['required']);
        self::assertContains('buyerName', $properties['purchases']['items']['required']);
        self::assertContains('expiresAt', $properties['reservations']['items']['required']);
        self::assertSame(['participantId', 'characterName', 'quantity', 'isMine'], $properties['pendingContributions']['items']['required']);
        self::assertSame(['object', 'null'], $properties['inventionConfidence']['type']);
        self::assertSame(['object', 'null'], $properties['estimatedPriceSource']['type']);
        self::assertSame(['blueprint', 'component', 'final', null], $properties['jobGroup']['enum']);
    }

    public function testTheSourcingDecisionRowDocumentsItsOptionsByChoiceWithoutRequiringTheBuildOption(): void
    {
        $options = $this->schemas()['ProjectSourcingDecisions']['properties']['rows']['items']['properties']['options'];

        self::assertSame(['build', 'jita', 'structure'], array_keys($options['properties']));
        self::assertArrayNotHasKey('required', $options);
        self::assertContains('missingData', $options['properties']['jita']['required']);
    }

    public function testThePlanningDocumentsTheJobsOfEachCharacterLaneAndTheUnscheduledLines(): void
    {
        $properties = $this->schemas()['ProjectPlanning']['properties'];

        self::assertContains('wait', $properties['jobs']['items']['required']);
        self::assertSame(['manufacturing', 'reaction', 'science'], $properties['characters']['items']['properties']['slots']['required']);
        self::assertSame(['industry', 'advancedIndustry', 'reactions'], $properties['characters']['items']['properties']['skills']['required']);
        self::assertSame($properties['jobs']['items']['required'], $properties['characters']['items']['properties']['jobs']['items']['required']);
        self::assertEqualsCanonicalizing(
            [PlanningUnscheduled::DURATION_UNKNOWN, PlanningUnscheduled::INVENTION_NOT_PLANNED, 'no_eligible_worker', 'dependency_unscheduled'],
            $properties['unscheduled']['items']['properties']['reason']['enum'],
        );
    }

    /** @return array<string, list<mixed>> */
    private function documentedEnums(): array
    {
        $schemas = $this->schemas();
        $workType = $schemas['ProjectWorkStations']['properties']['workTypes']['items']['properties'];
        $row = $schemas['ProjectSourcingDecisions']['properties']['rows']['items']['properties'];
        $courier = $schemas['ProjectCourier']['properties'];
        $planning = $schemas['ProjectPlanning']['properties'];
        $leg = $schemas['ProjectTransportLegs']['properties']['legs']['items']['properties'];

        return [
            'containerStockState' => $schemas['ProjectBomLine']['properties']['containerStockState']['enum'],
            'workType' => $workType['workType']['enum'],
            'workStationLock' => $workType['lockReason']['enum'],
            'workTransportKind' => $workType['rows']['items']['properties']['transportLegs']['items']['properties']['kind']['enum'],
            'sourcingChoice' => array_keys($row['options']['properties']),
            'sourcingRecommended' => $row['recommended']['enum'],
            'courierTransportState' => $courier['lines']['items']['properties']['transportState']['enum'],
            'courierQuoteStatus' => $courier['quoteStatus']['enum'],
            'planningWaitKind' => $planning['delayCause']['properties']['kind']['enum'],
            'haulLineState' => $leg['lines']['items']['properties']['state']['enum'],
            'haulLineSource' => $leg['lines']['items']['properties']['source']['enum'],
            'structureAccessStatus' => $leg['access']['enum'],
            'lineMatchFailureReason' => $schemas['MatchJobsResult']['properties']['failedLines']['items']['properties']['reason']['enum'],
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
