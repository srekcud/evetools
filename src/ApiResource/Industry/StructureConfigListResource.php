<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;

class StructureConfigListResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $id = 'list';

    /** @var StructureConfigResource[] */
    #[ApiProperty(required: true)]
    public array $structures = [];

    /** @var array<string, list<array<string, mixed>>> */
    #[ApiProperty(required: true, schema: StructureSchema::RIG_OPTIONS)]
    public array $rigOptions = [];
}
