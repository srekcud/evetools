<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Project;

final class ProjectSchema
{
    public const array STATUSES = ['draft', 'published', 'in_progress', 'selling', 'completed'];

    public const array ROLES = ['owner', 'admin', 'member'];

    public const array NEXT_ACTION_CODES = [
        'project_completed', 'settle_transfers', 'copy_recap', 'review_join_requests', 'review_contributions',
        'start_project', 'source_material', 'deliver_purchases', 'launch_job', 'await_jobs', 'start_selling',
        'record_sale', 'complete_project', 'nothing_to_do',
    ];

    public const array NEXT_ACTION_TABS = ['materials', 'contributions', 'sales', 'finances', 'members'];

    public const array PHASE = [
        'type' => 'object',
        'required' => ['key', 'state', 'counter', 'blockedReason'],
        'properties' => [
            'key' => ['type' => 'string', 'enum' => ['prepare', 'supply', 'produce', 'sell', 'close']],
            'state' => ['type' => 'string', 'enum' => ['done', 'current', 'blocked', 'upcoming']],
            'counter' => [
                'type' => 'object',
                'required' => ['done', 'total'],
                'properties' => [
                    'done' => ['type' => 'integer'],
                    'total' => ['type' => 'integer'],
                ],
            ],
            'blockedReason' => [
                'type' => ['object', 'null'],
                'required' => ['code', 'count'],
                'properties' => [
                    'code' => ['type' => 'string', 'enum' => ['materials_missing', 'jobs_unfinished']],
                    'count' => ['type' => 'integer'],
                ],
            ],
        ],
    ];

    public const array SELL_ORDER = [
        'type' => 'object',
        'required' => [
            'orderId', 'characterName', 'typeId', 'typeName', 'volumeRemain', 'locationId', 'marketName', 'price',
            'bestPrice', 'rank', 'state', 'unknownReason', 'undercutSince', 'suggestedPrice',
        ],
        'properties' => [
            'orderId' => ['type' => 'integer'],
            'characterName' => ['type' => 'string'],
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => 'string'],
            'volumeRemain' => ['type' => 'integer'],
            'locationId' => ['type' => 'integer'],
            'marketName' => ['type' => ['string', 'null']],
            'price' => ['type' => 'number'],
            'bestPrice' => ['type' => ['number', 'null']],
            'rank' => ['type' => ['integer', 'null']],
            'state' => ['type' => 'string', 'enum' => ['first', 'undercut', 'unknown']],
            'unknownReason' => [
                'type' => ['string', 'null'],
                'enum' => ['market_not_followed', 'no_market_data', null],
            ],
            'undercutSince' => ['type' => ['string', 'null']],
            'suggestedPrice' => ['type' => ['number', 'null']],
        ],
    ];

    public const array MEMBER = [
        'type' => 'object',
        'required' => ['characterId', 'characterName', 'role'],
        'properties' => [
            'characterId' => ['type' => ['integer', 'null']],
            'characterName' => ['type' => 'string'],
            'role' => ['type' => 'string', 'enum' => self::ROLES],
        ],
    ];

    public const array PROFIT = [
        'type' => 'object',
        'required' => ['amount', 'status'],
        'properties' => [
            'amount' => ['type' => ['number', 'null']],
            'status' => ['type' => 'string', 'enum' => ['awaiting_sales', 'forecast', 'provisional', 'final', 'unknown']],
        ],
    ];
}
