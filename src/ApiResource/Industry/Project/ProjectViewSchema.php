<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Project;

use App\ApiResource\Industry\ProfitMarginResource;

final class ProjectViewSchema
{
    public const array SOURCING_SIDES = ['jita', 'structure', 'unknown'];

    public const array STRUCTURE_STOCKS = ['enough', 'insufficient', 'unknown'];

    public const array MINERAL_PLANS = ['minerals', 'ore_mix'];

    public const array MINERAL_PLAN_UNAVAILABLE_REASONS = [
        'no_mineral', 'no_usable_ore', 'uncovered_mineral', 'profile_missing', 'profile_failed', 'profile_levels_unknown',
    ];

    public const array RESEARCH_VERDICTS = ['worth', 'not_worth', 'unknown'];

    public const array INVENTOR_PLANNING_FALLBACKS = ['none', 'no_inventor', 'unknown_skills'];

    public const array STRUCTURE_HEALTH_STATES = ['ok', 'low-fuel', 'offline-service', 'unknown'];

    public const array CONTAINER_STOCK_STATES = ['known', 'unknown', 'none'];

    public const array PURCHASE_ORIGIN_KINDS = ['jita', 'other', 'unknown'];

    public const array PURCHASE_DELIVERY_STATES = ['missing', 'partial', 'delivered', 'unknown'];

    public const array ACTIVITY_KINDS = [
        'member_joined', 'member_accepted', 'member_left', 'contribution_submitted', 'contribution_approved',
        'contribution_rejected', 'sale_recorded', 'sale_updated', 'sale_deleted', 'status_changed', 'fees_updated',
        'jobs_detected', 'jobs_finished',
    ];

    public const array CHAIN_STAGES = ['blueprint', 'material', 'component', 'product', 'sale'];

    public const array CHAIN_ACTIVITIES = ['manufacturing', 'reaction', 'copy', 'invention'];

    public const array CHAIN_STATUSES = ['done', 'active', 'todo', 'missing_materials', 'blocked', 'unknown'];

    public const array CHAIN_COST_STATES = ['none', 'unknown', 'known'];

    public const array CHAIN_MARK_STATES = ['launched', 'done'];

    public const array PLANNED_STRUCTURE_STATUSES = [
        'assigned', 'best_in_favorite_system', 'best_configured', 'best_outside_favorite_system', 'best_by_total_cost',
    ];

    public const array CONTRIBUTION_TYPES = ['material', 'job_install', 'bpc', 'line_rental', 'courier'];

    public const array MISSING_DATA = [
        'type' => 'object',
        'required' => ['reason', 'typeId'],
        'properties' => [
            'reason' => ['type' => 'string'],
            'typeId' => ['type' => ['integer', 'null']],
        ],
    ];

    public const array PARTIAL_PRICE = [
        'type' => 'object',
        'required' => ['reason', 'typeId', 'coveragePercent'],
        'properties' => [
            'reason' => ['type' => 'string'],
            'typeId' => ['type' => 'integer'],
            'coveragePercent' => ['type' => 'number'],
        ],
    ];

    public const array MISSING_DATA_LIST = ['type' => 'array', 'items' => self::MISSING_DATA];

    public const array PARTIAL_PRICE_LIST = ['type' => 'array', 'items' => self::PARTIAL_PRICE];

    public const array JOB_LOCATION = [
        'type' => 'object',
        'required' => ['locationId', 'kind', 'name', 'divisionName', 'status', 'unknownReason'],
        'properties' => [
            'locationId' => ['type' => ['integer', 'null']],
            'kind' => ['type' => ['string', 'null'], 'enum' => ['container', 'hangar', null]],
            'name' => ['type' => ['string', 'null']],
            'divisionName' => ['type' => ['string', 'null']],
            'status' => ['type' => 'string', 'enum' => ['inside', 'outside', 'unknown']],
            'unknownReason' => ['type' => ['string', 'null']],
        ],
    ];

