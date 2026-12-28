<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\CachedIndustryJob;
use App\Entity\IndustryProjectBomLine;

final readonly class ChainMaterialSupply
{
    private const string GROUP_COMPONENT = 'component';
    private const array JOB_GROUPS = [self::GROUP_COMPONENT, 'final'];

    /**
     * @param array<string, bool|null> $suppliedByLineId
     * @param array<int, int>     $firstConsumerLevelByTypeId
     */
    private function __construct(private array $suppliedByLineId, private array $firstConsumerLevelByTypeId)
    {
    }

    /**
     * @param array<IndustryProjectBomLine>       $bomLines
     * @param array<int, int>                     $levelByTypeId
     * @param array<string, array<int, int>>|null $jobMaterialNeeds null when the plan could not be computed
     */
    public static function allocate(array $bomLines, array $levelByTypeId, ?array $jobMaterialNeeds, ProjectLineFulfillments $fulfillments): self
    {
        if (null === $jobMaterialNeeds) {
            return new self([], []);
        }

        $remainingByMaterialTypeId = [];
        $unreadableStockTypeIds = [];
        $receivedByComponentTypeId = [];
        $jobLines = [];
        foreach ($bomLines as $line) {
            if (!$line->isJob()) {
                $remainingByMaterialTypeId[$line->getTypeId()] ??= 0;
                $remainingByMaterialTypeId[$line->getTypeId()] += $fulfillments->fulfilledOf($line);
                if (ContainerStockState::Unknown === $fulfillments->stateOf($line)) {
                    $unreadableStockTypeIds[$line->getTypeId()] = true;
                }
            } elseif (\in_array($line->getJobGroup(), self::JOB_GROUPS, true)) {
                $remainingByMaterialTypeId[$line->getTypeId()] ??= 0;
                $remainingByMaterialTypeId[$line->getTypeId()] += $line->getFulfilledQuantity() + self::deliveredProductionOf($line);
                $receivedQuantity = $fulfillments->receivedQuantityOf($line);
                if (null !== $receivedQuantity) {
                    $receivedByComponentTypeId[$line->getTypeId()] = $receivedQuantity;
                }
                if (isset($jobMaterialNeeds[$line->getId()->toRfc4122()])) {
                    $jobLines[] = $line;
                }
            }
        }

        foreach ($receivedByComponentTypeId as $typeId => $receivedQuantity) {
            $remainingByMaterialTypeId[$typeId] = max($remainingByMaterialTypeId[$typeId], $receivedQuantity);
        }

        usort($jobLines, static fn (IndustryProjectBomLine $left, IndustryProjectBomLine $right): int => self::levelOf($left, $levelByTypeId) <=> self::levelOf($right, $levelByTypeId)
            ?: $left->getTypeName() <=> $right->getTypeName()
            ?: $left->getId()->toRfc4122() <=> $right->getId()->toRfc4122());

        $suppliedByLineId = [];
        $firstConsumerLevelByTypeId = [];
        foreach ($jobLines as $line) {
            $lineId = $line->getId()->toRfc4122();
            $isShort = false;
            $dependsOnUnreadableStock = false;
            foreach ($jobMaterialNeeds[$lineId] as $materialTypeId => $neededQuantity) {
                if (!isset($remainingByMaterialTypeId[$materialTypeId])) {
                    continue;
                }
                $grantedQuantity = min($neededQuantity, $remainingByMaterialTypeId[$materialTypeId]);
                $remainingByMaterialTypeId[$materialTypeId] -= $grantedQuantity;
                if ($grantedQuantity < $neededQuantity) {
                    if (isset($unreadableStockTypeIds[$materialTypeId])) {
                        $dependsOnUnreadableStock = true;
                    } else {
                        $isShort = true;
                    }
                }
                $firstConsumerLevelByTypeId[$materialTypeId] ??= self::levelOf($line, $levelByTypeId);
            }
            $suppliedByLineId[$lineId] = match (true) {
                $isShort => false,
                $dependsOnUnreadableStock => null,
                default => true,
            };
        }

        return new self($suppliedByLineId, $firstConsumerLevelByTypeId);
    }

    public function isSupplied(string $lineId): ?bool
    {
        return $this->suppliedByLineId[$lineId] ?? null;
    }

    public function firstConsumerLevel(int $materialTypeId): ?int
    {
        return $this->firstConsumerLevelByTypeId[$materialTypeId] ?? null;
    }

    private static function deliveredProductionOf(IndustryProjectBomLine $line): int
    {
        if (self::GROUP_COMPONENT !== $line->getJobGroup()) {
            return 0;
        }

        $runs = $line->getRuns();
        if (null === $runs || 0 === $runs) {
            return 0;
        }

        $deliveredRuns = 0;
        foreach ($line->getJobMatches() as $jobMatch) {
            if (CachedIndustryJob::STATUS_DELIVERED === $jobMatch->getStatus()) {
                $deliveredRuns += $jobMatch->getRuns();
            }
        }

        return intdiv($line->getRemainingQuantity() * min($deliveredRuns, $runs), $runs);
    }

    /**
     * @param array<int, int> $levelByTypeId
     */
    private static function levelOf(IndustryProjectBomLine $line, array $levelByTypeId): int
    {
        return $levelByTypeId[$line->getTypeId()]
            ?? throw new \UnexpectedValueException(\sprintf('Job line %s has no manufacturing level.', $line->getId()->toRfc4122()));
    }
}
