<?php

declare(strict_types=1);

namespace App\State\Provider\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\PivotAdvisorResource;
use App\Repository\IndustryUserSettingsRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\SalesFees\SellerSalesFeesResolver;
use App\Service\Industry\AnalysisSolarSystems;
use App\Service\Industry\PivotAdvisorService;
use App\Service\Industry\Stock\AssetsReadState;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * @implements ProviderInterface<PivotAdvisorResource>
 */
class PivotAdvisorProvider implements ProviderInterface
{
    private const int DEFAULT_RUNS = 1;

    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly RequestStack $requestStack,
        private readonly PivotAdvisorService $pivotAdvisorService,
        private readonly IndustryUserSettingsRepository $settingsRepository,
        private readonly SellerSalesFeesResolver $salesFeesResolver,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): PivotAdvisorResource
    {
        $user = $this->authenticatedUser->require();

        $request = $this->requestStack->getCurrentRequest();
        $typeId = (int) $uriVariables['typeId'];

        $runs = $this->positiveIntegerQueryParameter($request, 'runs') ?? self::DEFAULT_RUNS;
        $solarSystemId = $this->positiveIntegerQueryParameter($request, 'solarSystemId');

        // Load user settings
        $settings = $this->settingsRepository->findOneBy(['user' => $user]);


        $solarSystems = AnalysisSolarSystems::resolve($solarSystemId, $settings);

        $result = $this->pivotAdvisorService->analyze(
            $typeId,
            $runs,
            $solarSystems->manufacturingSolarSystemId,
            $this->salesFeesResolver->forUser($user),
            $user,
            $solarSystems->reactionSolarSystemId,
        );

        return $this->mapToResource($result);
    }

    private function positiveIntegerQueryParameter(?Request $request, string $name): ?int
    {
        if ($request === null || !$request->query->has($name)) {
            return null;
        }

        $value = filter_var($request->query->get($name), FILTER_VALIDATE_INT);
        if ($value === false || $value <= 0) {
            throw new BadRequestHttpException(sprintf('%s must be a positive integer.', $name));
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function mapToResource(array $data): PivotAdvisorResource
    {
        $resource = new PivotAdvisorResource();
        $resource->typeId = $data['typeId'];
        $resource->sourceProduct = $data['sourceProduct'];
        $resource->matrix = $data['matrix'];
        $resource->candidates = $data['candidates'];
        $resource->matrixProductIds = $data['matrixProductIds'];
        $resource->assetsReadState = $data['assetsReadState'];
        $resource->assetsStaleAfterHours = AssetsReadState::STALE_AFTER_HOURS;

        return $resource;
    }
}
