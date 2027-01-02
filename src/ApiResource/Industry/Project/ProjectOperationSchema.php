<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Project;

final class ProjectOperationSchema
{
    public const array INTERMEDIATE_STOCK_STATES = ['ready', 'not_solo', 'assets_unknown'];

    public const array T2_COPY_STATES = ['ready', 'not_solo', 'assets_unknown', 'invention_excluded'];

    public const array PLACED_ACTION_CODES = ['launch_job', 'source_material', 'review_contributions', 'review_join_requests'];

    public const array ACTION_PLACE_KINDS = ['station', 'anywhere', 'unknown'];

    public const array LINE_BLUEPRINT_STATES = ['here', 'elsewhere', 'unknown'];

    public const array TRANSFER_CARRIER_KINDS = ['courier', 'jump_bridge', 'pilot'];

    public const array TRANSFER_STATES = ['awaiting_departure', 'in_transit', 'arrived', 'unknown'];

    public const array TRANSFER_DEPARTURE_SOURCES = ['assets', 'declared'];

    public const array TRANSFER_ARRIVAL_SOURCES = ['assets', 'declared', 'pending'];

    public const array CONTAINER_VERIFICATION_STATUSES = [
        'verified', 'partial', 'missing', 'container_not_found', 'container_in_hidden_division', 'corporation_assets_stale', 'unknown',
    ];

    public const array CONTAINER_READING_STATUSES = ['known', 'unknown'];

    public const array LINE_RENTAL_CATEGORIES = [
        'component_t1', 'module_t1', 'ship_t1', 'module_t2', 'ship_t2', 'capital_t1', 'capital_t2',
    ];

    public const array LINE_RENTAL_UNKNOWN_REASONS = ['unknown_category', 'no_linked_job', 'job_data_missing'];

    public const array OVERVIEW_ROLES = ['owner', 'admin', 'member'];

    public const array PLAN_STATUSES = ['ready', 'computing', 'failed'];

    public const array BOM_LINE_MARK_STATES = ['launched', 'done'];

    public const array SOURCING_MARKETS = ['jita', 'structure'];

    public const array MINERAL_PLANS = ['minerals', 'ore_mix'];

    public const array INTERMEDIATE_STOCK_STATE = ['type' => 'string', 'enum' => self::INTERMEDIATE_STOCK_STATES];

    public const array T2_COPY_STATE = ['type' => 'string', 'enum' => self::T2_COPY_STATES];

    public const array PLACED_ACTION_CODE = ['type' => 'string', 'enum' => self::PLACED_ACTION_CODES];

    public const array PLACED_ACTION_ACCESS = ['type' => ['string', 'null'], 'enum' => ['granted', 'unknown', null]];

    public const array LINE_BLUEPRINT_KIND = ['type' => ['string', 'null'], 'enum' => ['bpc', 'bpo', null]];

    public const array LINE_BLUEPRINT_STATE = ['type' => 'string', 'enum' => self::LINE_BLUEPRINT_STATES];

    public const array TRANSFER_STATE = ['type' => 'string', 'enum' => self::TRANSFER_STATES];

    public const array CONTAINER_VERIFICATION_STATUS = ['type' => 'string', 'enum' => self::CONTAINER_VERIFICATION_STATUSES];

    public const array CONTAINER_READING_STATUS = ['type' => 'string', 'enum' => self::CONTAINER_READING_STATUSES];

    public const array LINE_RENTAL_CATEGORY = [
        'type' => ['string', 'null'],
        'enum' => ['component_t1', 'module_t1', 'ship_t1', 'module_t2', 'ship_t2', 'capital_t1', 'capital_t2', null],
    ];

    public const array LINE_RENTAL_UNKNOWN_REASON = [
        'type' => ['string', 'null'],
        'enum' => ['unknown_category', 'no_linked_job', 'job_data_missing', null],
    ];

    public const array OVERVIEW_ROLE = ['type' => 'string', 'enum' => self::OVERVIEW_ROLES];

    public const array OVERVIEW_FLOW_REASON = ['type' => ['string', 'null']];

    public const array PLAN_STATUS = ['type' => 'string', 'enum' => self::PLAN_STATUSES];

