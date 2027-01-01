<?php

declare(strict_types=1);

namespace App\Industry\Domain\FleetDoctrine;

enum EftLineKind
{
    case Module;
    case Charge;
    case Quantity;
}
