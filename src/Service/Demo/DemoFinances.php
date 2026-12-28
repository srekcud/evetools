<?php

declare(strict_types=1);

namespace App\Service\Demo;

use App\Entity\CachedCharacterSkill;
use App\Entity\MarketFavorite;
use App\Entity\MarketPriceAlert;
use App\Entity\MarketPriceHistory;
use App\Entity\Notification;
use App\Entity\PveExpense;
use App\Entity\PveIncome;
use App\Enum\AlertDirection;
use App\Enum\AlertPriceSource;
use App\Enum\AlertStatus;
use App\Enum\PveIncomeType;
use App\Repository\MarketPriceHistoryRepository;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DemoFinances
{
    public const array WATCHED_TYPE_IDS = [34, 35, 36, 2048, 12005];
    private const int THE_FORGE_REGION_ID = 10000002;
    private const int HISTORY_DAYS = 90;
    private const int PVE_DAYS = 30;
    private const array ALERTS = [
        ['typeId' => 2048, 'direction' => AlertDirection::Above, 'factor' => 0.95, 'triggered' => true],
        ['typeId' => 34, 'direction' => AlertDirection::Below, 'factor' => 0.85, 'triggered' => false],
    ];
    private const array INCOMES = [
        [PveIncomeType::Bounty, 'Bounty prizes', 42_500_000.0],
        [PveIncomeType::Ess, 'ESS payout', 18_200_000.0],
        [PveIncomeType::Mission, 'Level 4 mission rewards', 27_800_000.0],
        [PveIncomeType::LootSale, 'Salvage and loot sale', 63_400_000.0],
    ];
    private const array EXPENSES = [
        ['ammo', 'Void L and Scourge Fury restock', 12_400_000.0],
        ['fuel', 'Isotopes for the jump freighter', 31_900_000.0],
    ];
    private const array SKILL_IDS = [16622, 3446, 3380, 3388, 3387, 24624];
    private const int SKILL_LEVEL = 5;
    private const array NOTIFICATIONS = [
        [Notification::CATEGORY_INDUSTRY, Notification::LEVEL_SUCCESS, 'Industry job ready', 'A component job of your Ishtar batch is ready to deliver.', '/industry', false],
        [Notification::CATEGORY_PRICE, Notification::LEVEL_INFO, 'Price alert triggered', 'A watched item crossed your target price in Jita.', '/market?tab=alerts', false],
        [Notification::CATEGORY_PLANETARY, Notification::LEVEL_WARNING, 'Extractor expired', 'One of your extractors stopped pumping.', '/planetary', false],
        [Notification::CATEGORY_MOON_CHUNK, Notification::LEVEL_INFO, 'Moon chunk arriving soon', 'The first refinery fractures in a few hours.', '/mining', true],
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private MarketPriceHistoryRepository $historyRepository,
        private DemoReference $reference,
    ) {
    }

    public function seed(DemoWorld $world): void
    {
        $this->seedMarket($world);
        $this->seedPve($world);
        $this->seedSkills($world);
        $this->seedNotifications($world);
        $this->entityManager->flush();
    }

    private function seedMarket(DemoWorld $world): void
    {
        foreach (self::WATCHED_TYPE_IDS as $typeId) {
            $this->entityManager->persist((new MarketFavorite())->setUser($world->owner)->setTypeId($typeId));
            if ($this->historyRepository->findOneBy(['typeId' => $typeId, 'regionId' => self::THE_FORGE_REGION_ID]) === null) {
                $this->seedHistory($typeId);
            }
        }

        foreach (self::ALERTS as $definition) {
            $price = $this->reference->jitaPrice($definition['typeId']);
            $alert = (new MarketPriceAlert())
                ->setUser($world->owner)
                ->setTypeId($definition['typeId'])
                ->setTypeName($this->reference->typeName($definition['typeId']))
                ->setDirection($definition['direction'])
                ->setThreshold(round($price * $definition['factor'], 2))
                ->setPriceSource(AlertPriceSource::JitaSell)
                ->setStatus($definition['triggered'] ? AlertStatus::Triggered : AlertStatus::Active);
            if ($definition['triggered']) {
                $alert->setTriggeredAt(new \DateTimeImmutable('-2 hours'))->setTriggeredPrice($price);
            }
            $this->entityManager->persist($alert);
        }
    }

    private function seedHistory(int $typeId): void
    {
        $price = $this->reference->jitaPrice($typeId);
        for ($daysAgo = self::HISTORY_DAYS; $daysAgo >= 1; --$daysAgo) {
            $average = $price * (1 + 0.06 * sin($daysAgo / 7) + 0.02 * sin($daysAgo));
            $this->entityManager->persist((new MarketPriceHistory())
                ->setTypeId($typeId)
                ->setRegionId(self::THE_FORGE_REGION_ID)
                ->setDate(new \DateTime(sprintf('-%d days midnight', $daysAgo)))
                ->setAverage(round($average, 2))
                ->setHighest(round($average * 1.03, 2))
                ->setLowest(round($average * 0.97, 2))
                ->setOrderCount(400 + ($daysAgo * 37) % 300)
                ->setVolume(90_000 + ($daysAgo * 7_919) % 60_000));
        }
    }

    private function seedPve(DemoWorld $world): void
    {
        for ($daysAgo = 0; $daysAgo < self::PVE_DAYS; ++$daysAgo) {
            [$type, $description, $amount] = self::INCOMES[$daysAgo % \count(self::INCOMES)];
            $this->entityManager->persist((new PveIncome())
                ->setUser($world->owner)
                ->setType($type)
                ->setDescription($description)
                ->setAmount($amount * (1 + ($daysAgo % 5) / 10))
                ->setDate(new \DateTimeImmutable(sprintf('-%d days', $daysAgo)))
                ->setCharacterId($world->character($daysAgo)->getEveCharacterId()));
        }
        foreach (self::EXPENSES as $index => [$type, $description, $amount]) {
            $this->entityManager->persist((new PveExpense())
                ->setUser($world->owner)
                ->setType($type)
                ->setDescription($description)
                ->setAmount($amount)
                ->setDate(new \DateTimeImmutable(sprintf('-%d days', 4 + $index * 9)))
                ->setCharacterId($world->character($index)->getEveCharacterId()));
        }
    }

    private function seedSkills(DemoWorld $world): void
    {
        foreach ($world->ownerCharacters as $character) {
            foreach (self::SKILL_IDS as $skillId) {
                $this->entityManager->persist((new CachedCharacterSkill())
                    ->setCharacter($character)
                    ->setSkillId($skillId)
                    ->setLevel(self::SKILL_LEVEL)
                    ->setCachedAt(new \DateTimeImmutable()));
            }
        }
    }

    private function seedNotifications(DemoWorld $world): void
    {
        foreach (self::NOTIFICATIONS as [$category, $level, $title, $message, $route, $isRead]) {
            $this->entityManager->persist((new Notification())
                ->setUser($world->owner)
                ->setCategory($category)
                ->setLevel($level)
                ->setTitle($title)
                ->setMessage($message)
                ->setRoute($route)
                ->setIsRead($isRead));
        }
    }
}
