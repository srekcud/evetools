<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Project;

use ApiPlatform\Metadata\ApiProperty;

class RecordedSalesBatchResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $id = 'batch';

    /** @var list<ProjectSaleResource> */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => ProjectLedgerSchema::SALE])]
    public array $recorded = [];

    /** @var list<array{transactionId: string, message: string}> */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => ProjectLedgerSchema::SALE_FAILURE])]
    public array $failures = [];
}
