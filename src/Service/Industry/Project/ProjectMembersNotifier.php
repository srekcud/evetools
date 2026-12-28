<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Enum\ParticipantStatus;
use App\Service\Mercure\MercurePublisherService;

final class ProjectMembersNotifier
{
    private const string SYNC_TYPE = 'industry-project';

    /**
     * @param array<string, string> $data
     */
    public static function publishToAcceptedMembers(MercurePublisherService $mercurePublisher, IndustryProject $project, array $data): void
    {
        foreach ($project->getMembers() as $participant) {
            $user = $participant->getUser();
            if (ParticipantStatus::Accepted !== $participant->getStatus() || null === $user) {
                continue;
            }

            $userId = $user->getId() ?? throw new \LogicException('A persisted participant user has no id.');
            $mercurePublisher->syncCompleted($userId->toRfc4122(), self::SYNC_TYPE, null, $data);
        }
    }
}
