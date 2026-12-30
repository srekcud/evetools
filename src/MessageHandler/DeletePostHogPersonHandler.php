<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\DeletePostHogPerson;
use App\Service\Account\PostHogPersonEraser;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class DeletePostHogPersonHandler
{
    public function __construct(
        private PostHogPersonEraser $personEraser,
    ) {
    }

    public function __invoke(DeletePostHogPerson $message): void
    {
        $this->personEraser->erase($message->userId);
    }
}
