<?php

declare(strict_types=1);

namespace App\State\Provider\Industry\Doctrine;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\Doctrine\CharacterFittingsResource;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Doctrine\CharacterFittingsReader;
use App\State\Mapper\Industry\FleetDoctrineResourceMapper;

/**
 * @implements ProviderInterface<CharacterFittingsResource>
 */
final readonly class CharacterFittingsProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private CharacterFittingsReader $fittingsReader,
        private FleetDoctrineResourceMapper $mapper,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): CharacterFittingsResource
    {
        return $this->mapper->characterFittingsOf($this->fittingsReader->of($this->authenticatedUser->require()));
    }
}
