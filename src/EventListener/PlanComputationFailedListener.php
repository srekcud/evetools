<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Message\ComputeProjectPlan;
use App\Service\Industry\Project\PlanComputationFailureRecorder;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;

#[AsEventListener(event: WorkerMessageFailedEvent::class)]
final readonly class PlanComputationFailedListener
{
    public function __construct(private PlanComputationFailureRecorder $failureRecorder)
    {
    }

    public function __invoke(WorkerMessageFailedEvent $event): void
    {
        $message = $event->getEnvelope()->getMessage();
        if ($event->willRetry() || !$message instanceof ComputeProjectPlan) {
            return;
        }

        $this->failureRecorder->record($message, null);
    }
}
