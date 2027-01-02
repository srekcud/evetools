<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry\Project;

use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectJobMatch;
use App\Entity\IndustryProjectPurchase;
use App\Entity\Sde\InvCategory;
use App\Entity\Sde\InvGroup;
use App\Entity\Sde\InvType;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-1852')]
final class ProjectBomReadCharacterizationTest extends WebTestCase
{
    use BuildsIshtarGroupProject;

    private const int COMPOSITE_TYPE_ID = 999_852_201;
    private const int BLUEPRINTLESS_TYPE_ID = 999_852_202;
    private const int ISHTAR_BLUEPRINT_TYPE_ID = 999_852_203;
    private const int RAM_LOW_OUTPUT_BLUEPRINT_TYPE_ID = 999_852_204;
    private const int RAM_HIGH_OUTPUT_BLUEPRINT_TYPE_ID = 999_852_205;
    private const int COMPOSITE_FORMULA_TYPE_ID = 999_852_206;
    private const int SDE_CATEGORY_ID = 999_852_207;
    private const int SDE_GROUP_ID = 999_852_208;

    public function testBomKeepsEveryLineWithItsPurchasesJobMatchesAndBlueprintNames(): void
    {
        $this->setUpIshtarGroupProject();
        $this->seedBlueprints();
        $componentComposite = $this->addJobLine($this->ishtarBatch, self::COMPOSITE_TYPE_ID, 'Composite', 'component', 2, 400, 0, 0, self::ISHTAR_TYPE_ID)->setActivityType('reaction');
        $ramComposite = $this->addJobLine($this->ishtarBatch, self::COMPOSITE_TYPE_ID, 'Composite', 'component', 7, 1_400, 0, 0, self::RAM_STARSHIP_TECH_TYPE_ID)->setActivityType('reaction');
        $blueprintless = $this->addJobLine($this->ishtarBatch, self::BLUEPRINTLESS_TYPE_ID, 'Blueprintless', 'component', 5, 5, 2, 4, self::ISHTAR_TYPE_ID);
        $deliveredRamJob = $this->linkJob($this->ramJobLine, 718_520_101, 1, 'delivered', 1_250.5);
        $activeRamJob = $this->linkJob($this->ramJobLine, 718_520_102, 2, 'active', 2_750.0);
        $ishtarJob = $this->linkJob($this->ishtarJobLine, 718_520_103, 2, 'active', 99_000.0);
        $ownerTritanium = $this->purchaseOn($this->tritaniumLine, 250, 4.15);
        $memberTritanium = $this->purchaseOn($this->tritaniumLine, 900, 4.05)->setBuyer($this->memberMembership);
        $memberMorphite = $this->purchaseOn($this->morphiteLine, 40, 18_250.0)->setBuyer($this->memberMembership);
        $this->em->flush();
        $uri = $this->projectUri($this->ishtarBatch).'/bom';
        $this->em->clear();
        $this->actAs($this->owner);

        $this->request('GET', $uri);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(
            [
                $this->materialRow($this->tritaniumLine, 34, 'Tritanium', [12_000, 0, 12_000, 0.0], [4.25, 51_000.0], [
                    $this->purchaseRow($ownerTritanium, $this->tritaniumLine, [250, 4.15, 1_037.5], true, 'Aria Solberg'),
                    $this->purchaseRow($memberTritanium, $this->tritaniumLine, [900, 4.05, 3_645.0], false, 'Brann Holt'),
                ], 1_150),
                $this->materialRow($this->nocxiumLine, 38, 'Nocxium', [600, 0, 600, 0.0], null, [], 0),
                $this->materialRow($this->morphiteLine, 11399, 'Morphite', [150, 3, 147, 2.0], [18_500.0, 2_775_000.0], [
                    $this->purchaseRow($memberMorphite, $this->morphiteLine, [40, 18_250.0, 730_000.0], false, 'Brann Holt'),
                ], 40),
                $this->jobRow($this->ramJobLine, 11478, 'R.A.M.- Starship Tech', [300, 0, 300, 0.0], 'unknown', 'component', 'manufacturing', 'R.A.M.- Starship Tech Blueprint', 12005, [10, 20, 3], false, [
                    $this->jobMatchRow($deliveredRamJob, $this->ramJobLine, 718_520_101, 1_250.5, 'delivered', 1),
                    $this->jobMatchRow($activeRamJob, $this->ramJobLine, 718_520_102, 2_750.0, 'active', 2),
                ], 3, [['participantId' => $this->idOf($this->memberMembership), 'characterName' => 'Brann Holt', 'quantity' => 3, 'isMine' => false]], 1),
                $this->jobRow($this->ishtarJobLine, 12005, 'Ishtar', [2, 2, 0, 100.0], 'none', 'final', 'manufacturing', 'Ishtar Blueprint', null, [4, 8, 2], true, [
                    $this->jobMatchRow($ishtarJob, $this->ishtarJobLine, 718_520_103, 99_000.0, 'active', 2),
                ], 2, []),
                $this->jobRow($componentComposite, self::COMPOSITE_TYPE_ID, 'Composite', [400, 0, 400, 0.0], 'unknown', 'component', 'reaction', 'Composite Reaction Formula', 12005, [0, 0, 2], false, [], 0, []),
                $this->jobRow($ramComposite, self::COMPOSITE_TYPE_ID, 'Composite', [1_400, 0, 1_400, 0.0], 'unknown', 'component', 'reaction', 'Composite Reaction Formula', 11478, [0, 0, 7], false, [], 0, []),
                $this->jobRow($blueprintless, self::BLUEPRINTLESS_TYPE_ID, 'Blueprintless', [5, 0, 5, 0.0], 'unknown', 'component', 'manufacturing', null, 12005, [2, 4, 5], false, [], 0, []),
            ],
            $this->normalisedBom(),
        );
    }

