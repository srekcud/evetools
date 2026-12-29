<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\ApiResource\Input\Industry\StructureBonusPreviewInput;
use App\State\Processor\Industry\StructureBonusPreviewProcessor;

#[ApiResource(
    shortName: 'IndustryStructureBonusPreview',
    description: 'Bonuses of a structure configuration not saved yet',
    operations: [
        new Post(
            uriTemplate: '/industry/structures/bonus-preview',
            status: 200,
            processor: StructureBonusPreviewProcessor::class,
            input: StructureBonusPreviewInput::class,
            openapi: new Model\Operation(summary: 'Preview structure bonuses', description: 'Computes the bonuses of a structure configuration exactly as for a saved structure', tags: ['Industry - Structures']),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
)]
class StructureBonusPreviewResource
{
    #[ApiProperty(required: true)]
    public float $manufacturingMaterialBonus = 0.0;

    #[ApiProperty(required: true)]
    public float $reactionMaterialBonus = 0.0;

    #[ApiProperty(required: true)]
    public ?float $manufacturingTimeBonus = null;

    #[ApiProperty(required: true)]
    public ?float $reactionTimeBonus = null;

    #[ApiProperty(required: true)]
    public bool $hullToSpecify = false;

    /** @var list<string> */
    #[ApiProperty(required: true)]
    public array $unrecognisedRigs = [];
}