    public const array BOM_LINE_MARK_STATE = ['type' => 'string', 'enum' => self::BOM_LINE_MARK_STATES];

    public const array SOURCING_MARKET = ['type' => 'string', 'enum' => self::SOURCING_MARKETS];

    public const array MINERAL_PLAN = ['type' => 'string', 'enum' => self::MINERAL_PLANS];

    public const array ACTION_PLACE = [
        'type' => 'object',
        'required' => ['kind', 'locationId', 'name', 'solarSystemId', 'solarSystemName', 'unknownReason'],
        'properties' => [
            'kind' => ['type' => 'string', 'enum' => self::ACTION_PLACE_KINDS],
            'locationId' => ['type' => ['integer', 'null']],
            'name' => ['type' => ['string', 'null']],
            'solarSystemId' => ['type' => ['integer', 'null']],
            'solarSystemName' => ['type' => ['string', 'null']],
            'unknownReason' => ['type' => ['string', 'null']],
        ],
    ];

    public const array BLUEPRINT_PLACE = [
        'type' => 'object',
        'required' => ['locationId', 'name', 'solarSystemName'],
        'properties' => [
            'locationId' => ['type' => ['integer', 'null']],
            'name' => ['type' => ['string', 'null']],
            'solarSystemName' => ['type' => ['string', 'null']],
        ],
    ];

