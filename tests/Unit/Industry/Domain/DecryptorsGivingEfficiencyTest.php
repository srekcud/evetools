<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Domain;

use App\Industry\Domain\Decryptor;
use App\Industry\Domain\DecryptorsGivingEfficiency;
use App\Industry\Domain\MaterialEfficiency;
use App\Industry\Domain\Multiplier;
use App\Industry\Domain\Runs;
use App\Industry\Domain\TimeEfficiency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(DecryptorsGivingEfficiency::class)]
#[Group('issue-1576')]
final class DecryptorsGivingEfficiencyTest extends TestCase
{
    private const int HOBGOBLIN_II_BASE_RUNS = 10;
    private const int ATTAINMENT = 34202;
    private const int AUGMENTATION = 34203;
    private const int OPTIMIZED_ATTAINMENT = 34207;
    private const int TWIN_OF_OPTIMIZED_ATTAINMENT = 34299;

    public function testEfficiencyOfAnAttainmentBlueprintCopyIsGivenByAttainmentOnly(): void
    {
        $decryptors = $this->decryptors();

        $found = DecryptorsGivingEfficiency::among($decryptors, new Runs(self::HOBGOBLIN_II_BASE_RUNS), new MaterialEfficiency(1), new TimeEfficiency(8));

        $this->assertSame([self::ATTAINMENT], $this->typeIdsOf($found));
    }

    public function testEfficiencyOfAnAugmentationBlueprintCopyIsGivenByAugmentationOnly(): void
    {
        $found = DecryptorsGivingEfficiency::among($this->decryptors(), new Runs(self::HOBGOBLIN_II_BASE_RUNS), new MaterialEfficiency(0), new TimeEfficiency(6));

        $this->assertSame([self::AUGMENTATION], $this->typeIdsOf($found));
    }

    public function testTwoDecryptorsGivingTheSameEfficiencyAreBothFoundInTheOrderGiven(): void
    {
        $found = DecryptorsGivingEfficiency::among($this->decryptors(), new Runs(self::HOBGOBLIN_II_BASE_RUNS), new MaterialEfficiency(3), new TimeEfficiency(2));

        $this->assertSame([self::OPTIMIZED_ATTAINMENT, self::TWIN_OF_OPTIMIZED_ATTAINMENT], $this->typeIdsOf($found));
    }

    public function testEfficiencyOfTheBlueprintCopyWithoutDecryptorIsGivenByNoDecryptor(): void
    {
        $found = DecryptorsGivingEfficiency::among($this->decryptors(), new Runs(self::HOBGOBLIN_II_BASE_RUNS), new MaterialEfficiency(2), new TimeEfficiency(4));

        $this->assertSame([], $found);
    }

    public function testEfficiencyBeyondWhatAnyDecryptorGivesFindsNothing(): void
    {
        $found = DecryptorsGivingEfficiency::among($this->decryptors(), new Runs(self::HOBGOBLIN_II_BASE_RUNS), new MaterialEfficiency(5), new TimeEfficiency(10));

        $this->assertSame([], $found);
    }

    public function testMaterialEfficiencyGivenByADecryptorWithAnotherTimeEfficiencyFindsNothing(): void
    {
        $found = DecryptorsGivingEfficiency::among($this->decryptors(), new Runs(self::HOBGOBLIN_II_BASE_RUNS), new MaterialEfficiency(1), new TimeEfficiency(2));

        $this->assertSame([], $found);
    }

    public function testNoDecryptorFindsNothing(): void
    {
        $found = DecryptorsGivingEfficiency::among([], new Runs(self::HOBGOBLIN_II_BASE_RUNS), new MaterialEfficiency(1), new TimeEfficiency(8));

        $this->assertSame([], $found);
    }

    private function decryptors(): array
    {
        return [
            new Decryptor(self::ATTAINMENT, new Multiplier(1.8), 4, -1, 4),
            new Decryptor(self::AUGMENTATION, new Multiplier(0.6), 9, -2, 2),
            new Decryptor(self::OPTIMIZED_ATTAINMENT, new Multiplier(1.9), 2, 1, -2),
            new Decryptor(self::TWIN_OF_OPTIMIZED_ATTAINMENT, new Multiplier(1.3), 5, 1, -2),
        ];
    }

    private function typeIdsOf(array $decryptors): array
    {
        return array_map(static fn (Decryptor $decryptor): int => $decryptor->typeId, $decryptors);
    }
}
