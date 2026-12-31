<?php

declare(strict_types=1);

namespace App\Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Service\ResetInterface;

final class WorkerMemoryResetTest extends TestCase
{
    private const string SOURCE_NAMESPACE = 'App\\';
    private const array UNSCANNED_DIRECTORIES = ['Entity', 'DependencyInjection', 'Migrations'];

    private const array REVIEWED_WITHOUT_RESET = [
        'App\\ApiResource\\Input\\Industry\\Project\\UpdateProjectInput' => 'denormalized for one request, never shared',
        'App\\Security\\AdminChecker' => 'read only after construction from the environment',
        'App\\Service\\ESI\\EsiClient' => 'error limit and pause windows are timestamped against the clock',
        'App\\Service\\ESI\\EsiErrorBudget' => 'last write is timestamped, the budget itself lives in the shared cache pool',
        'App\\Industry\\Infrastructure\\Sde\\SdeCacheUsage' => 'counters are flushed to APCu on kernel.terminate',
        'App\\Service\\Demo\\DemoIndustry' => 'console demo seed only',
        'App\\Service\\Sde\\SdeDogmaImporter' => 'console import only',
        'App\\Service\\Sde\\SdeReferenceImporter' => 'console import only',
        'App\\Service\\Sde\\SdeBlueprintImporter' => 'console import only',
        'App\\Service\\Sde\\SdePlanetaryImporter' => 'console import only',
        'App\\Service\\Sde\\SdeInventoryImporter' => 'console import only',
        'App\\Service\\Sde\\SdeMapImporter' => 'console import only',
        'App\\Service\\Sde\\SdeImportService' => 'console import only',
        'App\\Industry\\Application\\StructureChoiceMemory' => 'built with new for one selector, never shared',
        'App\\Industry\\Application\\StructureCostMemory' => 'built with new for one calculation, never shared',
        'App\\Industry\\Application\\SourcingValuation' => 'built with new for one valuation, never shared',
        'App\\Service\\Pve\\CorpProjectAccountedQuantities' => 'built with new for one read, never shared',
        'App\\Service\\Pve\\ScanReadFailures' => 'built with new for one scan, never shared',
        'App\\Service\\Industry\\Project\\AssetStations' => 'built with new for one read, never shared',
        'App\\Service\\Industry\\Project\\BlueprintStationNeeds' => 'built with new for one read, never shared',
        'App\\Service\\Industry\\Project\\Blueprint\\BlueprintStationLocator' => 'built with new for one read, never shared',
        'App\\Service\\Industry\\Project\\Haul\\HaulLegDraft' => 'built with new for one read, never shared',
        'App\\Service\\Planetary\\PlanetaryProductionCosting' => 'built with new for one read, never shared',
        'App\\Service\\Sync\\SyncRun' => 'built by SyncRunFactory for one sync run, never shared',
    ];

    /**
     * @param class-string $class
     */
    #[DataProvider('classesHoldingMutableState')]
    public function testAClassHoldingMutableStateIsResetBetweenRequestsOrReviewed(string $class): void
    {
        $implementsReset = is_subclass_of($class, ResetInterface::class);
        $reviewedReason = self::REVIEWED_WITHOUT_RESET[$class] ?? null;

        self::assertTrue(
            $implementsReset || null !== $reviewedReason,
            $class.' keeps state between calls: implement ResetInterface, or list it in REVIEWED_WITHOUT_RESET with the reason it is safe in a long-lived worker',
        );
        self::assertFalse(
            $implementsReset && null !== $reviewedReason,
            $class.' implements ResetInterface: remove it from REVIEWED_WITHOUT_RESET',
        );
    }

    /**
     * @param class-string<ResetInterface> $class
     */
    #[DataProvider('resettableClasses')]
    public function testResetGivesBackEveryMutablePropertyItsInitialValue(string $class): void
    {
        $reflection = new \ReflectionClass($class);
        $service = $reflection->newInstanceWithoutConstructor();
        $properties = self::mutableProperties($reflection);
        foreach ($properties as $property) {
            $property->setValue($service, self::dirtyValueFor($property));
        }

        $service->reset();

        foreach ($properties as $property) {
            self::assertSame(
                $property->getDefaultValue(),
                $property->getValue($service),
                $class.'::$'.$property->getName().' survives reset()',
            );
        }
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function classesHoldingMutableState(): iterable
    {
        foreach (self::applicationClasses() as $class) {
            if ([] !== self::mutableProperties(new \ReflectionClass($class))) {
                yield $class => [$class];
            }
        }
    }

    /**
     * @return iterable<string, array{class-string<ResetInterface>}>
     */
    public static function resettableClasses(): iterable
    {
        foreach (self::applicationClasses() as $class) {
            if (is_subclass_of($class, ResetInterface::class) && [] !== self::mutableProperties(new \ReflectionClass($class))) {
                yield $class => [$class];
            }
        }
    }

    /**
     * @return list<class-string>
     */
    private static function applicationClasses(): array
    {
        $sourceDirectory = dirname(__DIR__, 3).'/src';
        $classes = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($sourceDirectory, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ('php' !== $file->getExtension()) {
                continue;
            }
            $relativePath = substr($file->getPathname(), strlen($sourceDirectory) + 1);
            if (in_array(explode('/', $relativePath)[0], self::UNSCANNED_DIRECTORIES, true) || str_contains($relativePath, 'Industry/Domain/')) {
                continue;
            }
            $class = self::SOURCE_NAMESPACE.str_replace(['/', '.php'], ['\\', ''], $relativePath);
            if (!class_exists($class)) {
                continue;
            }
            $reflection = new \ReflectionClass($class);
            if ($reflection->isAbstract() || $reflection->isReadOnly() || $reflection->isEnum()) {
                continue;
            }
            $classes[] = $class;
        }
        sort($classes);

        return $classes;
    }

    /**
     * @return list<\ReflectionProperty>
     */
    private static function mutableProperties(\ReflectionClass $class): array
    {
        return array_values(array_filter(
            $class->getProperties(),
            static fn (\ReflectionProperty $property): bool => !$property->isStatic()
                && !$property->isReadOnly()
                && !$property->isPublic()
                && !$property->isPromoted()
                && $property->hasDefaultValue()
                && $property->getDeclaringClass()->getName() === $class->getName(),
        ));
    }

    private static function dirtyValueFor(\ReflectionProperty $property): mixed
    {
        $type = $property->getType();
        $typeName = $type instanceof \ReflectionNamedType ? $type->getName() : 'mixed';

        return match ($typeName) {
            'array' => ['dirty' => 1],
            'int' => 7,
            'float' => 7.5,
            'bool' => !$property->getDefaultValue(),
            'string' => 'dirty',
            default => throw new \LogicException('No dirty value for '.$property->getDeclaringClass()->getName().'::$'.$property->getName()),
        };
    }
}
