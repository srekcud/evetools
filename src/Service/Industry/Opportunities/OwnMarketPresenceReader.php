<?php

declare(strict_types=1);

namespace App\Service\Industry\Opportunities;

use App\Constant\EveConstants;
use App\Entity\IndustryProject;
use App\Entity\User;
use App\Repository\CachedCharacterOrderRepository;
use App\Repository\IndustryProjectRepository;
use App\Service\Industry\Project\SellStructure;
use App\Service\Industry\Project\UnsoldProductsOfProject;
use App\Service\Industry\SellOrders\ProjectSellOrdersReader;

final readonly class OwnMarketPresenceReader
{
    private const string JITA_MARKET = 'jita';
    private const string CAPITAL_MARKET = 'capital';

    public function __construct(
        private CachedCharacterOrderRepository $orders,
        private IndustryProjectRepository $projects,
        private UnsoldProductsOfProject $unsoldProducts,
        private ProjectSellOrdersReader $sellOrders,
    ) {
    }

    public function of(User $user, ?SellStructure $capitalStructure): OwnMarketPresence
    {
        $onSale = $this->unitsOnSale($user, $capitalStructure);
        $planned = $this->unitsPlanned($user, $capitalStructure);

        $units = [];
        foreach ([self::JITA_MARKET, self::CAPITAL_MARKET] as $market) {
            $typeIds = array_unique([...array_keys($onSale[$market] ?? []), ...array_keys($planned[$market] ?? [])]);
            foreach ($typeIds as $typeId) {
                $units[$market][$typeId] = new OwnUnits($onSale[$market][$typeId] ?? 0, $planned[$market][$typeId] ?? 0);
            }
        }

        return new OwnMarketPresence($units, $this->sellOrders->charactersToReconnect($user));
    }

    /**
     * @return array<string, array<int, int>>
     */
    private function unitsOnSale(User $user, ?SellStructure $capitalStructure): array
    {
        $units = [];
        foreach ($user->getCharacters() as $character) {
            foreach ($this->orders->findByCharacter($character) as $order) {
                $market = $this->marketOf($order->getLocationId(), $capitalStructure);
                if (null !== $market) {
                    $units[$market][$order->getTypeId()] = ($units[$market][$order->getTypeId()] ?? 0) + $order->getVolumeRemain();
                }
            }
        }

        return $units;
    }

    /**
     * @return array<string, array<int, int>>
     */
    private function unitsPlanned(User $user, ?SellStructure $capitalStructure): array
    {
        $units = [];
        foreach ($this->openProjectsOf($user) as $project) {
            $market = null === $project->getSellStructureId() ? self::JITA_MARKET : $this->marketOf($project->getSellStructureId(), $capitalStructure);
            if (null === $market) {
                continue;
            }
            foreach ($this->unsoldProducts->of($project, $project->getSales()) as $unsold) {
                $units[$market][$unsold->typeId] = ($units[$market][$unsold->typeId] ?? 0) + $unsold->unsoldQuantity;
            }
        }

        return $units;
    }

    /**
     * @return list<IndustryProject>
     */
    private function openProjectsOf(User $user): array
    {
        $projects = [];
        foreach ([...$this->projects->findOpenOwnedBy($user), ...$this->projects->findOpenOfAcceptedParticipant($user)] as $project) {
            $projects[$project->getId()->toRfc4122()] = $project;
        }

        return array_values($projects);
    }

    private function marketOf(int $locationId, ?SellStructure $capitalStructure): ?string
    {
        if (EveConstants::JITA_STATION_ID === $locationId) {
            return self::JITA_MARKET;
        }

        return null !== $capitalStructure && $capitalStructure->id === $locationId ? self::CAPITAL_MARKET : null;
    }
}
