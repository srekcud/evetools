<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project\Action;

use App\Service\Industry\Project\Action\ReservationHeldByOther;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReservationHeldByOther::class)]
final class ReservationHeldByOtherTest extends TestCase
{
    public function testReservationOfAKnownPilotKeepsHisNameAndQuantityInTheArrayForm(): void
    {
        self::assertSame(['characterName' => 'Mira Kessel', 'quantity' => 3], (new ReservationHeldByOther('Mira Kessel', 3))->toArray());
    }

    public function testReservationOfAnUnknownPilotHasAnExplicitNullName(): void
    {
        self::assertSame(['characterName' => null, 'quantity' => 2], (new ReservationHeldByOther(null, 2))->toArray());
    }
}