    public const array TRANSFER_TO_MAKE = [
        'type' => ['object', 'null'],
        'required' => ['typeId', 'typeName', 'itemId', 'quantity', 'from', 'to'],
        'properties' => [
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => 'string'],
            'itemId' => ['type' => 'integer'],
            'quantity' => ['type' => 'integer'],
            'from' => [
                'type' => 'object',
                'required' => ['locationId', 'name', 'solarSystemName'],
                'properties' => [
                    'locationId' => ['type' => 'integer'],
                    'name' => ['type' => 'string'],
                    'solarSystemName' => ['type' => ['string', 'null']],
                ],
            ],
            'to' => [
                'type' => 'object',
                'required' => ['locationId', 'name', 'solarSystemId', 'solarSystemName'],
                'properties' => [
                    'locationId' => ['type' => 'integer'],
                    'name' => ['type' => ['string', 'null']],
                    'solarSystemId' => ['type' => ['integer', 'null']],
                    'solarSystemName' => ['type' => ['string', 'null']],
                ],
            ],
        ],
    ];

    public const array PLACED_ACTION_RESERVATIONS = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => ['characterName', 'quantity'],
            'properties' => [
                'characterName' => ['type' => ['string', 'null']],
                'quantity' => ['type' => 'integer'],
            ],
        ],
    ];

    public const array PLACED_ACTION_JOBS = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => ['characterName', 'runs', 'count'],
            'properties' => [
                'characterName' => ['type' => ['string', 'null']],
                'runs' => ['type' => 'integer'],
                'count' => ['type' => 'integer'],
            ],
        ],
    ];

    public const array PLACED_ACTION_SPLIT_OVERHEAD = [
        'type' => ['object', 'null'],
        'required' => ['jobCount', 'bomJobCount', 'materials'],
        'properties' => [
            'jobCount' => ['type' => 'integer'],
            'bomJobCount' => ['type' => 'integer'],
            'materials' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'required' => ['typeId', 'typeName', 'extraQuantity', 'bomQuantity', 'coveredBySafetyMargin'],
                    'properties' => [
                        'typeId' => ['type' => 'integer'],
                        'typeName' => ['type' => ['string', 'null']],
                        'extraQuantity' => ['type' => 'integer'],
                        'bomQuantity' => ['type' => 'integer'],
                        'coveredBySafetyMargin' => ['type' => 'boolean'],
                    ],
                ],
            ],
        ],
    ];

    public const array STOCK_BY_STATION = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => ['locationId', 'locationName', 'systemName', 'quantity', 'onSite'],
            'properties' => [
                'locationId' => ['type' => 'integer'],
                'locationName' => ['type' => 'string'],
                'systemName' => ['type' => ['string', 'null']],
                'quantity' => ['type' => 'integer'],
                'onSite' => ['type' => ['boolean', 'null']],
            ],
        ],
    ];

    public const array INTERMEDIATE_STOCK_LINES = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => [
                'bomItemId', 'typeId', 'typeName', 'demandQuantity', 'remainingQuantity', 'personalQuantity', 'containerQuantity',
                'stockQuantity', 'proposedQuantity', 'stockByStation', 'plannedStationName',
            ],
            'properties' => [
                'bomItemId' => ['type' => 'string'],
                'typeId' => ['type' => 'integer'],
                'typeName' => ['type' => 'string'],
                'demandQuantity' => ['type' => 'integer'],
                'remainingQuantity' => ['type' => 'integer'],
                'personalQuantity' => ['type' => 'integer'],
                'containerQuantity' => ['type' => ['integer', 'null']],
                'stockQuantity' => ['type' => 'integer'],
                'proposedQuantity' => ['type' => 'integer'],
                'stockByStation' => self::STOCK_BY_STATION,
                'plannedStationName' => ['type' => ['string', 'null']],
            ],
        ],
    ];

    public const array T2_COPY_LINES = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => [
                'productTypeId', 'typeName', 'manufacturingRuns', 'personalRuns', 'containerRuns', 'availableRuns', 'proposedRuns', 'declaredRuns',
            ],
            'properties' => [
                'productTypeId' => ['type' => 'integer'],
                'typeName' => ['type' => 'string'],
                'manufacturingRuns' => ['type' => 'integer'],
                'personalRuns' => ['type' => 'integer'],
                'containerRuns' => ['type' => ['integer', 'null']],
                'availableRuns' => ['type' => 'integer'],
                'proposedRuns' => ['type' => 'integer'],
                'declaredRuns' => ['type' => 'integer'],
            ],
        ],
    ];

    public const array T2_PROVIDE_LINES = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => ['productTypeId', 'typeName', 'runs'],
            'properties' => [
                'productTypeId' => ['type' => 'integer'],
                'typeName' => ['type' => 'string'],
                'runs' => ['type' => 'integer'],
            ],
        ],
    ];

    public const array TRANSFER_PLACE = [
        'type' => 'object',
        'required' => ['solarSystemId', 'solarSystemName', 'locationId', 'stationName'],
        'properties' => [
            'solarSystemId' => ['type' => 'integer'],
            'solarSystemName' => ['type' => ['string', 'null']],
            'locationId' => ['type' => ['integer', 'null']],
            'stationName' => ['type' => ['string', 'null']],
        ],
    ];

    public const array TRANSFER_CARRIER = [
        'type' => 'object',
        'required' => ['kind', 'characterId', 'contractId'],
        'properties' => [
            'kind' => ['type' => 'string', 'enum' => self::TRANSFER_CARRIER_KINDS],
            'characterId' => ['type' => ['integer', 'null']],
            'contractId' => ['type' => ['integer', 'null']],
        ],
    ];

    public const array TRANSFER_LINES = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => [
                'typeId', 'typeName', 'quantity', 'volume', 'departed', 'arrived', 'inTransit', 'departureSource', 'arrivalSource', 'unknownReason',
            ],
            'properties' => [
                'typeId' => ['type' => 'integer'],
                'typeName' => ['type' => 'string'],
                'quantity' => ['type' => 'integer'],
                'volume' => ['type' => ['number', 'null']],
                'departed' => ['type' => ['integer', 'null']],
                'arrived' => ['type' => ['integer', 'null']],
                'inTransit' => ['type' => ['integer', 'null']],
                'departureSource' => ['type' => 'string', 'enum' => self::TRANSFER_DEPARTURE_SOURCES],
                'arrivalSource' => ['type' => 'string', 'enum' => self::TRANSFER_ARRIVAL_SOURCES],
                'unknownReason' => ['type' => ['string', 'null']],
            ],
        ],
    ];

    public const array CONTAINER_ITEMS = [
        'type' => ['array', 'null'],
        'items' => [
            'type' => 'object',
            'required' => ['typeId', 'typeName', 'quantity'],
            'properties' => [
                'typeId' => ['type' => 'integer'],
                'typeName' => ['type' => ['string', 'null']],
                'quantity' => ['type' => 'integer'],
            ],
        ],
    ];

    public const array STOCK_STATIONS = [
        'type' => ['array', 'null'],
        'items' => [
            'type' => 'object',
            'required' => ['locationId', 'stationName', 'quantity'],
            'properties' => [
                'locationId' => ['type' => ['integer', 'null']],
                'stationName' => ['type' => ['string', 'null']],
                'quantity' => ['type' => 'integer'],
            ],
        ],
    ];

    public const array STRINGS = ['type' => 'array', 'items' => ['type' => 'string']];

    public const array OVERVIEW_TEAM = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => ['name', 'role'],
            'properties' => [
                'name' => ['type' => 'string'],
                'role' => ['type' => 'string', 'enum' => self::OVERVIEW_ROLES],
            ],
        ],
    ];

    public const array OVERVIEW_FLOW = [
        'type' => ['object', 'null'],
        'required' => ['toBring', 'onSite', 'inProduction', 'out', 'done'],
        'properties' => [
            'toBring' => ['type' => 'integer'],
            'onSite' => ['type' => 'integer'],
            'inProduction' => ['type' => 'integer'],
            'out' => ['type' => 'integer'],
            'done' => ['type' => 'integer'],
        ],
    ];

    public const array OVERVIEW_AWAITED = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => ['name', 'mine', 'count'],
            'properties' => [
                'name' => ['type' => 'string'],
                'mine' => ['type' => 'boolean'],
                'count' => ['type' => 'integer'],
            ],
        ],
    ];

    public const array JOBS_SYNC_INSTALLERS = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => ['name', 'isViewer', 'lastSyncedAt'],
            'properties' => [
                'name' => ['type' => 'string'],
                'isViewer' => ['type' => 'boolean'],
                'lastSyncedAt' => ['type' => ['string', 'null']],
            ],
        ],
    ];

    public const array UNASSIGNED_JOB_CANDIDATES = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => ['projectId', 'projectName', 'lineId', 'lineName', 'remainingRuns', 'score', 'signals', 'oversized'],
            'properties' => [
                'projectId' => ['type' => 'string'],
                'projectName' => ['type' => ['string', 'null']],
                'lineId' => ['type' => 'string'],
                'lineName' => ['type' => 'string'],
                'remainingRuns' => ['type' => 'integer'],
                'score' => ['type' => 'integer'],
                'signals' => self::STRINGS,
                'oversized' => ['type' => 'boolean'],
            ],
        ],
    ];

    public const array PURCHASE_SUGGESTIONS = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => [
                'transactionId', 'transactionUuid', 'typeId', 'typeName', 'quantity', 'remainingQuantity', 'unitPrice', 'totalPrice',
                'date', 'characterName', 'locationId', 'alreadyLinked',
            ],
            'properties' => [
                'transactionId' => ['type' => 'integer'],
                'transactionUuid' => ['type' => 'string'],
                'typeId' => ['type' => 'integer'],
                'typeName' => ['type' => ['string', 'null']],
                'quantity' => ['type' => 'integer'],
                'remainingQuantity' => ['type' => 'integer'],
                'unitPrice' => ['type' => 'number'],
                'totalPrice' => ['type' => 'number'],
                'date' => ['type' => 'string'],
                'characterName' => ['type' => 'string'],
                'locationId' => ['type' => ['integer', 'null']],
                'alreadyLinked' => ['type' => 'boolean'],
            ],
        ],
    ];

    public const array WALLET_READINGS = ['type' => 'array', 'items' => ProjectLedgerSchema::WALLET_READING];

    public const array LINE_RENTAL_RATE_MAP = ['type' => 'object', 'additionalProperties' => ['type' => 'number']];

    public const array WALLET_TRANSACTION_REFERENCES = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => ['transactionId'],
            'properties' => [
                'transactionId' => ['type' => 'string'],
                'quantity' => ['type' => ['integer', 'null']],
            ],
        ],
    ];

    public const array TRANSFER_LINE_REQUESTS = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => ['typeId', 'quantity'],
            'properties' => [
                'typeId' => ['type' => 'integer'],
                'quantity' => ['type' => 'integer'],
            ],
        ],
    ];

    public const array SOLAR_SYSTEM_ID = ['type' => 'integer'];

    public const array OPTIONAL_ID = ['type' => ['integer', 'null']];
}
