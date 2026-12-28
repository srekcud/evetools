<?php

declare(strict_types=1);

namespace App\State\Processor\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Service\Industry\Project\ProjectMembersNotifier;
use App\Service\Mercure\MercurePublisherService;

final class BomLineMarkNotifier
{
    public static function notifyProjectChanged(MercurePublisherService $mercurePublisher, IndustryProject $project): void
    {
        ProjectMembersNotifier::publishToAcceptedMembers($mercurePublisher, $project, ['projectId' => $project->getId()->toRfc4122()]);
    }

    public static function notifyLineChanged(MercurePublisherService $mercurePublisher, IndustryProject $project, IndustryProjectBomLine $line): void
    {
        ProjectMembersNotifier::publishToAcceptedMembers($mercurePublisher, $project, ['projectId' => $project->getId()->toRfc4122(), 'lineId' => $line->getId()->toRfc4122()]);
    }
}