    private function materialRow(IndustryProjectBomLine $line, int $typeId, string $typeName, array $progress, ?array $estimate, array $purchases, int $purchasedQuantity): array
    {
        [$requiredQuantity, $fulfilledQuantity, $remainingQuantity, $fulfillmentPercent] = $progress;

        return [
            'id' => $this->idOf($line),
            'typeId' => $typeId,
            'typeName' => $typeName,
            'requiredQuantity' => $requiredQuantity,
            'fulfilledQuantity' => $fulfilledQuantity,
            'remainingQuantity' => $remainingQuantity,
            'safetyMarginQuantity' => 0,
            'fulfillmentPercent' => $fulfillmentPercent,
            'containerQuantity' => null,
            'containerStockState' => 'unknown',
            'estimatedPrice' => null === $estimate ? null : $estimate[0],
            'launchPrice' => null,
            'unclaimedQuantity' => null,
            'unclaimedValue' => null,
            'estimatedTotal' => null === $estimate ? null : $estimate[1],
            'estimatedPriceSource' => null === $estimate ? null : ['market' => 'jita', 'side' => 'sell', 'method' => 'percentile', 'coveragePercent' => null, 'percentile' => 5.0],
            'isJob' => false,
            'jobGroup' => null,
            'activityType' => null,
            'blueprintName' => null,
            'parentTypeId' => null,
            'meLevel' => null,
            'teLevel' => null,
            'runs' => null,
            'expectedBlueprintCopies' => null,
            'inventionConfidence' => null,
            'isFulfilled' => false,
            'jobMatches' => [],
            'matchedRuns' => 0,
            'deliveredRuns' => 0,
            'purchases' => $purchases,
            'purchasedQuantity' => $purchasedQuantity,
            'reservations' => [],
            'pendingContributions' => [],
            'reservedQuantity' => 0,
            'freeQuantity' => $remainingQuantity,
        ];
    }

