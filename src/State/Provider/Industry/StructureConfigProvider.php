<?php

declare(strict_types=1);

namespace App\State\Provider\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\StructureConfigResource;
use App\Repository\IndustryStructureConfigRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\UuidOrNotFound;
use App\State\Mapper\Industry\IndustryResourceMapper;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProviderInterface<StructureConfigResource>
 */
class StructureConfigProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly IndustryStructureConfigRepository $structureRepository,
        private readonly IndustryResourceMapper $mapper,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): StructureConfigResource
    {
        $user = $this->authenticatedUser->require();

        $structure = $this->structureRepository->find(UuidOrNotFound::of($uriVariables['id'], 'Structure not found'));

        if ($structure === null || $structure->getUser() !== $user) {
            throw new NotFoundHttpException('Structure not found');
        }

        return $this->mapper->structureToResource($structure);
    }
}
