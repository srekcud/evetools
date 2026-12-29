<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;

class StructureSearchListResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $id = 'search';

    /** @var StructureSearchResource[] */
    #[ApiProperty(required: true)]
    public array $structures = [];

    #[ApiProperty(required: true)]
    public bool $incomplete = false;
}
