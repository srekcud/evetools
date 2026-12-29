<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;

class ProductSearchListResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $id = 'search';

    /** @var ProductSearchResource[] */
    #[ApiProperty(required: true)]
    public array $results = [];
}
