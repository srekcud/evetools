<?php

declare(strict_types=1);

namespace App\ApiResource\Input\Industry;

use ApiPlatform\Metadata\ApiProperty;
use App\ApiResource\Industry\StructureSchema;

class ImportStructureListInput
{
    /** @var array<mixed> */
    #[ApiProperty(schema: StructureSchema::LIST_ENTRIES)]
    public array $entries = [];

    public bool $overwriteExisting = false;

    public bool $dryRun = false;
}
