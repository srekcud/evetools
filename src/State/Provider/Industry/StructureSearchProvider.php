<?php

declare(strict_types=1);

namespace App\State\Provider\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\StructureSearchListResource;
use App\ApiResource\Industry\StructureSearchResource;
use App\Enum\StructureResolutionStatus;
use App\Exception\EsiApiException;
use App\Repository\IndustryStructureConfigRepository;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\ESI\EsiClient;
use App\Service\ESI\Structure\StructureResolver;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * @implements ProviderInterface<StructureSearchListResource>
 */
class StructureSearchProvider implements ProviderInterface
{
    private const int NETWORK_ERROR_STATUS_CODE = 0;
    private const int SERVER_ERROR_STATUS_CODE = 500;

    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly EsiClient $esiClient,
        private readonly IndustryStructureConfigRepository $structureConfigRepository,
        private readonly StructureResolver $structureResolver,
        private readonly MapSolarSystemRepository $solarSystemRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly RequestStack $requestStack,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): StructureSearchListResource
    {
        $result = new StructureSearchListResource();
        $user = $this->authenticatedUser->require();

        $request = $this->requestStack->getCurrentRequest();
        $query = trim($request?->query->get('q', '') ?? '');

        if (strlen($query) < 3) {
            throw new BadRequestHttpException('Query must be at least 3 characters');
        }

        $mainCharacter = $user->getMainCharacter();
        if ($mainCharacter === null) {
            throw new AccessDeniedHttpException('No main character set');
        }

        $token = $mainCharacter->getEveToken();
        if ($token === null) {
            throw new AccessDeniedHttpException('No token available');
        }

        try {
            $characterId = $mainCharacter->getEveCharacterId();
            $endpoint = sprintf(
                '/characters/%d/search/?categories=structure&search=%s&strict=false',
                $characterId,
                urlencode($query)
            );

            $searchResults = $this->esiClient->get($endpoint, $token);
            $structureIds = $searchResults['structure'] ?? [];

            if (empty($structureIds)) {
                return $result;
            }

            $existingConfigs = $this->structureConfigRepository->findByUser($user);
            $existingLocationIds = [];
            foreach ($existingConfigs as $config) {
                $locId = $config->getLocationId();
                if ($locId !== null) {
                    $existingLocationIds[$locId] = true;
                }
            }

            $structureIds = array_filter($structureIds, fn ($id) => !isset($existingLocationIds[$id]));

            if (empty($structureIds)) {
                return $result;
            }

            $structureIds = array_slice($structureIds, 0, 10);

            $structures = [];
            $userCorporationId = $user->getCorporationId();

            foreach ($structureIds as $structureId) {
                $structure = $this->structureResolver->fetch($structureId, $token);

                if (!$structure->isResolved()) {
                    if ($structure->status !== StructureResolutionStatus::NoAccess) {
                        $result->incomplete = true;
                    }
                    continue;
                }

                $this->structureResolver->remember($structureId, $structure);
                $this->entityManager->flush();

                $solarSystemName = null;
                if ($structure->solarSystemId !== null) {
                    $solarSystem = $this->solarSystemRepository->findBySolarSystemId($structure->solarSystemId);
                    $solarSystemName = $solarSystem?->getSolarSystemName();
                }

                $resource = new StructureSearchResource();
                $resource->locationId = $structureId;
                $resource->locationName = $structure->name;
                $resource->solarSystemId = $structure->solarSystemId;
                $resource->solarSystemName = $solarSystemName;
                $resource->structureType = $this->mapTypeIdToStructureType($structure->typeId);
                $resource->typeId = $structure->typeId;
                $resource->isCorporationOwned = $structure->ownerCorporationId !== null && $structure->ownerCorporationId === $userCorporationId;

                $structures[] = $resource;
            }

            $result->structures = $structures;
            return $result;
        } catch (EsiApiException $e) {
            $message = $e->getMessage();

            if (str_contains($message, 'Error limited') || str_contains($message, '420')) {
                throw new \Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException(
                    null,
                    'ESI rate limit atteint. Réessayez dans quelques secondes.'
                );
            }

            if ($e->statusCode === self::NETWORK_ERROR_STATUS_CODE || $e->statusCode >= self::SERVER_ERROR_STATUS_CODE) {
                throw new ServiceUnavailableHttpException(null, $message, $e);
            }

            throw new \Symfony\Component\HttpFoundation\Exception\BadRequestException($message);
        }
    }

    private function mapTypeIdToStructureType(?int $typeId): ?string
    {
        return match ($typeId) {
            35825 => 'raitaru',
            35826 => 'azbel',
            35827 => 'sotiyo',
            35835 => 'athanor',
            35836 => 'tatara',
            default => null,
        };
    }
}
