<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Industry\Application\OreMixDirectLine;
use App\Industry\Application\OreMixMineralsPlan;
use App\Industry\Application\OreMixOreLine;
use App\Industry\Application\OreMixPurchase;
use App\Industry\Application\OreMixSurplusLine;
use App\Industry\Domain\Cost;
use App\Industry\Domain\Isk;
use App\Service\Industry\MissingDataPresenter;
use App\Service\Industry\PartialPricePresenter;

final class MineralPlanPresenter
{
    private const int DISPLAYED_DECIMALS = 2;

    /**
     * @return array{deliveredCost: ?float, volume: ?float, missingData: list<array{reason: string, typeId: ?int}>}
     */
    public static function mineralsOf(OreMixMineralsPlan $minerals): array
    {
        return [
            'deliveredCost' => self::rounded($minerals->deliveredCost),
            'volume' => self::roundedVolume($minerals->volume),
            'missingData' => MissingDataPresenter::of($minerals->deliveredCost),
        ];
    }

    /**
     * @param array<int, string> $typeNames by typeId
     *
     * @return array<string, mixed>
     */
    public static function oreMixOf(OreMixPurchase $purchase, array $typeNames): array
    {
        return [
            'deliveredCost' => self::rounded($purchase->deliveredCost),
            'volume' => self::roundedVolume($purchase->volume),
            'refineryTax' => self::roundedIsk($purchase->refineryTax),
            'excludesRefineryTax' => $purchase->excludesRefineryTax,
            'missingData' => MissingDataPresenter::of($purchase->deliveredCost),
            'warnings' => PartialPricePresenter::of($purchase->deliveredCost),
            'ores' => array_map(self::oreLineOf(...), $purchase->ores),
            'direct' => array_map(static fn (OreMixDirectLine $line): array => self::directLineOf($line, $typeNames[$line->typeId] ?? null), $purchase->direct),
            'surplus' => array_map(static fn (OreMixSurplusLine $line): array => self::surplusLineOf($line, $typeNames[$line->typeId] ?? null), $purchase->surplus),
            'surplusValue' => self::roundedIsk($purchase->surplusValue),
            'indicativeNetCost' => self::roundedIsk($purchase->indicativeNetCost),
        ];
    }

    /**
     * @param list<int>          $skillTypeIds
     * @param array<int, string> $typeNames by typeId
     *
     * @return list<array{skillTypeId: int, skillName: ?string}>
     */
    public static function unknownFamiliesOf(array $skillTypeIds, array $typeNames): array
    {
        return array_map(
            static fn (int $skillTypeId): array => ['skillTypeId' => $skillTypeId, 'skillName' => $typeNames[$skillTypeId] ?? null],
            $skillTypeIds,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function oreLineOf(OreMixOreLine $line): array
    {
        return [
            'typeId' => $line->typeId,
            'typeName' => $line->typeName,
            'lots' => $line->lots,
            'quantity' => $line->quantity,
            'volume' => self::roundedVolume($line->volume),
            'deliveredCost' => self::rounded($line->deliveredCost),
            'market' => $line->market->value,
            'structureFallback' => $line->structureFallback,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function directLineOf(OreMixDirectLine $line, ?string $typeName): array
    {
        return [
            'typeId' => $line->typeId,
            'typeName' => $typeName,
            'quantity' => $line->quantity,
            'deliveredCost' => self::rounded($line->deliveredCost),
            'market' => $line->market->value,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function surplusLineOf(OreMixSurplusLine $line, ?string $typeName): array
    {
        return [
            'typeId' => $line->typeId,
            'typeName' => $typeName,
            'quantity' => $line->quantity,
            'jitaBuyValue' => self::roundedIsk($line->jitaBuyValue),
        ];
    }

    private static function rounded(Cost $cost): ?float
    {
        return $cost->isKnown() ? round($cost->amount()->amount, self::DISPLAYED_DECIMALS) : null;
    }

    private static function roundedIsk(?Isk $amount): ?float
    {
        return null === $amount ? null : round($amount->amount, self::DISPLAYED_DECIMALS);
    }

    private static function roundedVolume(?float $volume): ?float
    {
        return null === $volume ? null : round($volume, self::DISPLAYED_DECIMALS);
    }
}
