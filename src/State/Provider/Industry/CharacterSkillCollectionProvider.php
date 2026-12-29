<?php

declare(strict_types=1);

namespace App\State\Provider\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\CharacterSkillCollectionResource;
use App\Repository\CachedCharacterSkillRepository;
use App\Service\Account\AuthenticatedUser;
use App\State\Mapper\Industry\IndustryResourceMapper;

/**
 * @implements ProviderInterface<CharacterSkillCollectionResource>
 */
class CharacterSkillCollectionProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly CachedCharacterSkillRepository $skillRepository,
        private readonly IndustryResourceMapper $mapper,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): CharacterSkillCollectionResource
    {
        $user = $this->authenticatedUser->require();

        $result = new CharacterSkillCollectionResource();

        foreach ($user->getCharacters() as $character) {
            $skills = $this->skillRepository->findBy(['character' => $character]);
            $result->characters[] = $this->mapper->characterSkillsToResource($character, $skills);
        }

        return $result;
    }
}
