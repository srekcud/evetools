<?php

declare(strict_types=1);

namespace App\Exception;

final class PlanComputationInProgress extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('The plan of the project is being computed. Try again once it is done.');
    }
}
