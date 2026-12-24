<?php

declare(strict_types=1);

namespace App\Service\Intel;

use App\Entity\EveToken;
use App\Entity\User;
use App\Exception\EsiApiException;
use App\Service\ESI\EsiClient;
use Psr\Cache\CacheItemPoolInterface;

final readonly class IntelPilotStandingReader
{
    public const string STATE_RED = 'red';
    public const string STATE_NEUTRAL = 'neutral';
    public const string STATE_BLUE = 'blue';
    public const string STATE_UNKNOWN = 'unknown';

    public const string REASON_NO_MAIN_CHARACTER = 'no_main_character';
    public const string REASON_SCOPE_MISSING = 'scope_missing';
    public const string REASON_FORBIDDEN = 'forbidden';
    public const string REASON_UNAVAILABLE = 'unavailable';
    public const string REASON_NO_STANDING = 'no_standing';

    private const string CORPORATION_OWNER = 'corporation';
    private const string ALLIANCE_OWNER = 'alliance';
    private const string CHARACTER_CONTACT = 'character';
    private const string CORPORATION_SCOPE = 'esi-corporations.read_contacts.v1';
    private const string ALLIANCE_SCOPE = 'esi-alliances.read_contacts.v1';
    private const string CONTACTS_ENDPOINT = '/%ss/%d/contacts/';
    private const string CACHE_KEY_PATTERN = 'intel_contacts_%d_%s_%d';
    private const int CACHE_LIFETIME_SECONDS = 900;
    private const int HTTP_FORBIDDEN = 403;
    private const array PROPAGATED_STATUS_CODES = [420, 429];

    public function __construct(
        private EsiClient $esiClient,
        private CacheItemPoolInterface $cache,
    ) {
    }

    /**
     * @return array{state: string, value: null, source: null, reason: string}
     */
    public static function unknown(string $reason): array
    {
        return ['state' => self::STATE_UNKNOWN, 'value' => null, 'source' => null, 'reason' => $reason];
    }

    /**
     * @param list<array{characterId: int, corporationId: int, allianceId: ?int}> $pilots
     *
     * @return array<int, array{state: string, value: ?float, source: ?string, reason: ?string}>
     */
    public function standingsFor(User $user, array $pilots): array
    {
        $contactLists = $this->contactListsOf($user);
        if (\is_string($contactLists)) {
            return $this->allUnknown($pilots, $contactLists);
        }

        $standings = [];
        foreach ($pilots as $pilot) {
            $standings[$pilot['characterId']] = $this->standingOf($pilot, $contactLists);
        }

        return $standings;
    }

    /**
     * @return list<list<array{contactId: int, contactType: string, standing: ?float}>>|string the reason when the lists cannot be read
     */
    private function contactListsOf(User $user): array|string
    {
        $mainCharacter = $user->getMainCharacter();
        if (null === $mainCharacter) {
            return self::REASON_NO_MAIN_CHARACTER;
        }

        $owners = [[self::CORPORATION_OWNER, $mainCharacter->getCorporationId(), self::CORPORATION_SCOPE]];
        if (null !== $mainCharacter->getAllianceId()) {
            $owners[] = [self::ALLIANCE_OWNER, $mainCharacter->getAllianceId(), self::ALLIANCE_SCOPE];
        }

        $token = $mainCharacter->getEveToken();
        foreach ($owners as [, , $scope]) {
            if (null === $token || !$token->hasScope($scope)) {
                return self::REASON_SCOPE_MISSING;
            }
        }

        $lists = [];
        foreach ($owners as [$ownerType, $ownerId]) {
            try {
                $lists[] = $this->contactsOf($mainCharacter->getEveCharacterId(), $ownerType, $ownerId, $token);
            } catch (EsiApiException $exception) {
                if (\in_array($exception->statusCode, self::PROPAGATED_STATUS_CODES, true)) {
                    throw $exception;
                }

                return self::HTTP_FORBIDDEN === $exception->statusCode ? self::REASON_FORBIDDEN : self::REASON_UNAVAILABLE;
            }
        }

        return $lists;
    }

    /**
     * @return list<array{contactId: int, contactType: string, standing: ?float}>
     */
    private function contactsOf(int $readerCharacterId, string $ownerType, int $ownerId, EveToken $token): array
    {
        $item = $this->cache->getItem(\sprintf(self::CACHE_KEY_PATTERN, $readerCharacterId, $ownerType, $ownerId));
        if ($item->isHit()) {
            return $item->get();
        }

        $endpoint = \sprintf(self::CONTACTS_ENDPOINT, $ownerType, $ownerId);
        $contacts = array_values(array_map(fn (mixed $entry): array => $this->contact($entry, $endpoint), $this->esiClient->getPaginated($endpoint, $token)));
        $item->set($contacts)->expiresAfter(self::CACHE_LIFETIME_SECONDS);
        $this->cache->save($item);

        return $contacts;
    }

    /**
     * @return array{contactId: int, contactType: string, standing: ?float}
     */
    private function contact(mixed $entry, string $endpoint): array
    {
        if (!\is_array($entry) || !isset($entry['contact_id']) || !\is_int($entry['contact_id'])) {
            throw new \UnexpectedValueException(\sprintf('ESI %s returned a contact without an integer "contact_id"', $endpoint));
        }
        if (!isset($entry['contact_type']) || !\is_string($entry['contact_type'])) {
            throw new \UnexpectedValueException(\sprintf('ESI %s returned a contact without a string "contact_type"', $endpoint));
        }
        if (!\array_key_exists('standing', $entry)) {
            return ['contactId' => $entry['contact_id'], 'contactType' => $entry['contact_type'], 'standing' => null];
        }
        if (!\is_int($entry['standing']) && !\is_float($entry['standing'])) {
            throw new \UnexpectedValueException(\sprintf('ESI %s returned a contact whose "standing" is not a number', $endpoint));
        }

        return ['contactId' => $entry['contact_id'], 'contactType' => $entry['contact_type'], 'standing' => (float) $entry['standing']];
    }

    /**
     * @param array{characterId: int, corporationId: int, allianceId: ?int} $pilot
     * @param list<list<array{contactId: int, contactType: string, standing: ?float}>> $contactLists
     *
     * @return array{state: string, value: ?float, source: ?string, reason: ?string}
     */
    private function standingOf(array $pilot, array $contactLists): array
    {
        $targets = [
            self::CHARACTER_CONTACT => $pilot['characterId'],
            self::CORPORATION_OWNER => $pilot['corporationId'],
            self::ALLIANCE_OWNER => $pilot['allianceId'],
        ];
        foreach ($targets as $contactType => $targetId) {
            if (null === $targetId) {
                continue;
            }
            $standings = [];
            foreach ($contactLists as $contacts) {
                foreach ($contacts as $contact) {
                    if ($contact['contactType'] === $contactType && $contact['contactId'] === $targetId) {
                        $standings[] = $contact['standing'];
                    }
                }
            }
            if ([] === $standings) {
                continue;
            }
            if (\in_array(null, $standings, true)) {
                return self::unknown(self::REASON_NO_STANDING);
            }

            return self::known(min($standings), $contactType);
        }

        return ['state' => self::STATE_NEUTRAL, 'value' => null, 'source' => null, 'reason' => null];
    }

    /**
     * @return array{state: string, value: float, source: string, reason: null}
     */
    private static function known(float $value, string $source): array
    {
        $state = match (true) {
            0.0 > $value => self::STATE_RED,
            0.0 < $value => self::STATE_BLUE,
            default => self::STATE_NEUTRAL,
        };

        return ['state' => $state, 'value' => $value, 'source' => $source, 'reason' => null];
    }

    /**
     * @param list<array{characterId: int, corporationId: int, allianceId: ?int}> $pilots
     *
     * @return array<int, array{state: string, value: ?float, source: ?string, reason: ?string}>
     */
    private function allUnknown(array $pilots, string $reason): array
    {
        $standings = [];
        foreach ($pilots as $pilot) {
            $standings[$pilot['characterId']] = self::unknown($reason);
        }

        return $standings;
    }
}
