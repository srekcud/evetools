<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\CachedCharacterSkill;
use App\Entity\Character;
use App\Entity\User;
use App\Repository\CachedCharacterSkillRepository;
use App\Service\Industry\Project\SlotHourPricingRead;
use App\Service\Industry\Project\SlotHourPricingReader;
use App\Service\Industry\Revenue\IndustryRevenueReader;
use App\Service\Industry\Revenue\IndustryRevenueReport;
use App\Service\Industry\Revenue\IndustryRevenueTotals;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(SlotHourPricingReader::class)]
#[CoversClass(SlotHourPricingRead::class)]
#[AllowMockObjectsWithoutExpectations]
#[Group('issue-2217')]
final class SlotHourPricingReaderTest extends TestCase
{
    private const int FIRST_CHARACTER_ID = 9001;
    private const int SECOND_CHARACTER_ID = 9002;
    private const int THIRD_CHARACTER_ID = 9003;

    public function testWithoutRequestTheOptionIsOffAndNothingIsRead(): void
    {
        $revenueReader = $this->createMock(IndustryRevenueReader::class);
        $revenueReader->expects(self::never())->method('reportFor');

        $read = $this->reader($revenueReader, [])->read(new User(), new User(), '');

        self::assertNull($read->pricing);
        self::assertNull($read->unavailableReason);
        self::assertNull($read->valuePerHour());
    }

    public function testAnEnteredValueIsTheValuePerHourWhateverTheRevenueOfTheReader(): void
    {
        $revenueReader = $this->createMock(IndustryRevenueReader::class);
        $revenueReader->expects(self::never())->method('reportFor');

        $read = $this->reader($revenueReader, [])->read(new User(), new User(), '50000');

        self::assertSame(50_000.0, $read->valuePerHour());
        self::assertNull($read->unavailableReason);
    }

    public function testAZeroValueIsAcceptedAndANegativeOrNonNumericOneIsRefused(): void
    {
        $reader = $this->reader($this->createMock(IndustryRevenueReader::class), []);

        self::assertSame(0.0, $reader->read(new User(), new User(), '0')->valuePerHour());
        foreach (['-1', 'abc', '1e', ' '] as $refused) {
            try {
                $reader->read(new User(), new User(), $refused);
                self::fail(\sprintf('"%s" should be refused.', $refused));
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testTheRealizedValueIsTheIskPerHourOfTheReaderOverTheLastThirtyDays(): void
    {
        $reader = new User();
        $revenueReader = $this->createMock(IndustryRevenueReader::class);
        $revenueReader->expects(self::once())->method('reportFor')->with(
            self::identicalTo($reader),
            self::callback(static fn (\DateTimeImmutable $from): bool => 30 === (int) $from->diff(new \DateTimeImmutable())->days),
            self::isInstanceOf(\DateTimeImmutable::class),
        )->willReturn($this->reportWithIskPerHour(42_000.0));

        $read = $this->reader($revenueReader, [])->read($reader, new User(), SlotHourPricingReader::REALIZED);

        self::assertSame(42_000.0, $read->valuePerHour());
    }

    public function testAnUnknownOrNonPositiveRealizedValueIsUnavailableWithItsReasonNeverZero(): void
    {
        $unknown = $this->reader($this->revenueReaderAnswering(null), [])->read(new User(), new User(), SlotHourPricingReader::REALIZED);
        $losing = $this->reader($this->revenueReaderAnswering(-10.0), [])->read(new User(), new User(), SlotHourPricingReader::REALIZED);
        $nothing = $this->reader($this->revenueReaderAnswering(0.0), [])->read(new User(), new User(), SlotHourPricingReader::REALIZED);

        self::assertNull($unknown->pricing);
        self::assertSame(SlotHourPricingRead::UNAVAILABLE_UNKNOWN, $unknown->unavailableReason);
        self::assertSame(SlotHourPricingRead::UNAVAILABLE_NOT_POSITIVE, $losing->unavailableReason);
        self::assertSame(SlotHourPricingRead::UNAVAILABLE_NOT_POSITIVE, $nothing->unavailableReason);
    }

    public function testTheSkillsAreTheBestLevelOfTheOwnerCharactersThatHaveCachedSkillsAndAnUntrainedSkillIsLevelZero(): void
    {
        $owner = $this->ownerOf(self::FIRST_CHARACTER_ID, self::SECOND_CHARACTER_ID, self::THIRD_CHARACTER_ID);
        $skills = [
            self::FIRST_CHARACTER_ID => [CachedCharacterSkill::SKILL_INDUSTRY => 3, CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY => 1],
            self::SECOND_CHARACTER_ID => [CachedCharacterSkill::SKILL_INDUSTRY => 5],
            self::THIRD_CHARACTER_ID => [],
        ];

        $pricing = $this->reader($this->createMock(IndustryRevenueReader::class), $skills)->read(new User(), $owner, '1000')->pricing;

        self::assertSame([5, 1, 0], [$pricing?->skills->industry, $pricing->skills->advancedIndustry, $pricing->skills->reactions]);
    }

    public function testWithoutAnyCharacterOfTheOwnerHavingCachedSkillsEverySkillIsUnknownNeverZero(): void
    {
        $owner = $this->ownerOf(self::FIRST_CHARACTER_ID);

        $pricing = $this->reader($this->createMock(IndustryRevenueReader::class), [self::FIRST_CHARACTER_ID => []])->read(new User(), $owner, '1000')->pricing;

        self::assertSame([null, null, null], [$pricing?->skills->industry, $pricing->skills->advancedIndustry, $pricing->skills->reactions]);
    }

    /**
     * @param array<int, array<int, int>> $levelsBySkillByEveCharacterId
     */
    private function reader(IndustryRevenueReader $revenueReader, array $levelsBySkillByEveCharacterId): SlotHourPricingReader
    {
        $skillRepository = $this->createMock(CachedCharacterSkillRepository::class);
        $skillRepository->method('findAllSkillsForCharacter')->willReturnCallback(
            static function (Character $character) use ($levelsBySkillByEveCharacterId): array {
                $skills = [];
                foreach ($levelsBySkillByEveCharacterId[$character->getEveCharacterId()] ?? [] as $skillId => $level) {
                    $skills[$skillId] = (new CachedCharacterSkill())->setSkillId($skillId)->setLevel($level);
                }

                return $skills;
            },
        );

        return new SlotHourPricingReader($revenueReader, $skillRepository);
    }

    private function revenueReaderAnswering(?float $iskPerHour): IndustryRevenueReader
    {
        $revenueReader = $this->createMock(IndustryRevenueReader::class);
        $revenueReader->method('reportFor')->willReturn($this->reportWithIskPerHour($iskPerHour));

        return $revenueReader;
    }

    private function reportWithIskPerHour(?float $iskPerHour): IndustryRevenueReport
    {
        return new IndustryRevenueReport(new IndustryRevenueTotals(0.0, 0, 0, 0.0, null, $iskPerHour), [], []);
    }

    private function ownerOf(int ...$eveCharacterIds): User
    {
        $owner = new User();
        foreach ($eveCharacterIds as $eveCharacterId) {
            $character = $this->createStub(Character::class);
            $character->method('getEveCharacterId')->willReturn($eveCharacterId);
            $owner->addCharacter($character);
        }

        return $owner;
    }
}
