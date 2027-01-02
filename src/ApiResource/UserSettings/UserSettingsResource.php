<?php

declare(strict_types=1);

namespace App\ApiResource\UserSettings;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\OpenApi\Model;
use App\State\Processor\UserSettings\UpdateUserSettingsProcessor;
use App\State\Provider\UserSettings\UserSettingsProvider;

#[ApiResource(
    shortName: 'UserSettings',
    description: 'User settings (market structure preference)',
    operations: [
        new Get(
            uriTemplate: '/me/settings',
            provider: UserSettingsProvider::class,
            openapi: new Model\Operation(summary: 'Get user settings', tags: ['User Settings']),
        ),
        new Patch(
            uriTemplate: '/me/settings',
            provider: UserSettingsProvider::class,
            processor: UpdateUserSettingsProcessor::class,
            openapi: new Model\Operation(
                summary: 'Update user settings',
                tags: ['User Settings'],
                requestBody: new Model\RequestBody(
                    content: new \ArrayObject([
                        'application/merge-patch+json' => [
                            'schema' => [
                                'type' => 'object',
                                'properties' => [
                                    'preferredMarketStructureId' => [
                                        'type' => 'integer',
                                        'nullable' => true,
                                        'description' => 'Preferred structure ID for market price comparison (null to reset to default)',
                                    ],
                                    'preferredMarketStructureName' => [
                                        'type' => 'string',
                                        'nullable' => true,
                                        'description' => 'Preferred structure name (for display)',
                                    ],
                                    'startupRefreshPolicy' => [
                                        'type' => 'string',
                                        'enum' => ['never', 'daily', 'always'],
                                        'description' => 'When the app refreshes the data of the user at opening: never, once a day (UTC) or at every opening. Left unchanged when absent',
                                    ],
                                    'shareSkillsWithCorporation' => [
                                        'type' => 'boolean',
                                        'description' => 'Whether the characters of the user appear, with their flying verdicts and missing skills only, on the corporation doctrine board. Off by default, left unchanged when absent',
                                    ],
                                    'marketStructures' => [
                                        'type' => 'array',
                                        'description' => 'List of favorite market structures',
                                        'items' => [
                                            'type' => 'object',
                                            'properties' => [
                                                'id' => ['type' => 'integer'],
                                                'name' => ['type' => 'string'],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ]),
                ),
            ),
        ),
    ],
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['skip_null_values' => false],
)]
class UserSettingsResource
{
    #[ApiProperty(identifier: true)]
    public string $id = 'me';

    public ?int $preferredMarketStructureId = null;

    public ?string $preferredMarketStructureName = null;

    /** Default structure ID from app configuration. */
    public int $defaultMarketStructureId;

    /** Default structure name from app configuration. */
    public string $defaultMarketStructureName;

    /** Effective structure ID (user preference or default). */
    public int $effectiveMarketStructureId;

    /** Effective structure name (user preference or default). */
    public string $effectiveMarketStructureName;

    /** @var list<array{id: int, name: string}> User's favorite market structures. */
    public array $marketStructures = [];

    /** Policy of the data refresh at the opening of the app: never, daily or always. */
    public ?string $startupRefreshPolicy = null;

    #[ApiProperty(writable: false)]
    public ?\DateTimeImmutable $startupRefreshLastRunAt = null;

    /** Whether the characters of the user appear on the corporation doctrine board (flying verdicts and missing skills only); absent in a PATCH leaves it unchanged. */
    public ?bool $shareSkillsWithCorporation = null;
}
