<?php

declare(strict_types=1);

namespace App\Service\ESI;

use App\Dto\CharacterNotification;
use App\Entity\Character;
use App\Exception\EsiApiException;
use App\Exception\EveAuthRequiredException;

class CharacterNotificationsService
{
    private const int INCOMPLETE_ROW_STATUS_CODE = 502;

    public function __construct(
        private readonly EsiClient $esiClient,
    ) {
    }

    /**
     * @throws EveAuthRequiredException
     * @throws EsiApiException
     *
     * @return list<CharacterNotification>
     */
    public function getNotifications(Character $character): array
    {
        $token = $character->getEveToken() ?? throw new EveAuthRequiredException((string) $character->getEveCharacterId());
        $endpoint = '/characters/' . $character->getEveCharacterId() . '/notifications/';

        $notifications = [];
        foreach ($this->esiClient->getWithCache($endpoint, $token) as $row) {
            if (!\is_array($row)) {
                throw $this->incompleteRow('row', $endpoint);
            }
            $notifications[] = new CharacterNotification(
                $this->integerField($row, 'notification_id', $endpoint),
                $this->stringField($row, 'type', $endpoint),
                $this->stringField($row, 'text', $endpoint),
                $this->stringField($row, 'timestamp', $endpoint),
            );
        }

        return $notifications;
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
            \sprintf('ESI character notification row has a missing or invalid "%s"', $field),
            $endpoint,
        );
    }
}
