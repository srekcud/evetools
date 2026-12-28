<?php

declare(strict_types=1);

namespace App\State\Processor\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Industry\BpcPriceResource;
use App\ApiResource\Input\Industry\UpsertBpcPriceInput;
use App\Entity\IndustryBpcPrice;
use App\Repository\IndustryBpcPriceRepository;
use App\Service\Account\AuthenticatedUser;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @implements ProcessorInterface<UpsertBpcPriceInput, BpcPriceResource>
 */
class UpsertBpcPriceProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly IndustryBpcPriceRepository $bpcPriceRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): BpcPriceResource
    {
        $user = $this->authenticatedUser->require();

        assert($data instanceof UpsertBpcPriceInput);

        $entity = $this->bpcPriceRepository->findByUserAndBlueprint($user, $data->blueprintTypeId);

        if ($entity === null) {
            $entity = new IndustryBpcPrice();
            $entity->setUser($user);
            $entity->setBlueprintTypeId($data->blueprintTypeId);
            $this->entityManager->persist($entity);
        }

        $entity->setPricePerRun($data->pricePerRun);
        $this->entityManager->flush();

        $resource = new BpcPriceResource();
        $resource->blueprintTypeId = $entity->getBlueprintTypeId();
        $resource->pricePerRun = $entity->getPricePerRun();
        $resource->updatedAt = $entity->getUpdatedAt()->format(\DateTimeInterface::ATOM);

        return $resource;
    }
}
