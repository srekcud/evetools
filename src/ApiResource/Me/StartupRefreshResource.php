<?php

declare(strict_types=1);

namespace App\ApiResource\Me;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\ApiResource\Input\EmptyInput;
use App\State\Processor\Me\StartupRefreshProcessor;

#[ApiResource(
    shortName: 'StartupRefresh',
    description: 'Refresh of the data of the user when the app opens',
    operations: [
        new Post(
            uriTemplate: '/me/startup-refresh',
            input: EmptyInput::class,
            deserialize: false,
            status: 200,
            processor: StartupRefreshProcessor::class,
            openapi: new Model\Operation(
                summary: 'Apply the refresh policy of the user at the opening of the app',
                description: 'Dispatches the syncs of the characters of the user when the policy applies and answers one line per sync with its status, the number of terminal events expected and the last read before the opening',
                tags: ['User Settings'],
            ),
        ),
    ],
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['skip_null_values' => false],
)]
final class StartupRefreshResource
{
    public bool $applies = false;

    /** @var list<array{syncType: string, status: string, expected: int, lastReadAt: ?string}> */
    public array $syncs = [];
}
