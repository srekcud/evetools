<?php

declare(strict_types=1);

namespace App\State\Processor\Industry\Project;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Industry\Project\LineRentalRatesResource;
use App\ApiResource\Input\Industry\Project\UpdateLineRentalRatesInput;
use App\Service\Account\AuthenticatedUser;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @implements ProcessorInterface<UpdateLineRentalRatesInput, LineRentalRatesResource>
 */
class UpdateLineRentalRatesProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): LineRentalRatesResource
    {
        $user = $this->authenticatedUser->require();

        assert($data instanceof UpdateLineRentalRatesInput);

        $user->setLineRentalRates($data->rates);
        $this->entityManager->flush();

        $resource = new LineRentalRatesResource();
        $resource->id = 'default';
        $resource->rates = $user->getLineRentalRates();

        return $resource;
    }
}
