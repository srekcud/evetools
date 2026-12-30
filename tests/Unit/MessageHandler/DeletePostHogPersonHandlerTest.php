<?php

declare(strict_types=1);

namespace App\Tests\Unit\MessageHandler;

use App\Message\DeletePostHogPerson;
use App\MessageHandler\DeletePostHogPersonHandler;
use App\Service\Account\PostHogPersonEraser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DeletePostHogPersonHandler::class)]
final class DeletePostHogPersonHandlerTest extends TestCase
{
    public function testErasesThePersonOfTheDeletedAccount(): void
    {
        $eraser = $this->createMock(PostHogPersonEraser::class);
        $eraser->expects(self::once())->method('erase')->with('user-id');

        (new DeletePostHogPersonHandler($eraser))(new DeletePostHogPerson('user-id'));
    }
}
