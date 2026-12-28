<?php

declare(strict_types=1);

namespace App\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

class DeptracSkippedViolationsTest extends TestCase
{
    private const DEPTRAC_CONFIG = __DIR__.'/../../../deptrac.yaml';
    private const MAX_SKIPPED_VIOLATIONS = 16;
    private const STATE_NAMESPACE_PREFIX = 'App\\State\\';
    private const STATE_LAYER_PREFIXES = ['App\\State\\Provider\\', 'App\\State\\Processor\\'];

    public function testSkippedViolationsNeverExceedTheRatchet(): void
    {
        $this->assertLessThanOrEqual(
            self::MAX_SKIPPED_VIOLATIONS,
            count($this->skippedViolations()),
            'deptrac.yaml skips more violations than the ratchet allows: fix the dependency instead of skipping it.',
        );
    }

    public function testRatchetIsLoweredWhenSkippedViolationsAreRemoved(): void
    {
        $this->assertSame(
            self::MAX_SKIPPED_VIOLATIONS,
            count($this->skippedViolations()),
            'Skipped violations went down: lower MAX_SKIPPED_VIOLATIONS to the new count.',
        );
    }

    public function testNoSkippedViolationLinksTwoClassesOfTheStateLayers(): void
    {
        $stateToStateViolations = array_values(array_filter(
            $this->skippedViolations(),
            fn (array $violation): bool => $this->isInStateProviderOrProcessor($violation['class'])
                && str_starts_with($violation['dependency'], self::STATE_NAMESPACE_PREFIX),
        ));

        $this->assertSame([], $stateToStateViolations);
    }

    public function testSkippedViolationsListNoDuplicate(): void
    {
        $identifiers = array_map(
            static fn (array $violation): string => $violation['class'].' -> '.$violation['dependency'],
            $this->skippedViolations(),
        );

        $this->assertSame(array_values(array_unique($identifiers)), $identifiers);
    }

    private function isInStateProviderOrProcessor(string $class): bool
    {
        foreach (self::STATE_LAYER_PREFIXES as $prefix) {
            if (str_starts_with($class, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array{class: string, dependency: string}>
     */
    private function skippedViolations(): array
    {
        $config = Yaml::parseFile(self::DEPTRAC_CONFIG);
        $this->assertIsArray($config);
        $skipped = $config['deptrac']['skip_violations'] ?? null;
        $this->assertIsArray($skipped, 'deptrac.yaml must declare skip_violations.');

        $violations = [];
        foreach ($skipped as $class => $dependencies) {
            foreach ($dependencies as $dependency) {
                $violations[] = ['class' => (string) $class, 'dependency' => (string) $dependency];
            }
        }

        return $violations;
    }
}
