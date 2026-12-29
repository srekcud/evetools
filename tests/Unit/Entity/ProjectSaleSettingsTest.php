<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\ProjectSaleSettings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectSaleSettings::class)]
#[Group('issue-1934')]
final class ProjectSaleSettingsTest extends TestCase
{
    private const int JITA_STRUCTURE_ID = 60003760;
    private const int AMARR_STRUCTURE_ID = 60008494;

    public function testUnsetSaleSettingsInheritEverythingFromTheSellerProfile(): void
    {
        $saleSettings = ProjectSaleSettings::unset();

        self::assertNull($saleSettings->getBrokerFeePercent());
        self::assertNull($saleSettings->getSalesTaxPercent());
        self::assertNull($saleSettings->getSellStructureId());
        self::assertNull($saleSettings->getSellStructureName());
    }

    public function testUnsetReturnsANewInstanceOnEveryCall(): void
    {
        self::assertNotSame(ProjectSaleSettings::unset(), ProjectSaleSettings::unset());
    }

    public function testMaximumPercentIsOneHundred(): void
    {
        self::assertSame(100.0, ProjectSaleSettings::MAXIMUM_PERCENT);
    }

    public function testFeesKeepTheBrokerFeeAndTheSalesTaxTheyAreGiven(): void
    {
        $saleSettings = ProjectSaleSettings::unset()->withFees(3.0, 4.5);

        self::assertSame(3.0, $saleSettings->getBrokerFeePercent());
        self::assertSame(4.5, $saleSettings->getSalesTaxPercent());
    }

    public function testFeesAcceptZeroAndTheMaximumAtBothBounds(): void
    {
        $zeroAndMaximum = ProjectSaleSettings::unset()->withFees(0.0, 100.0);
        $unknownBrokerFeeAndMaximum = ProjectSaleSettings::unset()->withFees(null, 100.0);

        self::assertSame([0.0, 100.0], [$zeroAndMaximum->getBrokerFeePercent(), $zeroAndMaximum->getSalesTaxPercent()]);
        self::assertSame([null, 100.0], [$unknownBrokerFeeAndMaximum->getBrokerFeePercent(), $unknownBrokerFeeAndMaximum->getSalesTaxPercent()]);
    }

    public function testFeesAcceptAnUnknownBrokerFeeAndAnUnknownSalesTaxIndependently(): void
    {
        $unknownSalesTax = ProjectSaleSettings::unset()->withFees(2.5, null);

        self::assertSame([2.5, null], [$unknownSalesTax->getBrokerFeePercent(), $unknownSalesTax->getSalesTaxPercent()]);
    }

    public function testBrokerFeeAboveTheMaximumIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ProjectSaleSettings::unset()->withFees(100.1, null);
    }

    public function testNegativeBrokerFeeIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ProjectSaleSettings::unset()->withFees(-0.01, 1.0);
    }

    public function testBrokerFeeThatIsNotANumberIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ProjectSaleSettings::unset()->withFees(NAN, null);
    }

    public function testSalesTaxAboveTheMaximumIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ProjectSaleSettings::unset()->withFees(null, 100.1);
    }

    public function testNegativeSalesTaxIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ProjectSaleSettings::unset()->withFees(1.0, -0.01);
    }

    public function testSalesTaxThatIsNotANumberIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ProjectSaleSettings::unset()->withFees(null, NAN);
    }

    public function testFeesAddingUpToOneHundredPercentAreAccepted(): void
    {
        $saleSettings = ProjectSaleSettings::unset()->withFees(60.0, 40.0);

        self::assertSame([60.0, 40.0], [$saleSettings->getBrokerFeePercent(), $saleSettings->getSalesTaxPercent()]);
    }

    public function testFeesAddingUpToMoreThanOneHundredPercentAreRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ProjectSaleSettings::unset()->withFees(60.0, 40.1);
    }

    public function testFeesSwappingAnEightyTenPairAreAcceptedBecauseBothChangeTogether(): void
    {
        $saleSettings = ProjectSaleSettings::unset()->withFees(10.0, 80.0)->withFees(80.0, 10.0);

        self::assertSame([80.0, 10.0], [$saleSettings->getBrokerFeePercent(), $saleSettings->getSalesTaxPercent()]);
    }

    public function testSellingAtAStructureKeepsItsIdentifierAndItsName(): void
    {
        $saleSettings = ProjectSaleSettings::unset()->sellingAt(self::JITA_STRUCTURE_ID, 'Jita IV');

        self::assertSame(self::JITA_STRUCTURE_ID, $saleSettings->getSellStructureId());
        self::assertSame('Jita IV', $saleSettings->getSellStructureName());
    }

    public function testSellingNowhereClearsTheIdentifierAndTheNameTogether(): void
    {
        $selling = ProjectSaleSettings::unset()->sellingAt(self::JITA_STRUCTURE_ID, 'Jita IV');
        $saleSettings = $selling->sellingNowhere();

        self::assertSame(self::JITA_STRUCTURE_ID, $selling->getSellStructureId());
        self::assertNull($saleSettings->getSellStructureId());
        self::assertNull($saleSettings->getSellStructureName());
    }

    public function testSellingAtAStructureWithAnEmptyNameIsAccepted(): void
    {
        $saleSettings = ProjectSaleSettings::unset()->sellingAt(self::AMARR_STRUCTURE_ID, '');

        self::assertSame([self::AMARR_STRUCTURE_ID, ''], [$saleSettings->getSellStructureId(), $saleSettings->getSellStructureName()]);
    }

    public function testSellingAtAStructureWithAZeroIdentifierIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ProjectSaleSettings::unset()->sellingAt(0, 'x');
    }

    public function testSellingAtAStructureWithANegativeIdentifierIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ProjectSaleSettings::unset()->sellingAt(-60003760, 'x');
    }

    public function testChangingTheFeesKeepsTheSellStructure(): void
    {
        $saleSettings = ProjectSaleSettings::unset()->sellingAt(self::JITA_STRUCTURE_ID, 'Jita IV')->withFees(3.0, 4.5);

        self::assertSame([self::JITA_STRUCTURE_ID, 'Jita IV', 3.0, 4.5], [
            $saleSettings->getSellStructureId(),
            $saleSettings->getSellStructureName(),
            $saleSettings->getBrokerFeePercent(),
            $saleSettings->getSalesTaxPercent(),
        ]);
    }

    public function testChangingTheSellStructureKeepsTheFees(): void
    {
        $saleSettings = ProjectSaleSettings::unset()->withFees(3.0, 4.5)->sellingAt(self::JITA_STRUCTURE_ID, 'Jita IV');

        self::assertSame([3.0, 4.5], [$saleSettings->getBrokerFeePercent(), $saleSettings->getSalesTaxPercent()]);
    }

    public function testSellingNowhereKeepsTheFees(): void
    {
        $saleSettings = ProjectSaleSettings::unset()->withFees(3.0, 4.5)->sellingAt(self::JITA_STRUCTURE_ID, 'Jita IV')->sellingNowhere();

        self::assertSame([3.0, 4.5], [$saleSettings->getBrokerFeePercent(), $saleSettings->getSalesTaxPercent()]);
    }

    public function testEveryChangeReturnsANewInstanceAndLeavesTheOriginalUntouched(): void
    {
        $original = ProjectSaleSettings::unset()->withFees(3.0, 4.5)->sellingAt(self::JITA_STRUCTURE_ID, 'Jita IV');

        $withOtherFees = $original->withFees(5.0, 6.0);
        $withOtherStructure = $original->sellingAt(self::AMARR_STRUCTURE_ID, 'Amarr VIII');
        $withoutStructure = $original->sellingNowhere();

        self::assertNotSame($original, $withOtherFees);
        self::assertNotSame($original, $withOtherStructure);
        self::assertNotSame($original, $withoutStructure);
        self::assertSame([3.0, 4.5, self::JITA_STRUCTURE_ID, 'Jita IV'], [
            $original->getBrokerFeePercent(),
            $original->getSalesTaxPercent(),
            $original->getSellStructureId(),
            $original->getSellStructureName(),
        ]);
        self::assertSame([5.0, 6.0], [$withOtherFees->getBrokerFeePercent(), $withOtherFees->getSalesTaxPercent()]);
        self::assertSame([self::AMARR_STRUCTURE_ID, 'Amarr VIII'], [$withOtherStructure->getSellStructureId(), $withOtherStructure->getSellStructureName()]);
        self::assertNull($withoutStructure->getSellStructureId());
    }
}
