<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Domain;

use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\HeldSlot;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(HeldSlot::class)]
#[Group('issue-2213')]
final class HeldSlotTest extends TestCase
{
    public function testIsHeldFromItsStartIncluded(): void
    {
        self::assertFalse($this->slot()->isHeldAt($this->at('09:59:59')));
        self::assertTrue($this->slot()->isHeldAt($this->at('10:00:00')));
    }

    public function testIsHeldUntilItsEndExcluded(): void
    {
        self::assertTrue($this->slot()->isHeldAt($this->at('19:59:59')));
        self::assertFalse($this->slot()->isHeldAt($this->at('20:00:00')));
    }

    public function testIsNotHeldLongAfterItsEnd(): void
    {
        self::assertFalse($this->slot()->isHeldAt($this->at('23:00:00')));
    }

    private function slot(): HeldSlot
    {
        return new HeldSlot(ActivityKind::Manufacturing, $this->at('10:00:00'), $this->at('20:00:00'));
    }

    private function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-01-01T'.$time.'+00:00');
    }
}
