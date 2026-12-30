<?php

declare(strict_types=1);

namespace App\Service\Industry\Project\Courier;

use App\Entity\IndustryProjectCourierContract;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class CourierDeliveredContractSnapshots
{
    private const string KEY_PREFIX = 'courier_delivered_contract_';
    private const int TTL_SECONDS = 2_592_000;

    public function __construct(
        #[Autowire(service: 'cache.app')]
        private CacheItemPoolInterface $cache,
    ) {
    }

    public function find(IndustryProjectCourierContract $link): ?CourierLinkedContract
    {
        $item = $this->cache->getItem($this->keyOf($link->getContractId(), $link->getCharacterId()));
        if (!$item->isHit()) {
            return null;
        }

        $snapshot = $item->get();

        return new CourierLinkedContract(
            $link->getContractId(),
            $link->getCharacterId(),
            CourierContractState::Delivered,
            null,
            $snapshot['volume'],
            $snapshot['reward'],
            $snapshot['collateral'],
            $snapshot['startLocationId'],
            $snapshot['endLocationId'],
            null === $snapshot['issuedAt'] ? null : new \DateTimeImmutable($snapshot['issuedAt']),
            $link->getLinkedAt(),
        );
    }

    public function remember(CourierLinkedContract $contract): void
    {
        if (CourierContractState::Delivered !== $contract->state) {
            return;
        }

        $item = $this->cache->getItem($this->keyOf($contract->contractId, $contract->characterId));
        $item->set([
            'volume' => $contract->volume,
            'reward' => $contract->reward,
            'collateral' => $contract->collateral,
            'startLocationId' => $contract->startLocationId,
            'endLocationId' => $contract->endLocationId,
            'issuedAt' => $contract->issuedAt?->format(\DATE_ATOM),
        ]);
        $item->expiresAfter(self::TTL_SECONDS);
        $this->cache->save($item);
    }

    private function keyOf(int $contractId, int $characterId): string
    {
        return self::KEY_PREFIX.$characterId.'_'.$contractId;
    }
}
