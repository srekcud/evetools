<?php

declare(strict_types=1);

namespace App\State\Provider\Pve;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Pve\TypeSearchResource;
use App\Repository\Sde\InvTypeRepository;
use App\Service\Account\AuthenticatedUser;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * @implements ProviderInterface<TypeSearchResource>
 */
class TypeSearchProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly InvTypeRepository $invTypeRepository,
        private readonly RequestStack $requestStack,
    ) {
    }

    /** @return list<TypeSearchResource> */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $user = $this->authenticatedUser->require();

        $request = $this->requestStack->getCurrentRequest();
        $query = $request?->query->get('query', '') ?? '';

        if (strlen($query) < 2) {
            return [];
        }

        $types = $this->invTypeRepository->searchByName($query, 20);

        return array_values(array_map(function ($t) {
            $resource = new TypeSearchResource();
            $resource->typeId = $t->getTypeId();
            $resource->typeName = $t->getTypeName();

            return $resource;
        }, $types));
    }
}
