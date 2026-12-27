<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Processor\Mining;

use App\Enum\ReprocessingLocation;
use App\Exception\EsiApiException;
use App\Service\Mining\ReprocessingProfileRecalculator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReprocessingProfileRecalculator::class)]
#[Group('issue-1804')]
final class ReprocessingProfileRecalculatorOreProcessingLevelsTest extends TestCase
{
    use ReprocessingProfileHarness;

    protected function setUp(): void
    {
        $this->setUpReprocessingProfileHarness();
    }

    public function testARecalculationStoresTheLevelOfEveryOreFamilySkillWithAnExplicitZeroForAnUntrainedOne(): void
    {
        $profile = $this->storeProfile($this->userA, $this->pilotTwo, self::COHERENT_ORE_PROCESSING, ReprocessingLocation::NpcStation, null, null, 0, null, null, null);
        $profile->setOreProcessingLevels([self::SIMPLE_ORE_PROCESSING => 1, self::MINING => 4]);

        $this->recalculator()->recalculate($profile);

        $levels = $profile->getOreProcessingLevels();
        self::assertNotNull($levels);
        ksort($levels);
        self::assertSame([self::ICE_PROCESSING => 0, self::SIMPLE_ORE_PROCESSING => 5, self::COHERENT_ORE_PROCESSING => 2], $levels);
        self::assertSame(2, $profile->getOreProcessingLevel());
    }

    public function testAFailedRecalculationResetsTheOreFamilyLevelsToNull(): void
    {
        $profile = $this->storeProfile($this->userA, $this->pilotOne, self::SIMPLE_ORE_PROCESSING, ReprocessingLocation::NpcStation, null, null, 0, [5, 5, 5], 0.72358, null);
        $profile->setOreProcessingLevels([self::SIMPLE_ORE_PROCESSING => 5, self::COHERENT_ORE_PROCESSING => 3]);
        $this->esiFailuresByEndpoint[self::PILOT_ONE_SKILLS_ENDPOINT] = EsiApiException::fromResponse(502, 'Bad Gateway', self::PILOT_ONE_SKILLS_ENDPOINT);

        $this->recalculator()->recalculate($profile);

        self::assertNull($profile->getOreProcessingLevels());
    }

    private function recalculator(): ReprocessingProfileRecalculator
    {
        return self::autowiredForReprocessing(ReprocessingProfileRecalculator::class, $this->boundaries());
    }
}
