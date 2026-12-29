<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\ApiResource\Input\EmptyInput;
use App\ApiResource\Input\Industry\UpdateCharacterSkillInput;
use App\State\Processor\Industry\SyncCharacterSkillsProcessor;
use App\State\Processor\Industry\UpdateCharacterSkillProcessor;
use App\State\Provider\Industry\CharacterSkillCollectionProvider;

#[ApiResource(
    shortName: 'IndustryCharacterSkill',
    description: 'Industry character skills',
    operations: [
        new Get(
            uriTemplate: '/industry/character-skills',
            provider: CharacterSkillCollectionProvider::class,
            output: CharacterSkillCollectionResource::class,
            openapi: new Model\Operation(summary: 'List character skills', description: 'Returns industry skills for all characters', tags: ['Industry - Configuration']),
        ),
        new Post(
            uriTemplate: '/industry/character-skills/sync',
            processor: SyncCharacterSkillsProcessor::class,
            input: EmptyInput::class,
            deserialize: false,
            output: CharacterSkillCollectionResource::class,
            openapi: new Model\Operation(summary: 'Sync skills from ESI', description: 'Syncs industry skills from ESI for all characters', tags: ['Industry - Configuration']),
        ),
        new Patch(
            uriTemplate: '/industry/character-skills/{characterId}',
            processor: UpdateCharacterSkillProcessor::class,
            input: UpdateCharacterSkillInput::class,
            openapi: new Model\Operation(summary: 'Update character skills', description: 'Manually update industry skill levels for a character', tags: ['Industry - Configuration']),
        ),
    ],
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['skip_null_values' => false],
)]
class CharacterSkillResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $characterId;

    #[ApiProperty(required: true)]
    public string $characterName;

    #[ApiProperty(required: true)]
    public int $industry = 0;

    #[ApiProperty(required: true)]
    public int $advancedIndustry = 0;

    #[ApiProperty(required: true)]
    public int $reactions = 0;

    #[ApiProperty(required: true, schema: CharacterSkillSchema::SOURCE)]
    public string $source = 'manual';

    #[ApiProperty(required: true)]
    public ?string $lastSyncAt = null;
}
