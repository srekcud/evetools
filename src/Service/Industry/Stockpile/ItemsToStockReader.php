<?php

declare(strict_types=1);

namespace App\Service\Industry\Stockpile;

use App\Entity\FleetDoctrine;
use App\Industry\Domain\FleetDoctrine\EftFit;
use App\Industry\Domain\FleetDoctrine\EftReader;
use App\Industry\Domain\FleetDoctrine\InvalidEft;
use App\Service\ItemParserService;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final readonly class ItemsToStockReader
{
    public const int MAXIMUM_TARGET_QUANTITY = 2_000_000_000;

    public function __construct(private ItemParserService $itemParser)
    {
    }

    /**
     * @throws UnprocessableEntityHttpException
     */
    public function fromEft(string $eft, int $multiplier): ItemsToStock
    {
        return $this->stockOf($this->needsOfFits($this->fitsOf($eft)), $multiplier);
    }

    /**
     * @throws UnprocessableEntityHttpException
     */
    public function fromMultibuy(string $text, int $multiplier): ItemsToStock
    {
        return $this->stockOf($this->itemParser->parseItemList($text), $multiplier);
    }

    /**
     * @throws UnprocessableEntityHttpException
     */
    public function fromDoctrine(FleetDoctrine $doctrine, int $multiplier): ItemsToStock
    {
        $fits = [];
        foreach ($doctrine->getFits() as $fit) {
            array_push($fits, ...$this->fitsOf($fit->getEft()));
        }

        return $this->stockOf($this->needsOfFits($fits), $multiplier);
    }

    /**
     * @return list<EftFit>
     */
    private function fitsOf(string $eft): array
    {
        try {
            return EftReader::read($eft);
        } catch (InvalidEft $invalidEft) {
            throw new UnprocessableEntityHttpException($invalidEft->getMessage(), $invalidEft);
        }
    }

    /**
     * @param list<EftFit> $fits
     *
     * @return list<array{name: string, quantity: int}>
     */
    private function needsOfFits(array $fits): array
    {
        $needs = [];
        foreach ($fits as $fit) {
            array_push($needs, ...$fit->stockNeeds());
        }

        return $needs;
    }

    /**
     * @param list<array{name: string, quantity: int}> $needs
     */
    private function stockOf(array $needs, int $multiplier): ItemsToStock
    {
        $resolved = $this->itemParser->resolveItemNames($needs);

        $quantityByTypeId = [];
        $nameByTypeId = [];
        foreach ($resolved['found'] as $item) {
            $scaled = $this->scaled($item['quantity'], $multiplier);
            $quantityByTypeId[$item['typeId']] = ($quantityByTypeId[$item['typeId']] ?? 0) + $scaled;
            $nameByTypeId[$item['typeId']] = $item['typeName'];
        }

        $items = [];
        foreach ($quantityByTypeId as $typeId => $quantity) {
            if ($quantity > self::MAXIMUM_TARGET_QUANTITY) {
                throw new UnprocessableEntityHttpException(\sprintf('%s would need more than %d items.', $nameByTypeId[$typeId], self::MAXIMUM_TARGET_QUANTITY));
            }
            $items[] = ['typeId' => $typeId, 'typeName' => $nameByTypeId[$typeId], 'quantity' => $quantity];
        }

        return new ItemsToStock($items, array_values(array_unique($resolved['notFound'])));
    }

    private function scaled(int|float $quantity, int $multiplier): int
    {
        if ($quantity > intdiv(self::MAXIMUM_TARGET_QUANTITY, $multiplier)) {
            throw new UnprocessableEntityHttpException(\sprintf('A line asks for more than %d items once multiplied by %d.', self::MAXIMUM_TARGET_QUANTITY, $multiplier));
        }

        return (int) $quantity * $multiplier;
    }
}
