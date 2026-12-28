<?php

declare(strict_types=1);

namespace App\State\Provider\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\BlueprintLibraryResource;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Blueprint\BlueprintLibraryReader;
use App\Service\Industry\Blueprint\BlueprintLibraryRow;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * @implements ProviderInterface<BlueprintLibraryResource>
 */
final readonly class BlueprintLibraryProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private BlueprintLibraryReader $libraryReader,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): BlueprintLibraryResource
    {
        $user = $this->authenticatedUser->require();

        if ($user->getMainCharacter() === null) {
            throw new AccessDeniedHttpException('No main character set');
        }

        $library = $this->libraryReader->readFor($user);

        $resource = new BlueprintLibraryResource();
        $resource->corporationState = $library->corporationState;
        $resource->blueprints = array_map(
            static fn (BlueprintLibraryRow $row): array => [
                'typeId' => $row->typeId,
                'name' => $row->name,
                'kind' => $row->kind,
                'me' => $row->me,
                'te' => $row->te,
                'runs' => $row->runs,
                'scope' => $row->scope,
                'ownerName' => $row->ownerName,
                'locationId' => $row->locationId,
                'divisionNumber' => $row->divisionNumber,
                'divisionName' => $row->divisionName,
                'count' => $row->count,
                'usedByRunningJob' => $row->usedByRunningJob,
                'productTypeId' => $row->productTypeId,
                'productName' => $row->productName,
            ],
            $library->rows,
        );

        return $resource;
    }
}
