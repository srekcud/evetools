<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectContribution;
use App\Enum\ContributionType;
use App\Service\Industry\Project\ChargedContributionValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ChargedContributionValues::class)]
final class ChargedContributionValuesTest extends TestCase
{
    public function testDeclaringMoreThanTheRequirementChargesOnlyTheRequiredShareOfTheValue(): void
    {
        $line = $this->line(72);
        $declared = $this->contribution($line, ContributionType::Material, 300, 3_000_000.0);

        $charged = new ChargedContributionValues([$declared]);

        self::assertEqualsWithDelta(720_000.0, $charged->of($declared), 0.001);
    }

    public function testDeclaringExactlyTheRequirementChargesTheFullValue(): void
    {
        $line = $this->line(72);
        $declared = $this->contribution($line, ContributionType::Material, 72, 720_000.0);

        self::assertSame(720_000.0, (new ChargedContributionValues([$declared]))->of($declared));
    }

    public function testDeclaringLessThanTheRequirementChargesTheFullValue(): void
    {
        $line = $this->line(72);
        $declared = $this->contribution($line, ContributionType::Material, 40, 400_000.0);

        self::assertSame(400_000.0, (new ChargedContributionValues([$declared]))->of($declared));
    }

    public function testSeveralContributorsOnOneLineShareTheRequirementProRataToTheirQuantity(): void
    {
        $line = $this->line(100);
        $first = $this->contribution($line, ContributionType::Material, 150, 1_500_000.0);
        $second = $this->contribution($line, ContributionType::Material, 50, 500_000.0);

        $charged = new ChargedContributionValues([$first, $second]);

        self::assertEqualsWithDelta(750_000.0, $charged->of($first), 0.001);
        self::assertEqualsWithDelta(250_000.0, $charged->of($second), 0.001);
    }

    public function testTheTotalChargedOnALineEqualsTheRequirementAtTheMeanPrice(): void
    {
        $line = $this->line(100);
        $cheap = $this->contribution($line, ContributionType::Material, 100, 1_000_000.0);
        $expensive = $this->contribution($line, ContributionType::Material, 100, 3_000_000.0);

        $charged = new ChargedContributionValues([$cheap, $expensive]);

        self::assertEqualsWithDelta(2_000_000.0, $charged->of($cheap) + $charged->of($expensive), 0.001);
    }

    public function testAContributionOfAnotherLineDoesNotShareTheRequirement(): void
    {
        $firstLine = $this->line(100);
        $secondLine = $this->line(100);
        $overFirst = $this->contribution($firstLine, ContributionType::Material, 200, 2_000_000.0);
        $underSecond = $this->contribution($secondLine, ContributionType::Material, 60, 600_000.0);

        $charged = new ChargedContributionValues([$overFirst, $underSecond]);

        self::assertEqualsWithDelta(1_000_000.0, $charged->of($overFirst), 0.001);
        self::assertSame(600_000.0, $charged->of($underSecond));
    }

    public function testANonMaterialContributionIsAlwaysChargedInFull(): void
    {
        $line = $this->line(1);
        $install = $this->contribution($line, ContributionType::JobInstall, 5, 900_000.0);

        self::assertSame(900_000.0, (new ChargedContributionValues([$install]))->of($install));
    }

    public function testAContributionWithoutLineIsChargedInFull(): void
    {
        $loose = $this->contribution(null, ContributionType::Material, 500, 5_000_000.0);

        self::assertSame(5_000_000.0, (new ChargedContributionValues([$loose]))->of($loose));
    }

    public function testAnUnknownValueStaysUnknown(): void
    {
        $line = $this->line(10);
        $unknown = $this->contribution($line, ContributionType::Material, 50, null);

        self::assertNull((new ChargedContributionValues([$unknown]))->of($unknown));
    }

    public function testALineWithoutRequirementChargesNothing(): void
    {
        $line = $this->line(0);
        $declared = $this->contribution($line, ContributionType::Material, 10, 100_000.0);

        self::assertSame(0.0, (new ChargedContributionValues([$declared]))->of($declared));
    }

    private function line(int $requiredQuantity): IndustryProjectBomLine
    {
        return (new IndustryProjectBomLine())->setRequiredQuantity($requiredQuantity);
    }

    private function contribution(?IndustryProjectBomLine $line, ContributionType $type, int $quantity, ?float $value): IndustryProjectContribution
    {
        return (new IndustryProjectContribution())
            ->setBomItem($line)
            ->setType($type)
            ->setQuantity($quantity)
            ->setEstimatedValue($value);
    }
}
