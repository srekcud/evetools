<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;

class CorporationStructureListResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $id = 'list';

    /** @var CorporationStructureResource[] */
    #[ApiProperty(required: true)]
    public array $structures = [];
}
