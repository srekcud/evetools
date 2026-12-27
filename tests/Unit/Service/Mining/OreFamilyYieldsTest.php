<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Mining;

use App\Entity\ReprocessingProfile;
use App\Enum\ReprocessingFailure;
use App\Enum\ReprocessingLocation;
use App\Service\Mining\OreFamilyYields;
use App\Service\Mining\ReprocessingYieldCalculator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(OreFamilyYields::class)]
#[Group('issue-1804')]
final class OreFamilyYieldsTest extends TestCase
{
    private const int SIMPLE_ORE_PROCESSING = 60_377;
    private const int COHERENT_ORE_PROCESSING = 60_378;
    private const int VARIEGATED_ORE_PROCESSING = 60_379;
    private const int COMPLEX_ORE_PROCESSING = 60_380;
    private const float YIELD_DELTA = 1e-9;

    public function testEachFamilyGetsTheYieldOfTheProfileForItsOwnSkillLevelAndAnUntrainedFamilyKeepsItsLowerYield(): void
    {
        $profile = (new ReprocessingProfile())
            ->setLocation(ReprocessingLocation::NpcStation)
            ->setImplantPercent(0)
            ->setReprocessingLevel(5)
            ->setReprocessingEfficiencyLevel(4)
            ->setOreProcessingLevels([self::SIMPLE_ORE_PROCESSING => 5, self::COHERENT_ORE_PROCESSING => 2, self::COMPLEX_ORE_PROCESSING => 0]);

        $yields = $this->oreFamilyYields()->forProfile($profile);

        self::assertEqualsWithDelta(
            [self::SIMPLE_ORE_PROCESSING => 0.6831, self::COHERENT_ORE_PROCESSING => 0.64584, self::COMPLEX_ORE_PROCESSING => 0.621],
            $yields,
            self::YIELD_DELTA,
        );
        self::assertArrayNotHasKey(self::VARIEGATED_ORE_PROCESSING, $yields);
    }

    public function testAProfileWithoutComputableYieldGivesNoFamilyYield(): void
    {
        $profile = (new ReprocessingProfile())
            ->setLocation(ReprocessingLocation::NpcStation)
            ->setImplantPercent(0)
            ->setReprocessingLevel(null)
            ->setReprocessingEfficiencyLevel(null)
            ->setReprocessYield(null)
            ->setFailure(ReprocessingFailure::EsiError)
            ->setOreProcessingLevels([self::SIMPLE_ORE_PROCESSING => 5]);

        self::assertSame([], $this->oreFamilyYields()->forProfile($profile));
    }

    private function oreFamilyYields(): OreFamilyYields
    {
        return new OreFamilyYields(new ReprocessingYieldCalculator());
    }
}
