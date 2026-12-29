<?php

declare(strict_types=1);

namespace App\ApiResource\Intel;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\ApiResource\Input\Intel\RelayIntelReportsInput;
use App\State\Processor\Intel\RelayIntelReportsProcessor;
use App\State\Provider\Intel\IntelRelayProvider;
use Symfony\Component\Serializer\Attribute\Groups;

#[ApiResource(
    shortName: 'IntelRelay',
    operations: [
        new Post(
            uriTemplate: '/intel/relay/reports',
            status: 200,
            input: RelayIntelReportsInput::class,
            processor: RelayIntelReportsProcessor::class,
            normalizationContext: ['groups' => [IntelRelay::GROUP_REPORTS], 'skip_null_values' => false],
            openapi: new Model\Operation(
                summary: 'Relay parsed intel reports to the corporation of the member',
                tags: ['Intel'],
            ),
        ),
        new Get(
            uriTemplate: '/intel/relay/reports',
            provider: IntelRelayProvider::class,
            normalizationContext: ['groups' => [IntelRelay::GROUP_REPORTS, IntelRelay::GROUP_BUFFER], 'skip_null_values' => false],
            openapi: new Model\Operation(
                summary: 'Intel reports relayed to the corporation of the member during their lifetime',
                tags: ['Intel'],
            ),
        ),
    ],
    security: "is_granted('ROLE_USER')",
)]
final class IntelRelay
{
    public const string GROUP_REPORTS = 'intel_relay:reports';
    public const string GROUP_BUFFER = 'intel_relay:buffer';

    #[ApiProperty(identifier: true)]
    public string $id = 'relay-reports';

    /** @var list<array<string, mixed>> */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => true]])]
    #[Groups([self::GROUP_REPORTS])]
    public array $reports = [];

    #[Groups([self::GROUP_BUFFER])]
    public int $lifetimeSeconds = 0;
}
