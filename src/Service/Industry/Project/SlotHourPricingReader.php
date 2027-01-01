<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\CachedCharacterSkill;
use App\Entity\User;
use App\Industry\Application\SlotHourPricing;
use App\Industry\Application\SlotHourSkills;
use App\Industry\Domain\Isk;
use App\Repository\CachedCharacterSkillRepository;
use App\Service\Industry\Revenue\IndustryRevenueReader;

class SlotHourPricingReader
{
    public const string REALIZED = 'realized';

    private const int REALIZED_WINDOW_DAYS = 30;
    private const int UNTRAINED_LEVEL = 0;

    public function __construct(
        private readonly IndustryRevenueReader $revenueReader,
        private readonly CachedCharacterSkillRepository $skillRepository,
    ) {
    }

    public function read(User $reader, User $owner, string $requested): SlotHourPricingRead
    {
        if ('' === $requested) {
            return SlotHourPricingRead::disabled();
        }

        $valuePerHour = self::REALIZED === $requested ? $this->realizedOf($reader) : self::enteredOf($requested);
        if (!$valuePerHour instanceof Isk) {
            return SlotHourPricingRead::unavailable($valuePerHour);
        }

        return SlotHourPricingRead::of(new SlotHourPricing($valuePerHour, $this->skillsOf($owner)));
    }

    private static function enteredOf(string $requested): Isk|string
    {
        if (!is_numeric($requested) || (float) $requested < 0.0) {
            throw new \InvalidArgumentException('The slot hour value must be a positive number of ISK or "realized".');
        }

        return new Isk((float) $requested);
    }

    private function realizedOf(User $reader): Isk|string
    {
        $to = new \DateTimeImmutable();
        $iskPerHour = $this->revenueReader->reportFor($reader, $to->modify('-'.self::REALIZED_WINDOW_DAYS.' days'), $to)->totals->iskPerHour;

        return match (true) {
            null === $iskPerHour => SlotHourPricingRead::UNAVAILABLE_UNKNOWN,
            $iskPerHour <= 0.0 => SlotHourPricingRead::UNAVAILABLE_NOT_POSITIVE,
            default => new Isk($iskPerHour),
        };
    }

    private function skillsOf(User $owner): SlotHourSkills
    {
        $industry = null;
        $advancedIndustry = null;
        $reactions = null;
        foreach ($owner->getCharacters() as $character) {
            $skills = $this->skillRepository->findAllSkillsForCharacter($character);
            if ([] === $skills) {
                continue;
            }
            $industry = self::higher($industry, self::levelOf($skills, CachedCharacterSkill::SKILL_INDUSTRY));
            $advancedIndustry = self::higher($advancedIndustry, self::levelOf($skills, CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY));
            $reactions = self::higher($reactions, self::levelOf($skills, CachedCharacterSkill::SKILL_REACTIONS));
        }

        return new SlotHourSkills($industry, $advancedIndustry, $reactions);
    }

    private static function higher(?int $best, int $level): int
    {
        return null === $best || $level > $best ? $level : $best;
    }

    /**
     * @param array<int, CachedCharacterSkill> $skills
     */
    private static function levelOf(array $skills, int $skillId): int
    {
        return isset($skills[$skillId]) ? $skills[$skillId]->getLevel() : self::UNTRAINED_LEVEL;
    }
}
