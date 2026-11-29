<?php

declare(strict_types=1);

namespace App\State\Provider\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\ProfitMarginResource;
use App\Constant\EveConstants;
use App\Entity\Character;
use App\Entity\User;
use App\Industry\Application\Decryptors;
use App\Industry\Application\InventionCatalog;
use App\Repository\IndustryUserSettingsRepository;
use App\Service\Industry\SalesFees\SellerSalesFeesResolver;
use App\Service\Industry\AnalysisSolarSystems;
use App\Service\Industry\BlueprintEfficiencyLevels;
use App\Service\Industry\ProfitMarginService;
use App\Service\UuidOrNotFound;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

/**
 * @implements ProviderInterface<ProfitMarginResource>
 */
class ProfitMarginProvider implements ProviderInterface
{
    private const string CHARACTER_NOT_FOUND = 'Character not found';

    public function __construct(
        private readonly Security $security,
        private readonly RequestStack $requestStack,
        private readonly ProfitMarginService $profitMarginService,
        private readonly IndustryUserSettingsRepository $settingsRepository,
        private readonly Decryptors $decryptors,
        private readonly SellerSalesFeesResolver $salesFeesResolver,
        private readonly InventionCatalog $inventions,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ProfitMarginResource
    {
        $user = $this->security->getUser();

        if (!$user instanceof User) {
            throw new UnauthorizedHttpException('Bearer', 'Unauthorized');
        }

        $request = $this->requestStack->getCurrentRequest();
        $typeId = (int) $uriVariables['typeId'];

        // Parse query params with defaults
        $runs = max(1, (int) ($request?->query->get('runs', '1') ?? '1'));
        $me = $this->efficiencyLevelParameter($request?->query->get('me'), 'me', 10);
        $te = $this->efficiencyLevelParameter($request?->query->get('te'), 'te', 20);
        BlueprintEfficiencyLevels::requireValid($me, $te);

        $solarSystemIdParam = $request?->query->get('solarSystemId');
        $structureIdParam = $request?->query->get('structureId');
        $decryptorTypeIdParam = $request?->query->get('decryptorTypeId');

        // Load user settings
        $settings = $this->settingsRepository->findOneBy(['user' => $user]);


        // Resolve structure ID: query param > user's preferred market structure
        $structureId = $structureIdParam !== null ? (int) $structureIdParam : null;
        if ($structureId === null) {
            $structureId = $user->getEffectiveMarketStructureId();
        }
        // Fallback: Jita station ID if no structure configured
        if ($structureId === null) {
            $structureId = EveConstants::JITA_STATION_ID;
        }

        $solarSystems = AnalysisSolarSystems::resolve($solarSystemIdParam !== null ? (int) $solarSystemIdParam : null, $settings);

        // Decryptor
        $decryptorTypeId = $decryptorTypeIdParam !== null ? (int) $decryptorTypeIdParam : null;
        if ($decryptorTypeId !== null && !$this->isDecryptor($decryptorTypeId)) {
            throw new BadRequestHttpException(sprintf('Type %d is not a decryptor.', $decryptorTypeId));
        }

        $relicTypeId = $this->relicTypeIdOf($typeId, $request?->query->get('relicTypeId'));

        $result = $this->profitMarginService->analyze(
            $typeId,
            $runs,
            $me,
            $te,
            $structureId,
            $solarSystems->manufacturingSolarSystemId,
            $decryptorTypeId,
            $this->salesFeesResolver->forUser($user),
            $user,
            $solarSystems->reactionSolarSystemId,
            $this->inventorOf($user, $request?->query->get('inventorCharacterId')),
            $relicTypeId,
        );

        return $this->mapToResource($result);
    }

    private function relicTypeIdOf(int $productTypeId, mixed $rawValue): ?int
    {
        if (null === $rawValue) {
            return null;
        }

        $relicTypeId = filter_var($rawValue, FILTER_VALIDATE_INT);
        if (false === $relicTypeId) {
            throw new BadRequestHttpException("Query parameter 'relicTypeId' must be an integer.");
        }

        foreach ($this->inventions->relicsOf($productTypeId) as $relic) {
            if ($relic->t1BlueprintTypeId === $relicTypeId) {
                return $relicTypeId;
            }
        }

        throw new BadRequestHttpException(sprintf('Type %d is not a relic of product %d.', $relicTypeId, $productTypeId));
    }

    private function inventorOf(User $user, mixed $rawCharacterId): ?Character
    {
        if (null === $rawCharacterId) {
            return null;
        }

        $characterId = UuidOrNotFound::of((string) $rawCharacterId, self::CHARACTER_NOT_FOUND)->toRfc4122();
        foreach ($user->getCharacters() as $character) {
            if ($character->getId()?->toRfc4122() === $characterId) {
                return $character;
            }
        }

        throw new NotFoundHttpException(self::CHARACTER_NOT_FOUND);
    }

    private function efficiencyLevelParameter(mixed $rawValue, string $name, int $default): int
    {
        if ($rawValue === null) {
            return $default;
        }

        $level = filter_var($rawValue, FILTER_VALIDATE_INT);
        if ($level === false) {
            throw new BadRequestHttpException(sprintf("Query parameter '%s' must be an integer.", $name));
        }

        return $level;
    }

    private function isDecryptor(int $typeId): bool
    {
        foreach ($this->decryptors->all() as $decryptor) {
            if ($decryptor->typeId === $typeId) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function mapToResource(array $data): ProfitMarginResource
    {
        $resource = new ProfitMarginResource();
        $resource->typeId = $data['typeId'];
        $resource->typeName = $data['typeName'];
        $resource->isT2 = $data['isT2'];
        $resource->runs = $data['runs'];
        $resource->outputQuantity = $data['outputQuantity'];
        $resource->outputPerRun = $data['outputPerRun'];
        $resource->materialCost = $data['materialCost'];
        $resource->materials = $data['materials'];
        $resource->jobInstallCost = $data['jobInstallCost'];
        $resource->jobInstallSteps = $data['jobInstallSteps'];
        $resource->inventionCost = $data['inventionCost'];
        $resource->totalCost = $data['totalCost'];
        $resource->costPerUnit = $data['costPerUnit'];
        $resource->invention = $data['invention'];
        $resource->sellPrices = $data['sellPrices'];
        $resource->brokerFeeRate = $data['brokerFeeRate'];
        $resource->salesTaxRate = $data['salesTaxRate'];
        $resource->margins = $data['margins'];
        $resource->dailyVolume = $data['dailyVolume'];
        $resource->missingData = $data['missingData'];
        $resource->warnings = $data['warnings'];
        $resource->priceSources = $data['priceSources'];

        return $resource;
    }
}
