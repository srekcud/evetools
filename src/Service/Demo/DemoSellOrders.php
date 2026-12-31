<?php

declare(strict_types=1);

namespace App\Service\Demo;

use App\Constant\EveConstants;
use App\Entity\CachedCharacterOrder;
use App\Entity\Character;
use App\Service\Industry\SellOrders\UndercutAssessor;
use App\Service\Industry\SellOrders\UndercutSince;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DemoSellOrders
{
    public const float COMPETITOR_PRICE_FACTOR = 1.01;
    public const float UNDERCUT_PRICE_FACTOR = 1.02;
    public const string UNDERCUT_SINCE = '-3 hours';
    private const int PRICE_DECIMALS = 2;
    private const int BOOK_VOLUME = 1;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private UndercutAssessor $assessor,
        private DemoReference $reference,
    ) {
    }

    public function seed(DemoWorld $world, int $typeId, int $unsoldQuantity): void
    {
        $leadingQuantity = intdiv($unsoldQuantity + 1, 2);
        $undercutQuantity = $unsoldQuantity - $leadingQuantity;
        if ($leadingQuantity < 1 || $undercutQuantity < 1) {
            throw new \LogicException(sprintf('Two demo sell orders need at least 2 unsold units, %d left.', $unsoldQuantity));
        }

        $bestPrice = round($this->reference->jitaPrice($typeId), self::PRICE_DECIMALS);
        $undercutPrice = round($bestPrice * self::UNDERCUT_PRICE_FACTOR, self::PRICE_DECIMALS);
        $sellBook = [
            ['price' => $bestPrice, 'volume' => $leadingQuantity],
            ['price' => round($bestPrice * self::COMPETITOR_PRICE_FACTOR, self::PRICE_DECIMALS), 'volume' => self::BOOK_VOLUME],
            ['price' => $undercutPrice, 'volume' => $undercutQuantity],
        ];

        $this->order($world->character(0), DemoCast::FIRST_ORDER_ID, $typeId, $bestPrice, $leadingQuantity, '-1 day', $sellBook, null);
        $this->order($world->character(1), DemoCast::FIRST_ORDER_ID + 1, $typeId, $undercutPrice, $undercutQuantity, '-2 days', $sellBook, new \DateTimeImmutable(self::UNDERCUT_SINCE));
        $this->entityManager->flush();
    }

    /**
     * @param list<array{price: float, volume: int}> $sellBook
     */
    private function order(Character $character, int $orderId, int $typeId, float $price, int $quantity, string $issued, array $sellBook, ?\DateTimeImmutable $undercutSince): void
    {
        $now = new \DateTimeImmutable();
        $position = $this->assessor->assess($price, $sellBook);
        $this->entityManager->persist((new CachedCharacterOrder())
            ->setCharacter($character)
            ->setOrderId($orderId)
            ->setTypeId($typeId)
            ->setLocationId(EveConstants::JITA_STATION_ID)
            ->setPrice($price)
            ->setVolumeRemain($quantity)
            ->setVolumeTotal($quantity)
            ->setIssuedAt(new \DateTimeImmutable($issued))
            ->setSyncedAt($now)
            ->setPosition($position)
            ->setUndercutSince(UndercutSince::resolve($undercutSince, $position->state, $now)));
    }
}
