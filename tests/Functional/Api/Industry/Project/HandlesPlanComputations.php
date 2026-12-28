<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry\Project;

use App\Message\ComputeProjectPlan;
use App\MessageHandler\ComputeProjectPlanHandler;
use Symfony\Component\Messenger\Envelope;

trait HandlesPlanComputations
{
    private function sentPlanMessages(): array
    {
        $messages = array_map(
            static fn (Envelope $envelope): object => $envelope->getMessage(),
            self::getContainer()->get('messenger.transport.on_demand')->getSent(),
        );

        return array_values(array_filter($messages, static fn (object $message): bool => $message instanceof ComputeProjectPlan));
    }

    private function handlePlanComputation(ComputeProjectPlan $message): void
    {
        $handler = self::getContainer()->get(ComputeProjectPlanHandler::class);
        $this->em->clear();
        $handler($message);
        $this->em->clear();
    }
}
