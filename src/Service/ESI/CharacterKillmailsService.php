<?php

declare(strict_types=1);

namespace App\Service\ESI;

use App\Dto\CharacterKillmail;
use App\Dto\RecentCharacterKillmails;
use App\Entity\Character;
use App\Exception\EsiApiException;
use App\Exception\EveAuthRequiredException;
use App\Service\ESI\Dto\EsiBatchRequest;

class CharacterKillmailsService
{
    public const int MAXIMUM_KILLMAILS = 50;

    private const int INCOMPLETE_ROW_STATUS_CODE = 502;

    public function __construct(
        private readonly EsiClient $esiClient,
    ) {
    }

    /**
     * @throws EveAuthRequiredException
     * @throws EsiApiException
     */
    public function getRecent(Character $character): RecentCharacterKillmails
    {
        $token = $character->getEveToken() ?? throw new EveAuthRequiredException((string) $character->getEveCharacterId());
        $listEndpoint = '/characters/' . $character->getEveCharacterId() . '/killmails/recent/';

        $references = [];
        foreach ($this->esiClient->getWithCache($listEndpoint, $token) as $row) {
            if (!\is_array($row)) {
                throw $this->incompleteRow('row', $listEndpoint);
            }
            $references[$this->integerField($row, 'killmail_id', $listEndpoint)] = $this->stringField($row, 'killmail_hash', $listEndpoint);
        }
        krsort($references);

        $olderKillmailsMayExist = \count($references) >= self::MAXIMUM_KILLMAILS;
        $endpointByKillmailId = [];
        foreach (\array_slice($references, 0, self::MAXIMUM_KILLMAILS, true) as $killmailId => $hash) {
            $endpointByKillmailId[$killmailId] = '/killmails/' . $killmailId . '/' . $hash . '/';
        }

        $this->esiClient->prefetch(array_values(array_map(
            static fn (string $endpoint): EsiBatchRequest => new EsiBatchRequest($endpoint, null),
            $endpointByKillmailId,
        )));

        $killmails = [];
        foreach ($endpointByKillmailId as $killmailId => $endpoint) {
            $killmails[] = $this->killmailOf($killmailId, $this->esiClient->getWithCache($endpoint), $endpoint);
        }

        return new RecentCharacterKillmails($killmails, $olderKillmailsMayExist);
    }

    /**
     * @param array<mixed> $row
     */
    private function killmailOf(int $killmailId, array $row, string $endpoint): CharacterKillmail
    {
        $victim = $row['victim'] ?? null;
        if (!\is_array($victim)) {
            throw $this->incompleteRow('victim', $endpoint);
        }

        $victimCharacterId = $victim['character_id'] ?? null;
        if (null !== $victimCharacterId && !\is_int($victimCharacterId)) {
            throw $this->incompleteRow('victim.character_id', $endpoint);
        }

        try {
            $killedAt = new \DateTimeImmutable($this->stringField($row, 'killmail_time', $endpoint));
        } catch (\DateMalformedStringException) {
            throw $this->incompleteRow('killmail_time', $endpoint);
        }

        return new CharacterKillmail($killmailId, $killedAt, $victimCharacterId, $this->integerField($victim, 'ship_type_id', $endpoint));
    }

    /**
     * @param array<mixed> $row
     */
    private function integerField(array $row, string $field, string $endpoint): int
    {
        $value = $row[$field] ?? null;

        return \is_int($value) ? $value : throw $this->incompleteRow($field, $endpoint);
    }

    /**
     * @param array<mixed> $row
     */
    private function stringField(array $row, string $field, string $endpoint): string
    {
        $value = $row[$field] ?? null;

        return \is_string($value) ? $value : throw $this->incompleteRow($field, $endpoint);
    }

    private function incompleteRow(string $field, string $endpoint): EsiApiException
    {
        return EsiApiException::fromResponse(
            self::INCOMPLETE_ROW_STATUS_CODE,
            \sprintf('ESI killmail row has a missing or invalid "%s"', $field),
            $endpoint,
        );
    }
}
