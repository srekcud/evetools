<?php

declare(strict_types=1);

namespace App\State\Provider\Ansiblex;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Ansiblex\AnsiblexGraphResource;
use App\Repository\AnsiblexJumpGateRepository;
use App\Service\Account\AuthenticatedUser;

/**
 * @implements ProviderInterface<AnsiblexGraphResource>
 */
class AnsiblexGraphProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly AnsiblexJumpGateRepository $ansiblexRepository,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): AnsiblexGraphResource
    {
        $user = $this->authenticatedUser->require();

        $graph = $this->ansiblexRepository->getAdjacencyList($user->getMainCharacter()?->getAllianceId());

        $resource = new AnsiblexGraphResource();
        $resource->totalSystems = count($graph);
        $resource->graph = $graph;

        return $resource;
    }
}
