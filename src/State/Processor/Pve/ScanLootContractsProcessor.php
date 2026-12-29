<?php

declare(strict_types=1);

namespace App\State\Processor\Pve;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Pve\DetectedLootContractResource;
use App\ApiResource\Pve\ScanLootContractsResultResource;
use App\ApiResource\Pve\ScanReadFailureResource;
use App\Entity\UserPveSettings;
use App\Repository\PveIncomeRepository;
use App\Repository\Sde\InvTypeRepository;
use App\Repository\UserPveSettingsRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\ESI\EsiClient;
use App\Service\ESI\TokenManager;
use App\Service\Pve\RequestedDays;
use App\Service\Pve\ScanReadFailures;
use App\Service\UnknownTypeName;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * @implements ProcessorInterface<mixed, ScanLootContractsResultResource>
 */
class ScanLootContractsProcessor implements ProcessorInterface
{
    private const MAX_LOOT_CONTRACTS_PER_SCAN = 50;

    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly EsiClient $esiClient,
        private readonly TokenManager $tokenManager,
        private readonly PveIncomeRepository $incomeRepository,
        private readonly UserPveSettingsRepository $settingsRepository,
        private readonly InvTypeRepository $invTypeRepository,
        private readonly RequestStack $requestStack,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ScanLootContractsResultResource
    {
        $user = $this->authenticatedUser->require();

        $request = $this->requestStack->getCurrentRequest();
        $days = RequestedDays::fromRequest($request);
        $from = new \DateTimeImmutable("-{$days} days");

        $settings = $this->settingsRepository->findByUser($user);
        $userLootTypeIds = $settings?->getLootTypeIds() ?? [];
        $pveLootTypeIds = array_unique(array_merge(UserPveSettings::PVE_LOOT_TYPE_IDS, $userLootTypeIds));
        $defaultPricePerItem = UserPveSettings::PVE_LOOT_DEFAULT_PRICE_PER_ITEM;

        $importedContractIds = $this->incomeRepository->getImportedContractIds($user);
        $declinedContractIds = $settings?->getDeclinedContractIds() ?? [];

        $detectedContracts = [];
        $scannedContracts = 0;
        $readFailures = new ScanReadFailures();

        foreach ($user->getCharacters() as $character) {
            if ($readFailures->isRateLimited()) {
                break;
            }

            $token = $character->getEveToken();
            if ($token === null) {
                continue;
            }

            try {
                $this->tokenManager->getValidAccessToken($token);

                $characterId = $character->getEveCharacterId();

                $contracts = $this->esiClient->getPaginated(
                    "/characters/{$characterId}/contracts/",
                    $token
                );

                foreach ($contracts as $contract) {
                    $scannedContracts++;

                    if (count($detectedContracts) >= self::MAX_LOOT_CONTRACTS_PER_SCAN) {
                        break;
                    }

                    $contractId = (int) $contract['contract_id'];

                    if (in_array($contractId, $importedContractIds, true)) {
                        continue;
                    }
                    if (in_array($contractId, $declinedContractIds, true)) {
                        continue;
                    }

                    if (($contract['type'] ?? '') !== 'item_exchange') {
                        continue;
                    }
                    if (!in_array($contract['status'] ?? '', ['finished', 'completed'], true)) {
                        continue;
                    }
                    if (($contract['issuer_id'] ?? 0) !== $characterId) {
                        continue;
                    }

                    $contractPrice = (float) ($contract['price'] ?? 0);

                    $completedDate = new \DateTimeImmutable($contract['date_completed'] ?? $contract['date_issued']);
                    if ($completedDate < $from) {
                        continue;
                    }

                    try {
                        $items = $this->esiClient->get(
                            "/characters/{$characterId}/contracts/{$contractId}/items/",
                            $token
                        );
                    } catch (\Throwable $failure) {
                        $readFailures->record($failure, $character->getName(), $contractId);
                        if ($readFailures->isRateLimited()) {
                            break;
                        }
                        continue;
                    }

                    $lootItems = [];
                    $totalQuantity = 0;

                    foreach ($items as $item) {
                        $typeId = $item['type_id'] ?? 0;
                        $isIncluded = $item['is_included'] ?? false;
                        $quantity = (int) ($item['quantity'] ?? 1);

                        if ($isIncluded && in_array($typeId, $pveLootTypeIds, true)) {
                            $typeName = $this->invTypeRepository->find($typeId)?->getTypeName();
                            $lootItems[] = [
                                'typeId' => $typeId,
                                'typeName' => $typeName,
                                'quantity' => $quantity,
                            ];
                            $totalQuantity += $quantity;
                        }
                    }

                    if (empty($lootItems)) {
                        continue;
                    }

                    $description = implode(', ', array_map(
                        fn($i) => $i['quantity'] . 'x ' . ($i['typeName'] ?? UnknownTypeName::label($i['typeId'])),
                        $lootItems
                    ));

                    $detected = new DetectedLootContractResource();
                    $detected->contractId = $contractId;
                    $detected->description = $description;
                    $detected->items = $lootItems;
                    $detected->totalQuantity = $totalQuantity;
                    $detected->contractPrice = $contractPrice;
                    $detected->suggestedPrice = $contractPrice > 0 ? $contractPrice : $totalQuantity * $defaultPricePerItem;
                    $detected->date = $completedDate->format('Y-m-d');
                    $detected->characterName = $character->getName();
                    $detected->characterId = $characterId;

                    $detectedContracts[] = $detected;
                }
            } catch (\Throwable $failure) {
                $readFailures->record($failure, $character->getName());
                continue;
            }
        }

        $resource = new ScanLootContractsResultResource();
        $resource->scannedContracts = $scannedContracts;
        $resource->detectedContracts = $detectedContracts;
        $resource->readFailures = array_map(ScanReadFailureResource::fromFailure(...), $readFailures->all());
        $resource->rateLimited = $readFailures->isRateLimited();
        $resource->defaultPricePerItem = $defaultPricePerItem;
        $resource->hasMore = count($detectedContracts) >= self::MAX_LOOT_CONTRACTS_PER_SCAN;
        $resource->maxPerScan = self::MAX_LOOT_CONTRACTS_PER_SCAN;

        return $resource;
    }
}
