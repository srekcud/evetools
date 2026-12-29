<?php

declare(strict_types=1);

namespace App\State\Provider\MiningOperation;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\MiningOperation\MiningOperationResource;
use App\Repository\MiningOperationRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\MiningOperation\MiningOperationAccess;
use App\Service\MiningOperation\MiningOperationRequest;
use App\State\Mapper\MiningOperation\MiningOperationResourceMapper;

/**
 * @implements ProviderInterface<MiningOperationResource>
 */
final readonly class MiningOperationProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private MiningOperationRepository $operationRepository,
        private MiningOperationAccess $access,
        private MiningOperationResourceMapper $mapper,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): MiningOperationResource
    {
        $user = $this->authenticatedUser->require();

        $miningOperation = MiningOperationRequest::operationOf($this->operationRepository, $uriVariables['id']);

        $this->access->assertCanRead($user, $miningOperation);

        return $this->mapper->operationToResource(
            $miningOperation,
            $user,
            $miningOperation->activeMembershipOf($user),
            $this->access->canParticipate($user, $miningOperation),
        );
    }
}
