<?php

declare(strict_types=1);

namespace App\State\Provider\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\SlotTrackerResource;
use App\Service\Account\AuthenticatedUser;
use App\Service\Help\ScheduledSyncReader;
use App\Service\Industry\SlotTrackerService;
use App\Service\Industry\Stock\AssetsReadState;
use App\Service\Memory\ReadScopeMemory;

/**
 * @implements ProviderInterface<SlotTrackerResource>
 */
class SlotTrackerProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly SlotTrackerService $slotTrackerService,
        private readonly ScheduledSyncReader $scheduledSyncReader,
        private readonly ReadScopeMemory $memory = new ReadScopeMemory(),
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): SlotTrackerResource
    {
        $user = $this->authenticatedUser->require();

        $status = $this->memory->within(fn (): array => $this->slotTrackerService->getSlotStatus($user));

        $resource = new SlotTrackerResource();
        $resource->globalKpis = $status['globalKpis'];
        $resource->characters = $status['characters'];
        $resource->timeline = $status['timeline'];
        $resource->skillsMayBeStale = $status['skillsMayBeStale'];
        $resource->unknownSkillsCharacterCount = $status['unknownSkillsCharacterCount'];
        $resource->jobsSyncedAt = $status['jobsSyncedAt'];
        $resource->jobsSyncIntervalSeconds = $this->scheduledSyncReader->industryJobsIntervalSeconds();
        $resource->assetsReadState = $status['assetsReadState'];
        $resource->assetsStaleAfterHours = AssetsReadState::STALE_AFTER_HOURS;

        return $resource;
    }
}