    public const array JOB_LOCATIONS = [
        'type' => ['object', 'null'],
        'required' => ['blueprint', 'output', 'blueprintConsumed'],
        'properties' => [
            'blueprint' => self::JOB_LOCATION,
            'output' => self::JOB_LOCATION,
            'blueprintConsumed' => ['type' => 'boolean'],
        ],
    ];

    public const array SOURCING_TOTALS = [
        'type' => 'object',
        'required' => ['jitaWithImport', 'structure', 'structureDelivered', 'best', 'selected'],
        'properties' => [
            'jitaWithImport' => ['type' => ['number', 'null']],
            'structure' => ['type' => ['number', 'null']],
            'structureDelivered' => ['type' => ['number', 'null']],
            'best' => ['type' => ['number', 'null']],
            'selected' => ['type' => ['number', 'null']],
        ],
    ];

    public const array SOURCING_ROW = [
        'type' => 'object',
        'required' => [
            'typeId', 'typeName', 'quantity', 'volumePerUnit', 'jumps', 'jitaTotal', 'importTotal', 'jitaWithImportTotal',
            'structureTotal', 'bestTotal', 'side', 'structureFallback', 'saving', 'missingData', 'warnings', 'lineId',
            'chosenMarket', 'market', 'selectedTotal', 'structureBridgeTotal', 'structureDeliveredTotal',
            'structureAvailableQuantity', 'structureStock',
        ],
        'properties' => [
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => ['string', 'null']],
            'quantity' => ['type' => 'integer'],
            'volumePerUnit' => ['type' => ['number', 'null']],
            'jumps' => ['type' => ['integer', 'null']],
            'jitaTotal' => ['type' => ['number', 'null']],
            'importTotal' => ['type' => ['number', 'null']],
            'jitaWithImportTotal' => ['type' => ['number', 'null']],
            'structureTotal' => ['type' => ['number', 'null']],
            'bestTotal' => ['type' => ['number', 'null']],
            'side' => ['type' => 'string', 'enum' => self::SOURCING_SIDES],
            'structureFallback' => ['type' => 'boolean'],
            'saving' => ['type' => ['number', 'null']],
            'missingData' => self::MISSING_DATA_LIST,
            'warnings' => self::PARTIAL_PRICE_LIST,
            'lineId' => ['type' => ['string', 'null']],
            'chosenMarket' => ['type' => ['string', 'null'], 'enum' => [...self::SOURCING_SIDES, null]],
            'market' => ['type' => 'string', 'enum' => self::SOURCING_SIDES],
            'selectedTotal' => ['type' => ['number', 'null']],
            'structureBridgeTotal' => ['type' => ['number', 'null']],
            'structureDeliveredTotal' => ['type' => ['number', 'null']],
            'structureAvailableQuantity' => ['type' => ['integer', 'null']],
            'structureStock' => ['type' => 'string', 'enum' => self::STRUCTURE_STOCKS],
        ],
    ];

    public const array MINERAL_PLAN_MINERALS = [
        'type' => 'object',
        'required' => ['deliveredCost', 'volume', 'missingData'],
        'properties' => [
            'deliveredCost' => ['type' => ['number', 'null']],
            'volume' => ['type' => ['number', 'null']],
            'missingData' => self::MISSING_DATA_LIST,
        ],
    ];

    public const array MINERAL_PLAN_ORE_MIX = [
        'type' => ['object', 'null'],
        'required' => [
            'deliveredCost', 'volume', 'refineryTax', 'excludesRefineryTax', 'missingData', 'warnings', 'ores', 'direct',
            'surplus', 'surplusValue', 'indicativeNetCost',
        ],
        'properties' => [
            'deliveredCost' => ['type' => ['number', 'null']],
            'volume' => ['type' => ['number', 'null']],
            'refineryTax' => ['type' => ['number', 'null']],
            'excludesRefineryTax' => ['type' => 'boolean'],
            'missingData' => self::MISSING_DATA_LIST,
            'warnings' => self::PARTIAL_PRICE_LIST,
            'ores' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'required' => ['typeId', 'typeName', 'lots', 'quantity', 'volume', 'deliveredCost', 'market', 'structureFallback'],
                    'properties' => [
                        'typeId' => ['type' => 'integer'],
                        'typeName' => ['type' => 'string'],
                        'lots' => ['type' => 'integer'],
                        'quantity' => ['type' => 'integer'],
                        'volume' => ['type' => ['number', 'null']],
                        'deliveredCost' => ['type' => ['number', 'null']],
                        'market' => ['type' => 'string', 'enum' => self::SOURCING_SIDES],
                        'structureFallback' => ['type' => 'boolean'],
                    ],
                ],
            ],
            'direct' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'required' => ['typeId', 'typeName', 'quantity', 'deliveredCost', 'market'],
                    'properties' => [
                        'typeId' => ['type' => 'integer'],
                        'typeName' => ['type' => ['string', 'null']],
                        'quantity' => ['type' => 'integer'],
                        'deliveredCost' => ['type' => ['number', 'null']],
                        'market' => ['type' => 'string', 'enum' => self::SOURCING_SIDES],
                    ],
                ],
            ],
            'surplus' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'required' => ['typeId', 'typeName', 'quantity', 'jitaBuyValue'],
                    'properties' => [
                        'typeId' => ['type' => 'integer'],
                        'typeName' => ['type' => ['string', 'null']],
                        'quantity' => ['type' => 'integer'],
                        'jitaBuyValue' => ['type' => ['number', 'null']],
                    ],
                ],
            ],
            'surplusValue' => ['type' => ['number', 'null']],
            'indicativeNetCost' => ['type' => ['number', 'null']],
        ],
    ];

    public const array MINERAL_PLAN_UNKNOWN_FAMILY = [
        'type' => 'object',
        'required' => ['skillTypeId', 'skillName'],
        'properties' => [
            'skillTypeId' => ['type' => 'integer'],
            'skillName' => ['type' => ['string', 'null']],
        ],
    ];

    public const array REACTION_STEP = [
        'type' => 'object',
        'required' => [
            'typeId', 'typeName', 'runs', 'producedQuantity', 'surplusQuantity', 'neededQuantity', 'outputPerRun',
            'baseSecondsPerRun', 'baseTotalSeconds', 'inputs',
        ],
        'properties' => [
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => 'string'],
            'runs' => ['type' => 'integer'],
            'producedQuantity' => ['type' => 'integer'],
            'surplusQuantity' => ['type' => ['integer', 'null']],
            'neededQuantity' => ['type' => ['integer', 'null']],
            'outputPerRun' => ['type' => ['integer', 'null']],
            'baseSecondsPerRun' => ['type' => ['integer', 'null']],
            'baseTotalSeconds' => ['type' => ['integer', 'null']],
            'inputs' => [
                'type' => ['array', 'null'],
                'items' => [
                    'type' => 'object',
                    'required' => ['typeId', 'typeName', 'quantityPerRun', 'totalQuantity', 'isFuelBlock'],
                    'properties' => [
                        'typeId' => ['type' => 'integer'],
                        'typeName' => ['type' => ['string', 'null']],
                        'quantityPerRun' => ['type' => 'integer'],
                        'totalQuantity' => ['type' => 'integer'],
                        'isFuelBlock' => ['type' => 'boolean'],
                    ],
                ],
            ],
        ],
    ];

    public const array CHAIN_NODE = [
        'type' => 'object',
        'required' => [
            'id', 'stage', 'parentId', 'typeId', 'typeName', 'activity', 'runs', 'meLevel', 'teLevel', 'requiredQuantity',
            'fulfilledQuantity', 'status', 'costState', 'realCost', 'suppliers', 'jobs', 'structures', 'plannedStructure',
            'soldQuantity', 'grossRevenue', 'level', 'plannedCopyDuration', 'mark', 'blueprintName', 'skillGaps',
        ],
        'properties' => [
            'id' => ['type' => 'string'],
            'stage' => ['type' => 'string', 'enum' => self::CHAIN_STAGES],
            'parentId' => ['type' => ['string', 'null']],
            'typeId' => ['type' => ['integer', 'null']],
            'typeName' => ['type' => ['string', 'null']],
            'activity' => ['type' => ['string', 'null'], 'enum' => [...self::CHAIN_ACTIVITIES, null]],
            'runs' => ['type' => ['integer', 'null']],
            'meLevel' => ['type' => ['integer', 'null']],
            'teLevel' => ['type' => ['integer', 'null']],
            'requiredQuantity' => ['type' => ['integer', 'null']],
            'fulfilledQuantity' => ['type' => ['integer', 'null']],
            'status' => ['type' => 'string', 'enum' => self::CHAIN_STATUSES],
            'costState' => ['type' => 'string', 'enum' => self::CHAIN_COST_STATES],
            'realCost' => ['type' => ['number', 'null']],
            'suppliers' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'required' => ['participantId', 'characterName', 'type', 'quantity'],
                    'properties' => [
                        'participantId' => ['type' => 'string'],
                        'characterName' => ['type' => ['string', 'null']],
                        'type' => ['type' => 'string', 'enum' => self::CONTRIBUTION_TYPES],
                        'quantity' => ['type' => 'integer'],
                    ],
                ],
            ],
            'jobs' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'required' => ['esiJobId', 'status', 'runs', 'characterName', 'endDate', 'cost', 'facilityName', 'locations'],
                    'properties' => [
                        'esiJobId' => ['type' => 'integer'],
                        'status' => ['type' => 'string'],
                        'runs' => ['type' => 'integer'],
                        'characterName' => ['type' => ['string', 'null']],
                        'endDate' => ['type' => ['string', 'null']],
                        'cost' => ['type' => ['number', 'null']],
                        'facilityName' => ['type' => ['string', 'null']],
                        'locations' => self::JOB_LOCATIONS,
                    ],
                ],
            ],
            'structures' => ['type' => 'array', 'items' => ['type' => 'string']],
            'plannedStructure' => [
                'type' => ['object', 'null'],
                'required' => ['name', 'status'],
                'properties' => [
                    'name' => ['type' => ['string', 'null']],
                    'status' => ['type' => 'string', 'enum' => self::PLANNED_STRUCTURE_STATUSES],
                ],
            ],
            'soldQuantity' => ['type' => ['integer', 'null']],
            'grossRevenue' => ['type' => ['number', 'null']],
            'level' => ['type' => ['integer', 'null']],
            'plannedCopyDuration' => [
                'type' => ['object', 'null'],
                'required' => ['seconds', 'missingData', 'characterName'],
                'properties' => [
                    'seconds' => ['type' => ['integer', 'null']],
                    'missingData' => self::MISSING_DATA_LIST,
                    'characterName' => ['type' => ['string', 'null']],
                ],
            ],
            'mark' => [
                'type' => ['object', 'null'],
                'required' => ['state', 'runs'],
                'properties' => [
                    'state' => ['type' => 'string', 'enum' => self::CHAIN_MARK_STATES],
                    'runs' => ['type' => 'integer'],
                ],
            ],
            'blueprintName' => ['type' => ['string', 'null']],
            'skillGaps' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'required' => ['skillId', 'skillName', 'requiredLevel', 'heldLevel'],
                    'properties' => [
                        'skillId' => ['type' => 'integer'],
                        'skillName' => ['type' => ['string', 'null']],
                        'requiredLevel' => ['type' => 'integer'],
                        'heldLevel' => ['type' => ['integer', 'null']],
                    ],
                ],
            ],
        ],
    ];

    public const array RESEARCH_DURATION = [
        'type' => 'object',
        'required' => ['targetLevel', 'seconds', 'missingData'],
        'properties' => [
            'targetLevel' => ['type' => 'integer'],
            'seconds' => ['type' => ['integer', 'null']],
            'missingData' => self::MISSING_DATA_LIST,
        ],
    ];

    public const array RESEARCH_ROW = [
        'type' => 'object',
        'required' => [
            'currentLevel', 'materialSaving', 'missingData', 'net', 'researchCost', 'runs', 'targetLevel', 'typeId',
            'typeName', 'verdict', 'meResearchDuration', 'teResearchDuration', 'teResearchCost',
        ],
        'properties' => [
            'currentLevel' => ['type' => 'integer'],
            'materialSaving' => ['type' => ['number', 'null']],
            'missingData' => self::MISSING_DATA_LIST,
            'net' => ['type' => ['number', 'null']],
            'researchCost' => ['type' => ['number', 'null']],
            'runs' => ['type' => 'integer'],
            'targetLevel' => ['type' => 'integer'],
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => ['string', 'null']],
            'verdict' => ['type' => 'string', 'enum' => self::RESEARCH_VERDICTS],
            'meResearchDuration' => self::RESEARCH_DURATION,
            'teResearchDuration' => ['type' => ['object', 'null']] + self::RESEARCH_DURATION,
            'teResearchCost' => [
                'type' => ['object', 'null'],
                'required' => ['amount', 'missingData'],
                'properties' => [
                    'amount' => ['type' => ['number', 'null']],
                    'missingData' => self::MISSING_DATA_LIST,
                ],
            ],
        ],
    ];

    public const array INVENTION_PRODUCT = [
        'type' => 'object',
        'required' => [
            'typeId', 'typeName', 'runs', 'me', 'te', 'selectedDecryptorTypeId', 'planningFallback', 'ignoredEfficiency',
            'invention',
        ],
        'properties' => [
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => ['string', 'null']],
            'runs' => ['type' => 'integer'],
            'me' => ['type' => 'integer'],
            'te' => ['type' => 'integer'],
            'selectedDecryptorTypeId' => ['type' => ['integer', 'null']],
            'planningFallback' => ['type' => 'string', 'enum' => self::INVENTOR_PLANNING_FALLBACKS],
            'ignoredEfficiency' => [
                'type' => ['object', 'null'],
                'required' => ['me', 'te', 'keptMe', 'keptTe'],
                'properties' => [
                    'me' => ['type' => 'integer'],
                    'te' => ['type' => 'integer'],
                    'keptMe' => ['type' => 'integer'],
                    'keptTe' => ['type' => 'integer'],
                ],
            ],
            'invention' => [
                'type' => 'object',
                'required' => ['baseProbability', 'unknownReason', 'datacores', 'datacoresCostPerAttempt', 'inventor', 'options'],
                'properties' => [
                    'baseProbability' => ProfitMarginResource::INVENTION_SCHEMA['properties']['baseProbability'],
                    'unknownReason' => ProfitMarginResource::INVENTION_SCHEMA['properties']['unknownReason'],
                    'datacores' => ProfitMarginResource::INVENTION_SCHEMA['properties']['datacores'],
                    'datacoresCostPerAttempt' => ProfitMarginResource::INVENTION_SCHEMA['properties']['datacoresCostPerAttempt'],
                    'inventor' => ProfitMarginResource::INVENTION_SCHEMA['properties']['inventor'],
                    'options' => ProfitMarginResource::INVENTION_SCHEMA['properties']['options'],
                ],
            ],
        ],
    ];

    public const array APPLIED_INVENTOR = [
        'type' => ['object', 'null'],
        'required' => ['characterId', 'characterName'],
        'properties' => [
            'characterId' => ['type' => 'string'],
            'characterName' => ['type' => 'string'],
        ],
    ];

    public const array STRUCTURE_HEALTH_ROW = [
        'type' => 'object',
        'required' => ['structureId', 'name', 'kind', 'state', 'fuelDays', 'offlineServices', 'facilityTaxPercent'],
        'properties' => [
            'structureId' => ['type' => 'string'],
            'name' => ['type' => 'string'],
            'kind' => ['type' => 'string'],
            'state' => ['type' => 'string', 'enum' => self::STRUCTURE_HEALTH_STATES],
            'fuelDays' => ['type' => ['number', 'null']],
            'offlineServices' => ['type' => 'array', 'items' => ['type' => 'string']],
            'facilityTaxPercent' => ['type' => ['number', 'null']],
        ],
    ];

    public const array PURCHASE_TO_DELIVER_ROW = [
        'type' => 'object',
        'required' => [
            'bomLineId', 'typeId', 'typeName', 'originKind', 'solarSystemId', 'solarSystemName', 'purchasedQuantity',
            'missingQuantity', 'deliveryState',
        ],
        'properties' => [
            'bomLineId' => ['type' => 'string'],
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => ['string', 'null']],
            'originKind' => ['type' => 'string', 'enum' => self::PURCHASE_ORIGIN_KINDS],
            'solarSystemId' => ['type' => ['integer', 'null']],
            'solarSystemName' => ['type' => ['string', 'null']],
            'purchasedQuantity' => ['type' => 'integer'],
            'missingQuantity' => ['type' => ['integer', 'null']],
            'deliveryState' => ['type' => 'string', 'enum' => self::PURCHASE_DELIVERY_STATES],
        ],
    ];

    public const array ACTIVITY_EVENT = [
        'type' => 'object',
        'required' => ['id', 'kind', 'occurredAt', 'data'],
        'properties' => [
            'id' => ['type' => 'string'],
            'kind' => ['type' => 'string', 'enum' => self::ACTIVITY_KINDS],
            'occurredAt' => ['type' => 'string'],
            'data' => ['type' => 'object', 'additionalProperties' => true],
        ],
    ];

    public const array RUNNING_JOB = [
        'type' => 'object',
        'required' => ['characterName', 'typeId', 'typeName', 'jobCount', 'runs', 'startedAt', 'endsAt', 'cost'],
        'properties' => [
            'characterName' => ['type' => ['string', 'null']],
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => 'string'],
            'jobCount' => ['type' => 'integer'],
            'runs' => ['type' => 'integer'],
            'startedAt' => ['type' => ['string', 'null']],
            'endsAt' => ['type' => ['string', 'null']],
            'cost' => ['type' => ['number', 'null']],
        ],
    ];

    public const array PROJECT_REFERENCE_ROW = [
        'type' => 'object',
        'required' => ['productTypeId', 'projectId', 'completedAt', 'units', 'unitCost', 'marginPercent'],
        'properties' => [
            'productTypeId' => ['type' => 'integer'],
            'projectId' => ['type' => 'string'],
            'completedAt' => ['type' => 'string'],
            'units' => ['type' => ['integer', 'null']],
            'unitCost' => ['type' => ['number', 'null']],
            'marginPercent' => ['type' => ['number', 'null']],
        ],
    ];

    public const array NEXT_ACTION = [
        'type' => 'object',
        'required' => [
            'code', 'blocked', 'tab', 'targetStatus', 'bomLineId', 'typeId', 'typeName', 'quantity', 'endsAt', 'jobs',
        ],
        'properties' => [
            'code' => ['type' => 'string', 'enum' => ProjectSchema::NEXT_ACTION_CODES],
            'blocked' => ['type' => 'boolean'],
            'tab' => ['type' => ['string', 'null'], 'enum' => [...ProjectSchema::NEXT_ACTION_TABS, null]],
            'targetStatus' => ['type' => ['string', 'null'], 'enum' => [...ProjectSchema::STATUSES, null]],
            'bomLineId' => ['type' => ['string', 'null']],
            'typeId' => ['type' => ['integer', 'null']],
            'typeName' => ['type' => ['string', 'null']],
            'quantity' => ['type' => ['integer', 'null']],
            'endsAt' => ['type' => ['string', 'null']],
            'jobs' => [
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
            ],
        ],
    ];

    public const array PRICE_ALERT = [
        'type' => ['object', 'null'],
        'required' => ['typeId', 'typeName', 'quantity', 'jitaUnitPrice', 'breakEvenPerUnit', 'gapPerUnit'],
        'properties' => [
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => 'string'],
            'quantity' => ['type' => 'integer'],
            'jitaUnitPrice' => ['type' => 'number'],
            'breakEvenPerUnit' => ['type' => 'number'],
            'gapPerUnit' => ['type' => 'number'],
        ],
    ];
}
