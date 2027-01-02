<?php

declare(strict_types=1);

namespace App\Industry\Domain\FleetDoctrine;

final class EftWriter
{
    private const array SLOT_FLAG_PREFIXES = ['LoSlot', 'MedSlot', 'HiSlot', 'RigSlot', 'SubSystemSlot', 'ServiceSlot'];
    private const array QUANTITY_FLAGS = ['DroneBay', 'FighterBay', 'Cargo'];
    private const string INVALID_FLAG = 'Invalid';

    /**
     * @param list<array{flag: string, typeName: string, isCharge: bool, quantity: int}> $items
     */
    public static function write(string $hullName, string $fitName, array $items): string
    {
        $blocks = [];
        foreach (self::SLOT_FLAG_PREFIXES as $prefix) {
            $blocks[] = self::slotBlock($prefix, $items);
        }
        $blocks[] = self::invalidBlock($items);
        foreach (self::QUANTITY_FLAGS as $flag) {
            $blocks[] = self::quantityBlock($flag, $items);
        }

        $body = implode("\n\n", array_map(
            static fn (array $lines): string => implode("\n", $lines),
            array_filter($blocks, static fn (array $lines): bool => [] !== $lines),
        ));
        $header = '['.self::singleLine($hullName).', '.self::singleLine($fitName).']';

        return '' === $body ? $header : $header."\n".$body;
    }

    /**
     * @param list<array{flag: string, typeName: string, isCharge: bool, quantity: int}> $items
     *
     * @return list<string>
     */
    private static function slotBlock(string $prefix, array $items): array
    {
        $modulesByIndex = [];
        $chargesByFlag = [];
        foreach ($items as $item) {
            $index = self::slotIndex($prefix, $item['flag']);
            if (null === $index) {
                continue;
            }
            if ($item['isCharge']) {
                $chargesByFlag[$item['flag']] = $item['typeName'];
                continue;
            }
            $modulesByIndex[$index][] = $item;
        }
        ksort($modulesByIndex);

        $lines = [];
        foreach ($modulesByIndex as $modulesOfSlot) {
            foreach ($modulesOfSlot as $position => $module) {
                $charge = 0 === $position ? ($chargesByFlag[$module['flag']] ?? null) : null;
                $lines[] = null === $charge ? $module['typeName'] : $module['typeName'].', '.$charge;
            }
        }

        return $lines;
    }

    private static function singleLine(string $name): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $name));
    }

    private static function slotIndex(string $prefix, string $flag): ?int
    {
        if (1 !== preg_match('/^'.$prefix.'(\d+)$/', $flag, $matches)) {
            return null;
        }

        return (int) $matches[1];
    }

    /**
     * @param list<array{flag: string, typeName: string, isCharge: bool, quantity: int}> $items
     *
     * @return list<string>
     */
    private static function invalidBlock(array $items): array
    {
        $lines = [];
        foreach ($items as $item) {
            if (self::INVALID_FLAG === $item['flag']) {
                $lines[] = $item['typeName'];
            }
        }

        return $lines;
    }

    /**
     * @param list<array{flag: string, typeName: string, isCharge: bool, quantity: int}> $items
     *
     * @return list<string>
     */
    private static function quantityBlock(string $flag, array $items): array
    {
        $lines = [];
        foreach ($items as $item) {
            if ($flag === $item['flag']) {
                $lines[] = $item['typeName'].' x'.$item['quantity'];
            }
        }

        return $lines;
    }
}
