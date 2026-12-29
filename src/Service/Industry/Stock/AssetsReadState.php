<?php

declare(strict_types=1);

namespace App\Service\Industry\Stock;

enum AssetsReadState: string
{
    public const int STALE_AFTER_HOURS = 48;

    case Ok = 'ok';
    case Stale = 'stale';
    case NeverSynced = 'never_synced';

    public function worseOf(self $other): self
    {
        return $this->severity() >= $other->severity() ? $this : $other;
    }

    private function severity(): int
    {
        return match ($this) {
            self::Ok => 0,
            self::Stale => 1,
            self::NeverSynced => 2,
        };
    }
}
