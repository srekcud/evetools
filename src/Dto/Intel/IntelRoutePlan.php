<?php

declare(strict_types=1);

namespace App\Dto\Intel;

final readonly class IntelRoutePlan
{
    public function __construct(
        public ?RoutePath $shortest,
        public ?RoutePath $retained,
    ) {
    }
}
