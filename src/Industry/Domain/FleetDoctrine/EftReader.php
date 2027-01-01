<?php

declare(strict_types=1);

namespace App\Industry\Domain\FleetDoctrine;

final class EftReader
{
    private const int MAXIMUM_LINE_LENGTH = 255;
    private const int MAXIMUM_LINE_QUANTITY = 1_000_000;
    private const string HEADER_PATTERN = '/^\[([^,\]]+),(.+)\]$/';
    private const string EMPTY_SLOT_PATTERN = '/^\[Empty .+ slot\]$/i';
    private const string OFFLINE_SUFFIX_PATTERN = '/^(.*?)\s*\/OFFLINE$/i';
    private const string QUANTITY_PATTERN = '/^(.+?)\s+x(\d+)$/';

    /**
     * @return list<EftFit>
     *
     * @throws InvalidEft
     */
    public static function read(string $eft): array
    {
        $blocks = self::blocksOf($eft);
        if ([] === $blocks) {
            throw new InvalidEft('The text holds no fit header such as "[Rifter, My fit]".');
        }

        return array_map(self::fitOf(...), $blocks);
    }

    /**
     * @return list<list<string>>
     */
    private static function blocksOf(string $eft): array
    {
        $blocks = [];
        foreach (preg_split('/\R/', $eft) ?: [] as $rawLine) {
            $line = trim($rawLine);
            if (\strlen($line) > self::MAXIMUM_LINE_LENGTH) {
                throw new InvalidEft(\sprintf('A line of the text is longer than %d characters.', self::MAXIMUM_LINE_LENGTH));
            }
            if (1 === preg_match(self::HEADER_PATTERN, $line)) {
                $blocks[] = [$line];
                continue;
            }
            if ([] === $blocks) {
                if ('' !== $line) {
                    throw new InvalidEft('The text holds lines before the first fit header.');
                }
                continue;
            }
            $blocks[array_key_last($blocks)][] = rtrim($rawLine);
        }

        return $blocks;
    }

    /**
     * @param list<string> $block
     */
    private static function fitOf(array $block): EftFit
    {
        $header = $block[0];
        preg_match(self::HEADER_PATTERN, $header, $parts);
        $lines = [];
        foreach (\array_slice($block, 1) as $rawLine) {
            array_push($lines, ...self::linesOf($rawLine));
        }

        return new EftFit(self::normalised($parts[1]), self::normalised($parts[2]), rtrim(implode("\n", $block)), $lines);
    }

    /**
     * @return list<EftLine>
     */
    private static function linesOf(string $rawLine): array
    {
        $line = trim($rawLine);
        if ('' === $line || 1 === preg_match(self::EMPTY_SLOT_PATTERN, $line)) {
            return [];
        }

        if (1 === preg_match(self::OFFLINE_SUFFIX_PATTERN, $line, $offline)) {
            $line = $offline[1];
        }
        if (1 === preg_match(self::QUANTITY_PATTERN, $line, $quantity)) {
            $count = (int) $quantity[2];
            if ($count > self::MAXIMUM_LINE_QUANTITY) {
                throw new InvalidEft(\sprintf('A line asks for more than %d items.', self::MAXIMUM_LINE_QUANTITY));
            }

            return [new EftLine(self::normalised($quantity[1]), EftLineKind::Quantity, $count)];
        }

        $separator = strpos($line, ',');
        if (false !== $separator) {
            $module = self::normalised(substr($line, 0, $separator));
            $charge = self::normalised(substr($line, $separator + 1));
            if ('' !== $module && '' !== $charge) {
                return [new EftLine($module, EftLineKind::Module), new EftLine($charge, EftLineKind::Charge)];
            }
        }

        return [new EftLine(self::normalised($line), EftLineKind::Module)];
    }

    private static function normalised(string $name): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $name));
    }
}
