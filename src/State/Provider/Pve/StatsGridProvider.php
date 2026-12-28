<?php

declare(strict_types=1);

namespace App\State\Provider\Pve;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Pve\StatsGridResource;
use App\Entity\UserLedgerSettings;
use App\Repository\UserLedgerSettingsRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Pve\PveRevenueGridBuilder;
use App\Service\Pve\PveScanOverdue;
use App\Service\Pve\RequestedDays;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * @implements ProviderInterface<StatsGridResource>
 */
class StatsGridProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly PveRevenueGridBuilder $gridBuilder,
        private readonly UserLedgerSettingsRepository $ledgerSettingsRepository,
        private readonly RequestStack $requestStack,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): StatsGridResource
    {
        $user = $this->authenticatedUser->require();

        $days = RequestedDays::fromRequest($this->requestStack->getCurrentRequest());
        $to = new \DateTimeImmutable();
        $from = $to->modify("-{$days} days");

        $ledgerSettings = $this->ledgerSettingsRepository->findByUser($user);
        $excludeCorpProject = $ledgerSettings?->getCorpProjectAccounting() === UserLedgerSettings::CORP_PROJECT_ACCOUNTING_MINING;

        $grid = $this->gridBuilder->build($user, $from, $to, $days, $excludeCorpProject);

        $resource = new StatsGridResource();
        $resource->period = [
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            'days' => $days,
        ];
        $resource->columns = $grid['columns'];
        $resource->net = $grid['net'];
        $resource->scans = [
            PveRevenueGridBuilder::LOOT_SALES => self::scanState($ledgerSettings?->getLastLootScanAt(), $to),
            PveRevenueGridBuilder::EXPENSES => self::scanState($ledgerSettings?->getLastExpenseScanAt(), $to),
        ];

        return $resource;
    }

    /**
     * @return array{lastScanAt: string|null, overdue: bool}
     */
    private static function scanState(?\DateTimeImmutable $lastScanAt, \DateTimeImmutable $now): array
    {
        return [
            'lastScanAt' => $lastScanAt?->format(\DATE_ATOM),
            'overdue' => PveScanOverdue::isOverdue($lastScanAt, $now),
        ];
    }
}