    private function jobRow(IndustryProjectBomLine $line, int $typeId, string $typeName, array $progress, string $containerStockState, string $jobGroup, string $activityType, ?string $blueprintName, ?int $parentTypeId, array $efficiencyAndRuns, bool $isFulfilled, array $jobMatches, int $matchedRuns, array $pendingContributions, int $deliveredRuns = 0): array
    {
        [$requiredQuantity, $fulfilledQuantity, $remainingQuantity, $fulfillmentPercent] = $progress;
        [$meLevel, $teLevel, $runs] = $efficiencyAndRuns;

        return [
            'id' => $this->idOf($line),
            'typeId' => $typeId,
            'typeName' => $typeName,
            'requiredQuantity' => $requiredQuantity,
            'fulfilledQuantity' => $fulfilledQuantity,
            'remainingQuantity' => $remainingQuantity,
            'safetyMarginQuantity' => 0,
            'fulfillmentPercent' => $fulfillmentPercent,
            'containerQuantity' => null,
            'containerStockState' => $containerStockState,
            'estimatedPrice' => null,
            'launchPrice' => null,
            'unclaimedQuantity' => null,
            'unclaimedValue' => null,
            'estimatedTotal' => null,
            'estimatedPriceSource' => null,
            'isJob' => true,
            'jobGroup' => $jobGroup,
            'activityType' => $activityType,
            'blueprintName' => $blueprintName,
            'parentTypeId' => $parentTypeId,
            'meLevel' => $meLevel,
            'teLevel' => $teLevel,
            'runs' => $runs,
            'expectedBlueprintCopies' => null,
            'inventionConfidence' => null,
            'isFulfilled' => $isFulfilled,
            'jobMatches' => $jobMatches,
            'matchedRuns' => $matchedRuns,
            'deliveredRuns' => $deliveredRuns,
            'purchases' => [],
            'purchasedQuantity' => 0,
            'reservations' => [],
            'pendingContributions' => $pendingContributions,
            'reservedQuantity' => 0,
            'freeQuantity' => $remainingQuantity,
        ];
    }

    private function purchaseRow(IndustryProjectPurchase $purchase, IndustryProjectBomLine $line, array $amounts, bool $isMine, string $buyerName): array
    {
        [$quantity, $unitPrice, $totalPrice] = $amounts;

        return [
            'id' => (string) $purchase->getId(),
            'bomLineId' => $this->idOf($line),
            'typeId' => $line->getTypeId(),
            'quantity' => $quantity,
            'unitPrice' => $unitPrice,
            'totalPrice' => $totalPrice,
            'source' => 'manual',
            'transactionId' => null,
            'createdAt' => $purchase->getCreatedAt()->format('c'),
            'isMine' => $isMine,
            'buyerName' => $buyerName,
        ];
    }

    private function jobMatchRow(IndustryProjectJobMatch $match, IndustryProjectBomLine $line, int $esiJobId, float $cost, string $status, int $runs): array
    {
        return [
            'id' => (string) $match->getId(),
            'bomLineId' => $this->idOf($line),
            'esiJobId' => $esiJobId,
            'cost' => $cost,
            'status' => $status,
            'startDate' => '2026-10-29T08:00:00+00:00',
            'endDate' => '2026-10-30T08:00:00+00:00',
            'runs' => $runs,
            'successfulRuns' => null,
            'characterName' => 'Aria Solberg',
            'matchedAt' => '2026-10-29T09:00:00+00:00',
            'facilityId' => null,
            'facilityName' => null,
            'manual' => true,
            'matchSignals' => null,
            'locations' => null,
        ];
    }

    private function normalisedBom(): array
    {
        $lines = $this->responseJson();
        foreach ($lines as &$line) {
            $line['jobMatches'] = $this->rowsSortedBy('esiJobId', $line['jobMatches']);
            $line['purchases'] = $this->rowsSortedBy('quantity', $line['purchases']);
        }
        unset($line);
        usort($lines, static fn (array $left, array $right): int => [$left['typeId'], $left['requiredQuantity']] <=> [$right['typeId'], $right['requiredQuantity']]);

        return $lines;
    }

