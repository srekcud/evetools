<?php

declare(strict_types=1);

namespace App\Enum;

enum ProjectPlanPart: string
{
    case WorkStations = 'workStations';
    case SourcingDecisions = 'sourcingDecisions';
    case StationQuantities = 'stationQuantities';
    case TransportLegs = 'transportLegs';
}
