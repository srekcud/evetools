<?php

declare(strict_types=1);

namespace App\Service\Industry\Project\Action;

use App\Entity\User;
use App\Service\ESI\CharacterLocation;
use App\Service\ESI\CharacterLocationReader;
use App\Service\ESI\Dto\EsiBatchRequest;
use App\Service\ESI\EsiClient;

final readonly class CharacterPositions
{
    public function __construct(
        private CharacterLocationReader $locationReader,
        private EsiClient $esiClient,
    ) {
    }

    /**
     * @return list<CharacterLocation>
     */
    public function of(User $user): array
    {
        $this->prefetch($user);

        $positions = [];
        foreach ($user->getCharacters() as $character) {
            $position = $this->locationReader->read($character);
            if (null !== $position) {
                $positions[] = $position;
            }
        }

        return $positions;
    }

    private function prefetch(User $user): void
    {
        $requests = [];
        foreach ($user->getCharacters() as $character) {
            $token = $character->getEveToken();
            if (null === $token || [] !== array_diff(CharacterLocationReader::SCOPES, $token->getScopes())) {
                continue;
            }
            foreach ([CharacterLocationReader::LOCATION_ENDPOINT, CharacterLocationReader::ONLINE_ENDPOINT] as $endpoint) {
                $requests[] = new EsiBatchRequest(sprintf($endpoint, $character->getEveCharacterId()), $token);
            }
        }

        $this->esiClient->prefetch($requests);
    }
}
