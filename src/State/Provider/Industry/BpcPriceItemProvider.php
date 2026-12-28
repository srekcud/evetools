<?php

declare(strict_types=1);

namespace App\State\Provider\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\BpcPriceResource;
use App\Repository\IndustryBpcPriceRepository;
use App\Service\Account\AuthenticatedUser;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProviderInterface<BpcPriceResource>
 */
class BpcPriceItemProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly IndustryBpcPriceRepository $bpcPriceRepository,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): BpcPriceResource
    {
        $user = $this->authenticatedUser->require();

        $blueprintTypeId = (int) $uriVariables['blueprintTypeId'];
        $entity = $this->bpcPriceRepository->findByUserAndBlueprint($user, $blueprintTypeId);

        if ($entity === null) {
            throw new NotFoundHttpException('BPC price not found');
        }

        $resource = new BpcPriceResource();
        $resource->blueprintTypeId = $entity->getBlueprintTypeId();
        $resource->pricePerRun = $entity->getPricePerRun();
        $resource->updatedAt = $entity->getUpdatedAt()->format(\DateTimeInterface::ATOM);

        return $resource;
    }
}
