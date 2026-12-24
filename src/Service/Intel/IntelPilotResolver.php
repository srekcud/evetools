<?php

declare(strict_types=1);

namespace App\Service\Intel;

use App\Exception\EsiApiException;
use App\Service\ESI\EsiClient;
use Psr\Cache\CacheItemPoolInterface;

final readonly class IntelPilotResolver
{
    public const int MAXIMUM_NAMES = 50;

    private const string IDS_ENDPOINT = '/universe/ids/';
    private const string AFFILIATION_ENDPOINT = '/characters/affiliation/';
    private const string NAMES_ENDPOINT = '/universe/names/';
    private const string CACHE_KEY_PREFIX = 'intel_pilot_';
    private const string ID_CACHE_KEY_PREFIX = 'intel_pilot_id_';
    private const string CHARACTER_CATEGORY = 'character';
    private const int HTTP_NOT_FOUND = 404;
    private const int CACHE_LIFETIME_SECONDS = 3600;

    public function __construct(
        private EsiClient $esiClient,
        private CacheItemPoolInterface $cache,
    ) {
    }

    /**
     * @param array<string> $names
     *
     * @return list<array{name: string, characterId: int, corporationId: int, corporationName: string, allianceId: int|null, allianceName: string|null}>
     */
    public function resolve(array $names): array
    {
        if (self::MAXIMUM_NAMES < \count($names)) {
            throw new \InvalidArgumentException(\sprintf('At most %d names can be resolved at once', self::MAXIMUM_NAMES));
        }

        $namesByKey = [];
        foreach ($names as $name) {
            $namesByKey[self::cacheKey($name)] ??= $name;
        }

        $pilotsByKey = [];
        $missingNamesByKey = [];
        foreach ($this->cache->getItems(array_keys($namesByKey)) as $key => $item) {
            if ($item->isHit()) {
                $pilotsByKey[$key] = $item->get();
            } else {
                $missingNamesByKey[$key] = $namesByKey[$key];
            }
        }

        foreach ($this->lookUp(array_values($missingNamesByKey)) as $pilot) {
            $item = $this->cache->getItem(self::cacheKey($pilot['name']));
            $item->set($pilot)->expiresAfter(self::CACHE_LIFETIME_SECONDS);
            $this->cache->save($item);
            $pilotsByKey[self::cacheKey($pilot['name'])] = $pilot;
        }

        $pilots = [];
        foreach (array_keys($namesByKey) as $key) {
            if (isset($pilotsByKey[$key])) {
                $pilots[] = $pilotsByKey[$key];
            }
        }

        return $pilots;
    }

    /**
     * @return array{name: string, characterId: int, corporationId: int, corporationName: string, allianceId: int|null, allianceName: string|null}|null
     */
    public function resolveById(int $characterId): ?array
    {
        $item = $this->cache->getItem(self::ID_CACHE_KEY_PREFIX.$characterId);
        if ($item->isHit()) {
            return $item->get();
        }

        $characterName = $this->characterName($characterId);
        if (null === $characterName) {
            return null;
        }

        $pilot = $this->describe([$characterId => $characterName])[0];
        $item->set($pilot)->expiresAfter(self::CACHE_LIFETIME_SECONDS);
        $this->cache->save($item);

        return $pilot;
    }

    /**
     * @param list<int> $characterIds
     *
     * @return array<int, array{corporationId: int, allianceId: int|null}>
     */
    public function affiliationsOf(array $characterIds): array
    {
        if ([] === $characterIds) {
            return [];
        }

        try {
            $response = $this->esiClient->post(self::AFFILIATION_ENDPOINT, $characterIds, null);
        } catch (EsiApiException $exception) {
            if (self::HTTP_NOT_FOUND === $exception->statusCode) {
                return [];
            }

            throw $exception;
        }

        return $this->affiliations($response);
    }

    /**
     * @param list<string> $names
     *
     * @return list<array{name: string, characterId: int, corporationId: int, corporationName: string, allianceId: int|null, allianceName: string|null}>
     */
    private function lookUp(array $names): array
    {
        if ([] === $names) {
            return [];
        }

        $characterNamesById = $this->recognisedCharacters($this->esiClient->post(self::IDS_ENDPOINT, $names, null));

        return $this->describe($characterNamesById);
    }

    private function characterName(int $characterId): ?string
    {
        try {
            $response = $this->esiClient->post(self::NAMES_ENDPOINT, [$characterId], null);
        } catch (EsiApiException $exception) {
            if (self::HTTP_NOT_FOUND === $exception->statusCode) {
                return null;
            }

            throw $exception;
        }

        foreach ($response as $entry) {
            if (self::integerField($entry, 'id', self::NAMES_ENDPOINT) === $characterId && self::CHARACTER_CATEGORY === self::stringField($entry, 'category', self::NAMES_ENDPOINT)) {
                return self::stringField($entry, 'name', self::NAMES_ENDPOINT);
            }
        }

        return null;
    }

    /**
     * @param array<int, string> $characterNamesById
     *
     * @return list<array{name: string, characterId: int, corporationId: int, corporationName: string, allianceId: int|null, allianceName: string|null}>
     */
    private function describe(array $characterNamesById): array
    {
        if ([] === $characterNamesById) {
            return [];
        }

        $affiliationsByCharacterId = $this->affiliationsOf(array_keys($characterNamesById));
        $entityIds = [];
        foreach ($affiliationsByCharacterId as $affiliation) {
            $entityIds[$affiliation['corporationId']] = true;
            if (null !== $affiliation['allianceId']) {
                $entityIds[$affiliation['allianceId']] = true;
            }
        }
        $entityNamesById = $this->entityNames($this->esiClient->post(self::NAMES_ENDPOINT, array_keys($entityIds), null));

        $pilots = [];
        foreach ($characterNamesById as $characterId => $characterName) {
            $affiliation = $affiliationsByCharacterId[$characterId] ?? throw new \UnexpectedValueException(\sprintf('ESI %s returned no affiliation for character %d', self::AFFILIATION_ENDPOINT, $characterId));
            $pilots[] = [
                'name' => $characterName,
                'characterId' => $characterId,
                'corporationId' => $affiliation['corporationId'],
                'corporationName' => $this->entityName($entityNamesById, $affiliation['corporationId']),
                'allianceId' => $affiliation['allianceId'],
                'allianceName' => null === $affiliation['allianceId'] ? null : $this->entityName($entityNamesById, $affiliation['allianceId']),
            ];
        }

        return $pilots;
    }

    /**
     * @param array<mixed> $response
     *
     * @return array<int, string>
     */
    private function recognisedCharacters(array $response): array
    {
        $characters = \array_key_exists('characters', $response) ? $response['characters'] : [];
        if (!\is_array($characters)) {
            throw new \UnexpectedValueException(\sprintf('ESI %s returned characters that are not a list', self::IDS_ENDPOINT));
        }

        $namesById = [];
        foreach ($characters as $entry) {
            $namesById[self::integerField($entry, 'id', self::IDS_ENDPOINT)] = self::stringField($entry, 'name', self::IDS_ENDPOINT);
        }

        return $namesById;
    }

    /**
     * @param array<mixed> $response
     *
     * @return array<int, array{corporationId: int, allianceId: int|null}>
     */
    private function affiliations(array $response): array
    {
        $affiliationsByCharacterId = [];
        foreach ($response as $entry) {
            $allianceId = \is_array($entry) && \array_key_exists('alliance_id', $entry) ? self::integerField($entry, 'alliance_id', self::AFFILIATION_ENDPOINT) : null;
            $affiliationsByCharacterId[self::integerField($entry, 'character_id', self::AFFILIATION_ENDPOINT)] = [
                'corporationId' => self::integerField($entry, 'corporation_id', self::AFFILIATION_ENDPOINT),
                'allianceId' => $allianceId,
            ];
        }

        return $affiliationsByCharacterId;
    }

    /**
     * @param array<mixed> $response
     *
     * @return array<int, string>
     */
    private function entityNames(array $response): array
    {
        $namesById = [];
        foreach ($response as $entry) {
            $namesById[self::integerField($entry, 'id', self::NAMES_ENDPOINT)] = self::stringField($entry, 'name', self::NAMES_ENDPOINT);
        }

        return $namesById;
    }

    /**
     * @param array<int, string> $namesById
     */
    private function entityName(array $namesById, int $id): string
    {
        return $namesById[$id] ?? throw new \UnexpectedValueException(\sprintf('ESI %s returned no name for %d', self::NAMES_ENDPOINT, $id));
    }

    private static function cacheKey(string $name): string
    {
        return self::CACHE_KEY_PREFIX.sha1(mb_strtolower(trim($name)));
    }

    private static function integerField(mixed $entry, string $field, string $endpoint): int
    {
        if (!\is_array($entry) || !isset($entry[$field]) || !\is_int($entry[$field])) {
            throw new \UnexpectedValueException(\sprintf('ESI %s returned an entry without an integer "%s"', $endpoint, $field));
        }

        return $entry[$field];
    }

    private static function stringField(mixed $entry, string $field, string $endpoint): string
    {
        if (!\is_array($entry) || !isset($entry[$field]) || !\is_string($entry[$field])) {
            throw new \UnexpectedValueException(\sprintf('ESI %s returned an entry without a string "%s"', $endpoint, $field));
        }

        return $entry[$field];
    }
}
