<?php

declare(strict_types=1);

namespace App\Service\Sync;

use App\Constant\EveConstants;
use App\Dto\CharacterBuyOrder;
use App\Dto\CharacterOrders;
use App\Dto\CharacterSellOrder;
use App\Entity\CachedCharacterBuyOrder;
use App\Entity\CachedCharacterOrder;
use App\Entity\Character;
use App\Entity\User;
use App\Repository\CachedCharacterBuyOrderRepository;
use App\Repository\CachedCharacterOrderRepository;
use App\Service\ESI\CharacterOrdersService;
use App\Service\Industry\SellOrders\SellOrderBooks;
use App\Service\Industry\SellOrders\UndercutAssessor;
use App\Service\Industry\SellOrders\UndercutSince;
use App\Service\Industry\SellOrders\UserSellableProductTypes;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

class CharacterOrderSyncService
{
    private const string SYNC_TYPE = 'character-orders';

    public function __construct(
        private readonly CharacterOrdersService $ordersService,
        private readonly CachedCharacterOrderRepository $orderRepository,
        private readonly CachedCharacterBuyOrderRepository $buyOrderRepository,
        private readonly UserSellableProductTypes $sellableProductTypes,
        private readonly SellOrderBooks $books,
        private readonly UndercutAssessor $assessor,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
        private readonly SyncRunFactory $syncRuns,
    ) {
    }

    public function syncUserOrders(User $user): void
    {
        $userId = $user->getId()?->toRfc4122() ?? throw new \LogicException('Cannot sync character orders of a user without id');

        $run = $this->syncRuns->startForUser($userId, self::SYNC_TYPE, 'Fetching orders...');

        $run->guard(function () use ($user, $run): void {
            $syncedCharacters = $this->syncCharacters($user, $run);
            $failures = $syncedCharacters['failures'];

            if ($failures !== [] && $syncedCharacters['synced'] === 0) {
                $run->fail('No orders could be synced', ['failedCharacters' => $failures]);

                return;
            }

            $run->complete(
                \sprintf('%d characters synced', $syncedCharacters['synced']),
                ['characters' => $syncedCharacters['synced'], 'failedCharacters' => $failures],
            );
        });
    }

    /**
     * @return array{synced: int, failures: list<array<string, mixed>>}
     */
    private function syncCharacters(User $user, SyncRun $run): array
    {
        $characters = array_values(array_filter($user->getCharacters()->getValues(), $this->canReadOrders(...)));
        $productTypeIds = $this->sellableProductTypes->of($user);

        $ordersByCharacter = [];
        $failures = [];
        foreach ($characters as $character) {
            $read = $run->isolateCharacter($character, 'Failed to read character orders', function () use ($character, $productTypeIds): array {
                $orders = $this->ordersService->getOrders($character);

                return [$character, $this->productSellOrdersOf($orders, $productTypeIds), $orders->buyOrders];
            });
            if ($read instanceof CharacterSyncFailure) {
                $failures[] = $read->toArray();
            } else {
                $ordersByCharacter[] = $read;
            }
        }

        $jitaTypeIds = $this->jitaTypeIdsOf($ordersByCharacter);
        if ($jitaTypeIds !== []) {
            $this->books->refreshJita($jitaTypeIds);
        }

        $now = $this->clock->now();
        foreach ($ordersByCharacter as [$character, $sellOrders, $buyOrders]) {
            $this->replaceOrdersOf($character, $sellOrders, $now);
            $this->replaceBuyOrdersOf($character, $buyOrders, $now);
        }
        $this->entityManager->flush();

        return ['synced' => \count($ordersByCharacter), 'failures' => $failures];
    }

    private function canReadOrders(Character $character): bool
    {
        return $character->isAuthValid() && $character->getEveToken()?->hasScope(EveConstants::CHARACTER_ORDERS_SCOPE) === true;
    }

