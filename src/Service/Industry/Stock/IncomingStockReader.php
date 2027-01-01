<?php

declare(strict_types=1);

namespace App\Service\Industry\Stock;

use App\Entity\CachedIndustryJob;
use App\Entity\User;
use App\Enum\IndustryActivityType;
use App\Repository\CachedCharacterOrderRepository;
use App\Repository\CachedIndustryJobRepository;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Service\Industry\SellOrders\ProjectSellOrdersReader;

final readonly class IncomingStockReader
{
    private const array OUTPUT_ACTIVITY_IDS = [IndustryActivityType::Manufacturing->value, IndustryActivityType::Reaction->value];

    public function __construct(
        private CachedIndustryJobRepository $jobs,
        private CachedCharacterOrderRepository $orders,
        private IndustryActivityProductRepository $products,
        private ProjectSellOrdersReader $sellOrders,
    ) {
    }

    public function of(User $user, bool $runningJobs, bool $sellOrders): IncomingStock
    {
        if (!$runningJobs && !$sellOrders) {
            return IncomingStock::none();
        }

        $jobOutput = $runningJobs ? $this->runningJobOutputOf($user) : ['units' => [], 'unknownOutputJobs' => 0];

        return new IncomingStock(
            $runningJobs,
            $sellOrders,
            $jobOutput['units'],
            $sellOrders ? $this->sellOrderUnitsOf($user) : [],
            $sellOrders ? $this->sellOrders->charactersToReconnect($user) : [],
            $jobOutput['unknownOutputJobs'],
        );
    }

    /**
     * @return array{units: array<int, int>, unknownOutputJobs: int}
     */
    private function runningJobOutputOf(User $user): array
    {
        $jobs = [];
        foreach ($user->getCharacters() as $character) {
            foreach ($this->jobs->findActiveJobsByCharacter($character) as $job) {
                if (in_array($job->getActivityId(), self::OUTPUT_ACTIVITY_IDS, true)) {
                    $jobs[] = $job;
                }
            }
        }

        $products = $this->products->findProductsForBlueprints(
            array_map(static fn (CachedIndustryJob $job): int => $job->getBlueprintTypeId(), $jobs),
            self::OUTPUT_ACTIVITY_IDS,
        );

        $units = [];
        $unknownOutputJobs = 0;
        foreach ($jobs as $job) {
            $product = $products[$job->getBlueprintTypeId() . '-' . $job->getActivityId()] ?? null;
            if (null === $product) {
                ++$unknownOutputJobs;
                continue;
            }
            $units[$product->getProductTypeId()] = ($units[$product->getProductTypeId()] ?? 0) + $job->getRuns() * $product->getQuantity();
        }

        return ['units' => $units, 'unknownOutputJobs' => $unknownOutputJobs];
    }

    /**
     * @return array<int, int>
     */
    private function sellOrderUnitsOf(User $user): array
    {
        $units = [];
        foreach ($user->getCharacters() as $character) {
            foreach ($this->orders->findByCharacter($character) as $order) {
                $units[$order->getTypeId()] = ($units[$order->getTypeId()] ?? 0) + $order->getVolumeRemain();
            }
        }

        return $units;
    }
}
