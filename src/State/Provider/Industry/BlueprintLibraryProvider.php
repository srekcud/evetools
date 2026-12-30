<?php

declare(strict_types=1);

namespace App\State\Provider\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\BlueprintLibraryResource;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Blueprint\BlueprintLibraryReader;
use App\Service\Industry\Blueprint\BlueprintLibraryQuery;
use App\Service\Industry\Blueprint\BlueprintLibraryRow;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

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

        $library = $this->libraryReader->readFor($user, $this->queryOf($context['request']->query ?? new InputBag()));

        $resource = new BlueprintLibraryResource();
        $resource->corporationState = $library->corporationState;
        $resource->total = $library->total;
        $resource->page = $library->page;
        $resource->pageCount = $library->pageCount;
        $resource->pageSize = BlueprintLibraryQuery::PAGE_SIZE;
        $resource->countByKind = $library->countByKind;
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

    /** @param InputBag<bool|float|int|string|null> $query */
    private function queryOf(InputBag $query): BlueprintLibraryQuery
    {
        $scope = $query->get('scope');
        if ($scope !== null && !in_array($scope, [BlueprintLibraryReader::SCOPE_PERSONAL, BlueprintLibraryReader::SCOPE_CORPORATION], true)) {
            throw new BadRequestHttpException('Unknown blueprint scope');
        }

        $kinds = array_map(
            static fn (mixed $kind): string => is_string($kind) ? $kind : throw new BadRequestHttpException('Invalid blueprint kind'),
            $this->listOf($query, 'kind'),
        );
        if (array_diff($kinds, [BlueprintLibraryReader::KIND_ORIGINAL, BlueprintLibraryReader::KIND_COPY, BlueprintLibraryReader::KIND_REACTION]) !== []) {
            throw new BadRequestHttpException('Unknown blueprint kind');
        }

        $productTypeIds = array_map(
            static fn (mixed $productTypeId): int => filter_var($productTypeId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: throw new BadRequestHttpException('Invalid product type id'),
            $this->listOf($query, 'productTypeId'),
        );

        if (count($productTypeIds) > BlueprintLibraryQuery::MAX_PRODUCT_TYPE_IDS) {
            throw new BadRequestHttpException('Too many product type ids');
        }

        $search = trim((string) preg_replace('/\s+/u', ' ', $query->getString('q')));
        if (mb_strlen($search) > BlueprintLibraryQuery::MAX_SEARCH_LENGTH) {
            throw new BadRequestHttpException('Search too long');
        }

        $page = filter_var($query->get('page', '1'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($page === false) {
            throw new BadRequestHttpException('Invalid page');
        }

        return new BlueprintLibraryQuery(
            $page,
            $scope,
            $kinds,
            $search,
            $productTypeIds,
            $query->getBoolean('usedByRunningJob'),
        );
    }

    /**
     * @param InputBag<bool|float|int|string|null> $query
     * @return list<mixed>
     */
    private function listOf(InputBag $query, string $key): array
    {
        $value = $query->all()[$key] ?? [];

        return is_array($value) ? array_values($value) : [$value];
    }
}
