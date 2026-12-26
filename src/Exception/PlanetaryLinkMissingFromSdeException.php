<?php

declare(strict_types=1);

namespace App\Exception;

final class PlanetaryLinkMissingFromSdeException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('No planetary link found in the SDE');
    }
}
