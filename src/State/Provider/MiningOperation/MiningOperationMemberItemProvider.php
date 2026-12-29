<?php

declare(strict_types=1);

namespace App\State\Provider\MiningOperation;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\MiningOperation\MiningOperationMemberResource;
use App\Repository\MiningOperationMemberRepository;
use App\Repository\MiningOperationRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\MiningOperation\MiningOperationRequest;
use App\State\Mapper\MiningOperation\MiningOperationResourceMapper;

/**
 * @implements ProviderInterface<MiningOperationMemberResource>
 */
final readonly class MiningOperationMemberItemProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private MiningOperationRepository $operationRepository,
        private MiningOperationMemberRepository $memberRepository,
        private MiningOperationResourceMapper $mapper,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): MiningOperationMemberResource
    {
        $this->authenticatedUser->require();

        $miningOperation = MiningOperationRequest::operationOf($this->operationRepository, $uriVariables['operationId']);

        $member = MiningOperationRequest::memberOf($this->memberRepository, $miningOperation, $uriVariables['id']);

        return $this->mapper->memberToResource($member);
    }
}