    private function seedBlueprints(): void
    {
        $category = (new InvCategory())->setCategoryId(self::SDE_CATEGORY_ID)->setCategoryName('Blueprint');
        $group = (new InvGroup())->setGroupId(self::SDE_GROUP_ID)->setGroupName('Blueprints')->setCategory($category);
        $this->em->persist($category);
        $this->em->persist($group);
        foreach ([
            self::ISHTAR_BLUEPRINT_TYPE_ID => 'Ishtar Blueprint',
            self::RAM_LOW_OUTPUT_BLUEPRINT_TYPE_ID => 'R.A.M.- Starship Tech Test Blueprint',
            self::RAM_HIGH_OUTPUT_BLUEPRINT_TYPE_ID => 'R.A.M.- Starship Tech Blueprint',
            self::COMPOSITE_FORMULA_TYPE_ID => 'Composite Reaction Formula',
        ] as $typeId => $typeName) {
            $this->em->persist((new InvType())->setTypeId($typeId)->setTypeName($typeName)->setGroup($group));
        }
        $this->em->flush();
        foreach ([
            [self::ISHTAR_BLUEPRINT_TYPE_ID, 1, self::ISHTAR_TYPE_ID, 1],
            [self::RAM_LOW_OUTPUT_BLUEPRINT_TYPE_ID, 1, self::RAM_STARSHIP_TECH_TYPE_ID, 1],
            [self::RAM_HIGH_OUTPUT_BLUEPRINT_TYPE_ID, 1, self::RAM_STARSHIP_TECH_TYPE_ID, self::RAM_UNITS_PER_RUN],
            [self::COMPOSITE_FORMULA_TYPE_ID, 11, self::COMPOSITE_TYPE_ID, 200],
        ] as [$blueprintTypeId, $activityId, $productTypeId, $outputPerRun]) {
            $this->em->getConnection()->insert('sde_industry_blueprints', ['type_id' => $blueprintTypeId, 'max_production_limit' => 200]);
            $this->em->getConnection()->insert('sde_industry_activities', ['type_id' => $blueprintTypeId, 'activity_id' => $activityId, 'time' => 900]);
            $this->em->getConnection()->insert('sde_industry_activity_products', [
                'type_id' => $blueprintTypeId,
                'activity_id' => $activityId,
                'product_type_id' => $productTypeId,
                'quantity' => $outputPerRun,
            ]);
        }
    }

    private function linkJob(IndustryProjectBomLine $line, int $esiJobId, int $runs, string $status, float $cost): IndustryProjectJobMatch
    {
        $link = (new IndustryProjectJobMatch())
            ->setEsiJobId($esiJobId)
            ->setRuns($runs)
            ->setStatus($status)
            ->setCost($cost)
            ->setManual(true)
            ->setCharacterName('Aria Solberg')
            ->setStartDate(new \DateTimeImmutable('2026-10-29T08:00:00+00:00'))
            ->setEndDate(new \DateTimeImmutable('2026-10-30T08:00:00+00:00'))
            ->setMatchedAt(new \DateTimeImmutable('2026-10-29T09:00:00+00:00'));
        $line->addJobMatch($link);
        $this->em->persist($link);

        return $link;
    }

    private function purchaseOn(IndustryProjectBomLine $line, int $quantity, float $unitPrice): IndustryProjectPurchase
    {
        $purchase = (new IndustryProjectPurchase())
            ->setTypeId($line->getTypeId())
            ->setQuantity($quantity)
            ->setUnitPrice($unitPrice)
            ->setTotalPrice($quantity * $unitPrice)
            ->setSource('manual');
        $line->addPurchase($purchase);
        $this->em->persist($purchase);

        return $purchase;
    }
}
