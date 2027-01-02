<?php

declare(strict_types=1);

namespace App\Service\ESI;

use App\Dto\CharacterFitting;
use App\Dto\CharacterFittingItem;
use App\Entity\Character;
use App\Exception\EsiApiException;
use App\Exception\EveAuthRequiredException;

class CharacterFittingsService
{
    private const int INCOMPLETE_ROW_STATUS_CODE = 502;
    private const string SLOT_FLAG_PATTERN = '/^(LoSlot|MedSlot|HiSlot|RigSlot|SubSystemSlot|ServiceSlot)[0-7]$/';
    private const array NON_SLOT_FLAGS = ['Cargo', 'DroneBay', 'FighterBay', 'Invalid'];

    public function __construct(
        private readonly EsiClient $esiClient,
    ) {
    }

    /**
     * @return list<CharacterFitting>
     *
     * @throws EveAuthRequiredException
     * @throws EsiApiException
     */
    public function getFittings(Character $character): array
    {
        $token = $character->getEveToken() ?? throw new EveAuthRequiredException((string) $character->getEveCharacterId());
        $endpoint = '/characters/' . $character->getEveCharacterId() . '/fittings/';

        $fittings = [];
        foreach ($this->esiClient->getWithCache($endpoint, $token) as $row) {
            if (!\is_array($row)) {
                throw $this->incompleteRow('row', $endpoint);
            }
            $fittings[] = $this->toFitting($row, $endpoint);
        }

        return $fittings;
    }

    /** @param array<mixed> $row */
    private function toFitting(array $row, string $endpoint): CharacterFitting
    {
        $items = $row['items'] ?? null;
        if (!\is_array($items)) {
            throw $this->incompleteRow('items', $endpoint);
        }

        return new CharacterFitting(
            $this->integerField($row, 'fitting_id', $endpoint),
            $this->stringField($row, 'name', $endpoint),
            $this->integerField($row, 'ship_type_id', $endpoint),
            array_values(array_map(fn (mixed $item): CharacterFittingItem => $this->toItem($item, $endpoint), $items)),
        );
    }

    private function toItem(mixed $item, string $endpoint): CharacterFittingItem
    {
        if (!\is_array($item)) {
            throw $this->incompleteRow('item', $endpoint);
        }
        $flag = $this->stringField($item, 'flag', $endpoint);
        if (!\in_array($flag, self::NON_SLOT_FLAGS, true) && 1 !== preg_match(self::SLOT_FLAG_PATTERN, $flag)) {
            throw $this->incompleteRow('flag', $endpoint);
        }

        return new CharacterFittingItem(
            $this->integerField($item, 'type_id', $endpoint),
            $flag,
            $this->integerField($item, 'quantity', $endpoint),
        );
    }

    /** @param array<mixed> $row */
    private function integerField(array $row, string $field, string $endpoint): int
    {
        $value = $row[$field] ?? null;

        return \is_int($value) ? $value : throw $this->incompleteRow($field, $endpoint);
    }

    /** @param array<mixed> $row */
    private function stringField(array $row, string $field, string $endpoint): string
    {
        $value = $row[$field] ?? null;

        return \is_string($value) ? $value : throw $this->incompleteRow($field, $endpoint);
    }

    private function incompleteRow(string $field, string $endpoint): EsiApiException
    {
        return EsiApiException::fromResponse(
            self::INCOMPLETE_ROW_STATUS_CODE,
            \sprintf('ESI character fitting row has a missing or invalid "%s"', $field),
            $endpoint,
        );
    }
}
