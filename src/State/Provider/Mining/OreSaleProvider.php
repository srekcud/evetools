<?php

declare(strict_types=1);

namespace App\State\Provider\Mining;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Mining\OreSaleResource;
use App\Service\Account\AuthenticatedUser;
use App\Service\Mining\OreSaleService;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * @implements ProviderInterface<OreSaleResource>
 */
final readonly class OreSaleProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private RequestStack $requestStack,
        private OreSaleService $oreSaleService,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): OreSaleResource
    {
        $user = $this->authenticatedUser->require();

        $request = $this->requestStack->getCurrentRequest();
        if ($request === null) {
            throw new BadRequestHttpException('No current request.');
        }

        $structureId = OreSaleStructureId::of($request->query);
        $sale = $this->oreSaleService->build($user, $structureId);

        $resource = new OreSaleResource();
        $resource->structureId = $structureId;
        $resource->rows = $sale['rows'];
        $resource->totals = $sale['totals'];

        return $resource;
    }
}