    /**
     * @param list<int> $productTypeIds
     *
     * @return list<CharacterSellOrder>
     */
    private function productSellOrdersOf(CharacterOrders $orders, array $productTypeIds): array
    {
        return array_values(array_filter(
            $orders->sellOrders,
            static fn (CharacterSellOrder $order): bool => \in_array($order->typeId, $productTypeIds, true),
        ));
    }

    /**
     * @param list<array{Character, list<CharacterSellOrder>, list<CharacterBuyOrder>}> $ordersByCharacter
     *
     * @return list<int>
     */
    private function jitaTypeIdsOf(array $ordersByCharacter): array
    {
        $typeIds = [];
        foreach ($ordersByCharacter as [, $sellOrders]) {
            foreach ($sellOrders as $order) {
                if ($order->locationId === EveConstants::JITA_STATION_ID) {
                    $typeIds[$order->typeId] = $order->typeId;
                }
            }
        }
        sort($typeIds);

        return $typeIds;
    }

    /**
     * @param list<CharacterSellOrder> $orders
     */
    private function replaceOrdersOf(Character $character, array $orders, \DateTimeImmutable $now): void
    {
        $existingByOrderId = $this->removeOrdersOf($character, $orders);

        foreach ($orders as $order) {
            $row = $existingByOrderId[$order->orderId] ?? null;
            if ($row === null) {
                $row = (new CachedCharacterOrder())->setCharacter($character)->setOrderId($order->orderId);
                $this->entityManager->persist($row);
            }

            $position = $this->assessor->assess($order->price, $this->books->of($order->locationId, $order->typeId));
            $row->setTypeId($order->typeId)
                ->setLocationId($order->locationId)
                ->setPrice($order->price)
                ->setVolumeRemain($order->volumeRemain)
                ->setVolumeTotal($order->volumeTotal)
                ->setIssuedAt($order->issuedAt)
                ->setSyncedAt($now)
                ->setPosition($position)
                ->setUndercutSince(UndercutSince::resolve($row->getUndercutSince(), $position->state, $now));
        }
    }

    /**
     * @param list<CharacterSellOrder> $keptOrders
     *
     * @return array<int, CachedCharacterOrder> the rows kept, by order id
     */
    private function removeOrdersOf(Character $character, array $keptOrders): array
    {
        $keptOrderIds = array_map(static fn (CharacterSellOrder $order): int => $order->orderId, $keptOrders);

        $kept = [];
        foreach ($this->orderRepository->findByCharacter($character) as $row) {
            if (\in_array($row->getOrderId(), $keptOrderIds, true)) {
                $kept[$row->getOrderId()] = $row;
            } else {
                $this->entityManager->remove($row);
            }
        }

        return $kept;
    }

    /**
     * @param list<CharacterBuyOrder> $orders
     */
    private function replaceBuyOrdersOf(Character $character, array $orders, \DateTimeImmutable $now): void
    {
        $keptOrderIds = array_map(static fn (CharacterBuyOrder $order): int => $order->orderId, $orders);

        $existingByOrderId = [];
        foreach ($this->buyOrderRepository->findByCharacter($character) as $row) {
            if (\in_array($row->getOrderId(), $keptOrderIds, true)) {
                $existingByOrderId[$row->getOrderId()] = $row;
            } else {
                $this->entityManager->remove($row);
            }
        }

        foreach ($orders as $order) {
            $row = $existingByOrderId[$order->orderId] ?? null;
            if ($row === null) {
                $row = (new CachedCharacterBuyOrder())->setCharacter($character)->setOrderId($order->orderId);
                $this->entityManager->persist($row);
            }

            $row->setTypeId($order->typeId)
                ->setLocationId($order->locationId)
                ->setPrice($order->price)
                ->setVolumeRemain($order->volumeRemain)
                ->setVolumeTotal($order->volumeTotal)
                ->setIssuedAt($order->issuedAt)
                ->setSyncedAt($now);
        }
    }
}
