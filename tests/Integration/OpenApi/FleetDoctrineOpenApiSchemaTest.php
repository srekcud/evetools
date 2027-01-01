<?php

declare(strict_types=1);

namespace App\Tests\Integration\OpenApi;

use App\Industry\Domain\FleetDoctrine\FlyingVerdict;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

#[Group('issue-2219')]
final class FleetDoctrineOpenApiSchemaTest extends KernelTestCase
{
    private static ?array $schemas = null;

    public function testThePilotVerdictEnumIsTheFlyingVerdictOfTheDomain(): void
    {
        $pilot = $this->schemas()['FleetDoctrine']['properties']['fits']['items']['properties']['pilots']['items'];

        self::assertSame(array_column(FlyingVerdict::cases(), 'value'), $pilot['properties']['verdict']['enum']);
    }

    public function testTheCountByVerdictOfTheFitsHasOnePropertyPerVerdictInTheDetailAndInTheSummary(): void
    {
        $schemas = $this->schemas();
        $verdicts = array_column(FlyingVerdict::cases(), 'value');

        $detailCount = $schemas['FleetDoctrine']['properties']['fits']['items']['properties']['countByVerdict'];
        $summaryCount = $schemas['FleetDoctrineSummary']['properties']['fits']['items']['properties']['countByVerdict'];

        self::assertSame([$verdicts, $verdicts], [array_keys($detailCount['properties']), array_keys($summaryCount['properties'])]);
        self::assertSame([$verdicts, $verdicts], [$detailCount['required'], $summaryCount['required']]);
    }

    public function testAGapDocumentsAHeldLevelThatCanBeNullAndASkillNameThatCanBeNull(): void
    {
        $pilot = $this->schemas()['FleetDoctrine']['properties']['fits']['items']['properties']['pilots']['items'];
        $gap = $pilot['properties']['gaps']['items'];

        self::assertSame(['integer', 'null'], $gap['properties']['heldLevel']['type']);
        self::assertSame(['string', 'null'], $gap['properties']['skillName']['type']);
        self::assertSame(['skillId', 'skillName', 'requiredLevel', 'heldLevel'], $gap['required']);
    }

    public function testTheDetailDocumentsTheNamesTheFitCouldNotResolve(): void
    {
        $fit = $this->schemas()['FleetDoctrine']['properties']['fits']['items'];

        self::assertSame('array', $fit['properties']['unresolvedNames']['type']);
        self::assertSame('string', $fit['properties']['unresolvedNames']['items']['type']);
        self::assertContains('unresolvedNames', $fit['required']);
    }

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
