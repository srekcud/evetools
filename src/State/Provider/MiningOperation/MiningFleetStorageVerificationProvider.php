<?php

declare(strict_types=1);

namespace App\State\Provider\MiningOperation;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\MiningOperation\MiningFleetStorageVerificationResource;
use App\Repository\MiningOperationRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\MiningOperation\MiningFleetStorageVerifier;
use App\Service\MiningOperation\MiningOperationAccess;
use App\Service\MiningOperation\MiningOperationRequest;
use App\State\Mapper\MiningOperation\MiningOperationResourceMapper;

/**
 * @implements ProviderInterface<MiningFleetStorageVerificationResource>
 */
final readonly class MiningFleetStorageVerificationProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private MiningOperationRepository $operationRepository,
        private MiningOperationAccess $access,
        private MiningFleetStorageVerifier $verifier,
        private MiningOperationResourceMapper $mapper,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): MiningFleetStorageVerificationResource
    {
        $user = $this->authenticatedUser->require();

        $miningOperation = MiningOperationRequest::operationOf($this->operationRepository, $uriVariables['operationId']);

        $this->access->assertCanReadResults($user, $miningOperation);

        return $this->mapper->verificationToResource($miningOperation, $this->verifier->verify($miningOperation, $user));
    }
}
