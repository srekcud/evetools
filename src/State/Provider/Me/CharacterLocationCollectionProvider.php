<?php

declare(strict_types=1);

namespace App\State\Provider\Me;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Me\CharacterLocationResource;
use App\Entity\Character;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\ESI\CharacterLocationReader;

/**
 * @implements ProviderInterface<CharacterLocationResource>
 */
class CharacterLocationCollectionProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly CharacterLocationReader $locationReader,
        private readonly MapSolarSystemRepository $solarSystemRepository,
    ) {
    }

    /**
     * @return CharacterLocationResource[]
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $user = $this->authenticatedUser->require();

        return array_map(
            fn (Character $character): CharacterLocationResource => $this->toResource($character),
            $user->getCharacters()->toArray(),
        );
    }

    private function toResource(Character $character): CharacterLocationResource
    {
        $location = $this->locationReader->read($character);

        $resource = new CharacterLocationResource();
        $resource->id = $character->getId()?->toRfc4122() ?? '';
        $resource->eveCharacterId = $character->getEveCharacterId();
        $resource->solarSystemId = $location?->solarSystemId;
        $resource->solarSystemName = null === $location ? null : $this->solarSystemRepository->findBySolarSystemId($location->solarSystemId)?->getSolarSystemName();
        $resource->stationId = $location?->stationId;
        $resource->structureId = $location?->structureId;
        $resource->online = $location?->online;
        $resource->lastLoginAt = $location?->lastLoginAt?->format('c');

        return $resource;
    }
}
