<?php

declare(strict_types=1);

namespace App\Service\Industry\Doctrine;

use App\Dto\CharacterKillmail;
use App\Dto\CharacterLossReading;
use App\Entity\Character;
use App\Enum\LossReadingStatus;
use App\Exception\EsiApiException;
use App\Exception\EveAuthRequiredException;
use App\Service\ESI\CharacterKillmailsService;

final readonly class CharacterLossReader
{
    public const string KILLMAILS_SCOPE = 'esi-killmails.read_killmails.v1';

    public function __construct(private CharacterKillmailsService $killmails)
    {
    }

    public function read(Character $character, \DateTimeImmutable $since): CharacterLossReading
    {
        $token = $character->getEveToken();
        if (null === $token || !$token->hasScope(self::KILLMAILS_SCOPE)) {
            return $this->reading($character, LossReadingStatus::MissingScope, []);
        }

        try {
            $recent = $this->killmails->getRecent($character);
        } catch (EsiApiException|EveAuthRequiredException) {
            return $this->reading($character, LossReadingStatus::Unavailable, []);
        }

        $lostShipTypeIds = [];
        $oldestReadIsInPeriod = [] !== $recent->killmails;
        foreach ($recent->killmails as $killmail) {
            if ($killmail->killedAt < $since) {
                $oldestReadIsInPeriod = false;
                continue;
            }
            if ($this->isLossOf($character, $killmail)) {
                $lostShipTypeIds[] = $killmail->shipTypeId;
            }
        }

        $status = $recent->olderKillmailsMayExist && $oldestReadIsInPeriod ? LossReadingStatus::Partial : LossReadingStatus::Read;

        return $this->reading($character, $status, $lostShipTypeIds);
    }

    private function isLossOf(Character $character, CharacterKillmail $killmail): bool
    {
        return $killmail->victimCharacterId === $character->getEveCharacterId();
    }

    /**
     * @param list<int> $lostShipTypeIds
     */
    private function reading(Character $character, LossReadingStatus $status, array $lostShipTypeIds): CharacterLossReading
    {
        return new CharacterLossReading($character->getEveCharacterId(), $character->getName(), $status, $lostShipTypeIds);
    }
}
