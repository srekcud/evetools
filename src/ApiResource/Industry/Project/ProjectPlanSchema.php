<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Project;

final class ProjectPlanSchema
{
    public const array JOB_GROUPS = ['blueprint', 'component', 'final'];

    public const array CONTAINER_STOCK_STATES = ['known', 'unknown', 'none'];

    public const array WORK_TYPES = ['reaction', 'components', 'hulls', 'final_products', 'blueprints'];

    public const array WORK_STATION_LOCK_REASONS = ['job_launched', 'purchase_made'];

    public const array WORK_TRANSPORT_KINDS = ['courier', 'jump_bridge', 'to_hub'];

    public const array SOURCING_CHOICES = ['build', 'jita', 'structure'];

    public const array SOURCING_STAGES = ['base', 'reaction', 'component', 'hull'];

    public const array PLANNING_WAIT_KINDS = ['waiting_job', 'waiting_materials', 'unknown'];

    public const array PLANNING_ACTIVITIES = ['manufacturing', 'reaction', 'copy'];

    public const array PLANNING_REAL_STATUSES = ['done', 'active'];

    public const array PLANNING_UNSCHEDULED_REASONS = ['no_eligible_worker', 'dependency_unscheduled', 'duration_unknown', 'invention_not_planned'];

    public const array COURIER_QUOTE_STATUSES = ['ready', 'no_purchases', 'volume_unknown', 'workshop_unknown', 'route_unknown'];

    public const array COURIER_TRANSPORT_STATES = ['not_shipped', 'waiting', 'in_transit', 'delivered', 'failed', 'unknown'];

    public const array HAUL_LINE_STATES = ['ready', 'in_production', 'in_transit'];

    public const array HAUL_LINE_SOURCES = ['purchase', 'project', 'personal_stock', 'transfer'];

    public const array LINE_MATCH_FAILURE_REASONS = ['producer_missing_from_sde', 'no_runs', 'contribution_not_refreshed', 'invention_data_missing'];

    public const array STRUCTURE_ACCESS_STATUSES = ['granted', 'denied', 'unknown'];

    public const array INVENTION_CONFIDENCE = [
        'type' => ['object', 'null'],
        'required' => ['neededCopies', 'chance', 'attemptsFor80', 'attemptsFor90'],
        'properties' => [
            'neededCopies' => ['type' => 'integer'],
            'chance' => ['type' => 'number'],
            'attemptsFor80' => ['type' => 'integer'],
            'attemptsFor90' => ['type' => 'integer'],
        ],
    ];

    public const array JOB_MATCH = [
        'type' => 'object',
        'required' => [
            'id', 'bomLineId', 'esiJobId', 'cost', 'status', 'startDate', 'endDate', 'runs', 'successfulRuns', 'characterName',
            'matchedAt', 'facilityId', 'facilityName', 'manual', 'matchSignals', 'locations',
        ],
        'properties' => [
            'id' => ['type' => 'string'],
            'bomLineId' => ['type' => 'string'],
            'esiJobId' => ['type' => 'integer'],
            'cost' => ['type' => ['number', 'null']],
            'status' => ['type' => 'string'],
            'startDate' => ['type' => ['string', 'null']],
            'endDate' => ['type' => ['string', 'null']],
            'runs' => ['type' => 'integer'],
            'successfulRuns' => ['type' => ['integer', 'null']],
            'characterName' => ['type' => ['string', 'null']],
            'matchedAt' => ['type' => 'string'],
            'facilityId' => ['type' => ['integer', 'null']],
            'facilityName' => ['type' => ['string', 'null']],
            'manual' => ['type' => 'boolean'],
            'matchSignals' => ['type' => ['array', 'null'], 'items' => ['type' => 'string']],
            'locations' => ProjectViewSchema::JOB_LOCATIONS,
        ],
    ];

    public const array JOB_MATCH_LIST = ['type' => 'array', 'items' => self::JOB_MATCH];

    public const array PURCHASE = [
        'type' => 'object',
        'required' => [
            'id', 'bomLineId', 'typeId', 'quantity', 'unitPrice', 'totalPrice', 'source', 'transactionId', 'createdAt', 'isMine',
            'buyerName',
        ],
        'properties' => [
            'id' => ['type' => 'string'],
            'bomLineId' => ['type' => 'string'],
            'typeId' => ['type' => 'integer'],
            'quantity' => ['type' => 'integer'],
            'unitPrice' => ['type' => 'number'],
            'totalPrice' => ['type' => 'number'],
            'source' => ['type' => 'string'],
            'transactionId' => ['type' => ['string', 'null']],
            'createdAt' => ['type' => 'string'],
            'isMine' => ['type' => 'boolean'],
            'buyerName' => ['type' => ['string', 'null']],
        ],
    ];

    public const array PURCHASE_LIST = ['type' => 'array', 'items' => self::PURCHASE];

    public const array RESERVATION = [
        'type' => 'object',
        'required' => ['participantId', 'characterName', 'quantity', 'expiresAt', 'isMine'],
        'properties' => [
            'participantId' => ['type' => 'string'],
            'characterName' => ['type' => ['string', 'null']],
            'quantity' => ['type' => 'integer'],
            'expiresAt' => ['type' => 'string'],
            'isMine' => ['type' => 'boolean'],
        ],
    ];

    public const array RESERVATION_LIST = ['type' => 'array', 'items' => self::RESERVATION];

    public const array PENDING_CONTRIBUTION = [
        'type' => 'object',
        'required' => ['participantId', 'characterName', 'quantity', 'isMine'],
        'properties' => [
            'participantId' => ['type' => 'string'],
            'characterName' => ['type' => ['string', 'null']],
            'quantity' => ['type' => 'integer'],
            'isMine' => ['type' => 'boolean'],
        ],
    ];

    public const array PENDING_CONTRIBUTION_LIST = ['type' => 'array', 'items' => self::PENDING_CONTRIBUTION];

    public const array COURIER_CONTRACT_FIGURES = [
        'contractId' => ['type' => 'integer'],
        'characterId' => ['type' => 'integer'],
        'state' => ['type' => 'string', 'enum' => self::COURIER_TRANSPORT_STATES],
        'volume' => ['type' => ['number', 'null']],
        'reward' => ['type' => ['number', 'null']],
        'collateral' => ['type' => ['number', 'null']],
        'startLocationId' => ['type' => ['integer', 'null']],
        'startLocationName' => ['type' => ['string', 'null']],
        'endLocationId' => ['type' => ['integer', 'null']],
        'endLocationName' => ['type' => ['string', 'null']],
    ];

    public const array COURIER_LINKED_CONTRACT = [
        'type' => ['object', 'null'],
        'required' => [
            'contractId', 'characterId', 'state', 'unknownReason', 'volume', 'reward', 'collateral', 'startLocationId',
            'startLocationName', 'endLocationId', 'endLocationName', 'issuedAt', 'linkedAt',
        ],
        'properties' => [
            ...self::COURIER_CONTRACT_FIGURES,
            'unknownReason' => ['type' => ['string', 'null']],
            'issuedAt' => ['type' => ['string', 'null']],
            'linkedAt' => ['type' => 'string'],
        ],
    ];

    public const array COURIER_CANDIDATE = [
        'type' => 'object',
        'required' => [
            'contractId', 'characterId', 'state', 'volume', 'reward', 'collateral', 'startLocationId', 'startLocationName',
            'endLocationId', 'endLocationName', 'issuedAt', 'matchesQuote',
        ],
        'properties' => [
            ...self::COURIER_CONTRACT_FIGURES,
            'issuedAt' => ['type' => 'string'],
            'matchesQuote' => ['type' => 'boolean'],
        ],
    ];

    public const array COURIER_LINE = [
        'type' => 'object',
        'required' => ['bomLineId', 'typeId', 'typeName', 'purchasedQuantity', 'transportState'],
        'properties' => [
            'bomLineId' => ['type' => 'string'],
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => ['string', 'null']],
            'purchasedQuantity' => ['type' => 'integer'],
            'transportState' => ['type' => 'string', 'enum' => self::COURIER_TRANSPORT_STATES],
        ],
    ];

    public const array COURIER_OTHER_ORIGIN_LINE = [
        'type' => 'object',
        'required' => ['solarSystemId', 'solarSystemName', 'typeId', 'typeName', 'quantity'],
        'properties' => [
            'solarSystemId' => ['type' => 'integer'],
            'solarSystemName' => ['type' => ['string', 'null']],
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => ['string', 'null']],
            'quantity' => ['type' => 'integer'],
        ],
    ];

    public const array COURIER_UNKNOWN_ORIGIN_LINE = [
        'type' => 'object',
        'required' => ['typeId', 'typeName', 'quantity'],
        'properties' => [
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => ['string', 'null']],
            'quantity' => ['type' => 'integer'],
        ],
    ];

    public const array PLANNING_WAIT = [
        'type' => ['object', 'null'],
        'required' => ['kind', 'names', 'lateSeconds'],
        'properties' => [
            'kind' => ['type' => 'string', 'enum' => self::PLANNING_WAIT_KINDS],
            'names' => ['type' => 'array', 'items' => ['type' => 'string']],
            'lateSeconds' => ['type' => 'integer'],
        ],
    ];

    public const array PLANNING_WINDOW = [
        'type' => ['object', 'null'],
        'required' => ['start', 'end'],
        'properties' => [
            'start' => ['type' => 'string'],
            'end' => ['type' => 'string'],
        ],
    ];

    public const array PLANNING_JOB = [
        'type' => 'object',
        'required' => ['lineId', 'typeId', 'typeName', 'blueprintName', 'activity', 'runs', 'planned', 'real', 'wait'],
        'properties' => [
            'lineId' => ['type' => 'string'],
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => 'string'],
            'blueprintName' => ['type' => ['string', 'null']],
            'activity' => ['type' => 'string', 'enum' => self::PLANNING_ACTIVITIES],
            'runs' => ['type' => 'integer'],
            'planned' => self::PLANNING_WINDOW,
            'real' => [
                'type' => ['object', 'null'],
                'required' => ['start', 'end', 'status'],
                'properties' => [
                    'start' => ['type' => 'string'],
                    'end' => ['type' => 'string'],
                    'status' => ['type' => 'string', 'enum' => self::PLANNING_REAL_STATUSES],
                ],
            ],
            'wait' => self::PLANNING_WAIT,
        ],
    ];

    public const array PLANNING_CHARACTER = [
        'type' => 'object',
        'required' => ['characterName', 'skillsUnknown', 'slots', 'skills', 'endsAt', 'jobs'],
        'properties' => [
            'characterName' => ['type' => 'string'],
            'skillsUnknown' => ['type' => 'boolean'],
            'slots' => [
                'type' => ['object', 'null'],
                'required' => ['manufacturing', 'reaction', 'science'],
                'properties' => [
                    'manufacturing' => ['type' => 'integer'],
                    'reaction' => ['type' => 'integer'],
                    'science' => ['type' => 'integer'],
                ],
            ],
            'skills' => [
                'type' => ['object', 'null'],
                'required' => ['industry', 'advancedIndustry', 'reactions'],
                'properties' => [
                    'industry' => ['type' => 'integer'],
                    'advancedIndustry' => ['type' => 'integer'],
                    'reactions' => ['type' => 'integer'],
                ],
            ],
            'endsAt' => ['type' => ['string', 'null']],
            'jobs' => ['type' => 'array', 'items' => self::PLANNING_JOB],
        ],
    ];

    public const array PLANNING_UNSCHEDULED = [
        'type' => 'object',
        'required' => ['lineId', 'typeName', 'blueprintName', 'reason'],
        'properties' => [
            'lineId' => ['type' => 'string'],
            'typeName' => ['type' => 'string'],
            'blueprintName' => ['type' => ['string', 'null']],
            'reason' => ['type' => 'string', 'enum' => self::PLANNING_UNSCHEDULED_REASONS],
        ],
    ];

    public const array WORK_TRANSPORT_LEG = [
        'type' => 'object',
        'required' => ['kind', 'fromStructureId', 'toStructureId', 'cubicMeters', 'cost'],
        'properties' => [
            'kind' => ['type' => 'string', 'enum' => self::WORK_TRANSPORT_KINDS],
            'fromStructureId' => ['type' => ['string', 'null']],
            'toStructureId' => ['type' => ['string', 'null']],
            'cubicMeters' => ['type' => 'number'],
            'cost' => ['type' => ['number', 'null']],
        ],
    ];

    public const array WORK_STATION_RIG = [
        'type' => 'object',
        'required' => ['categories', 'bonusPercent'],
        'properties' => [
            'categories' => ['type' => 'array', 'items' => ['type' => 'string']],
            'bonusPercent' => ['type' => ['number', 'null']],
        ],
    ];

    public const array WORK_STATION_ROW = [
        'type' => 'object',
        'required' => [
            'structureId', 'name', 'kind', 'solarSystemId', 'solarSystemName', 'inFavoriteSystem', 'jumps', 'materialBonusPercent',
            'facilityTaxPercent', 'materialsCost', 'installationCost', 'transportCost', 'transportLegs', 'totalCost', 'delta',
            'missingData', 'productCategory', 'rigs', 'noRigForProduct',
        ],
        'properties' => [
            'structureId' => ['type' => 'string'],
            'name' => ['type' => ['string', 'null']],
            'kind' => ['type' => ['string', 'null']],
            'solarSystemId' => ['type' => ['integer', 'null']],
            'solarSystemName' => ['type' => ['string', 'null']],
            'inFavoriteSystem' => ['type' => 'boolean'],
            'jumps' => ['type' => ['integer', 'null']],
            'materialBonusPercent' => ['type' => 'number'],
            'facilityTaxPercent' => ['type' => ['number', 'null']],
            'materialsCost' => ['type' => ['number', 'null']],
            'installationCost' => ['type' => ['number', 'null']],
            'transportCost' => ['type' => ['number', 'null']],
            'transportLegs' => ['type' => 'array', 'items' => self::WORK_TRANSPORT_LEG],
            'totalCost' => ['type' => ['number', 'null']],
            'delta' => ['type' => ['number', 'null']],
            'missingData' => ProjectViewSchema::MISSING_DATA_LIST,
            'productCategory' => ['type' => ['string', 'null']],
            'rigs' => ['type' => 'array', 'items' => self::WORK_STATION_RIG],
            'noRigForProduct' => ['type' => 'boolean'],
        ],
    ];

    public const array WORK_STATION_TYPE = [
        'type' => 'object',
        'required' => [
            'workType', 'activity', 'jobs', 'runs', 'recommendedStructureId', 'chosenStructureId', 'storedRecommendedStructureId',
            'choiceStale', 'savingIfRecommended', 'locked', 'lockReason', 'costsCompared', 'rows',
        ],
        'properties' => [
            'workType' => ['type' => 'string', 'enum' => self::WORK_TYPES],
            'activity' => ['type' => 'string', 'enum' => self::PLANNING_ACTIVITIES],
            'jobs' => ['type' => 'integer'],
            'runs' => ['type' => 'integer'],
            'recommendedStructureId' => ['type' => ['string', 'null']],
            'chosenStructureId' => ['type' => ['string', 'null']],
            'storedRecommendedStructureId' => ['type' => ['string', 'null']],
            'choiceStale' => ['type' => 'boolean'],
            'savingIfRecommended' => ['type' => ['number', 'null']],
            'locked' => ['type' => 'boolean'],
            'lockReason' => ['type' => ['string', 'null'], 'enum' => ['job_launched', 'purchase_made', null]],
            'costsCompared' => ['type' => 'boolean'],
            'rows' => ['type' => 'array', 'items' => self::WORK_STATION_ROW],
        ],
    ];

    public const array STRUCTURE_TO_SPECIFY = [
        'type' => 'object',
        'required' => ['id', 'name', 'structureType'],
        'properties' => [
            'id' => ['type' => 'string'],
            'name' => ['type' => 'string'],
            'structureType' => ['type' => 'string'],
        ],
    ];

    public const array SOURCING_OPTION = [
        'type' => 'object',
        'required' => [
            'total', 'perUnit', 'price', 'installation', 'transport', 'eligible', 'availableQuantity', 'structureId', 'missingData',
            'perUnitIfSurplusReused', 'coveragePercent', 'slotHours', 'slotCost',
        ],
        'properties' => [
            'total' => ['type' => ['number', 'null']],
            'perUnit' => ['type' => ['number', 'null']],
            'price' => ['type' => ['number', 'null']],
            'installation' => ['type' => ['number', 'null']],
            'transport' => ['type' => ['number', 'null']],
            'eligible' => ['type' => 'boolean'],
            'availableQuantity' => ['type' => ['integer', 'null']],
            'structureId' => ['type' => ['string', 'null']],
            'missingData' => ProjectViewSchema::MISSING_DATA_LIST,
            'perUnitIfSurplusReused' => ['type' => ['number', 'null']],
            'coveragePercent' => ['type' => ['number', 'null']],
            'slotHours' => ['type' => ['number', 'null']],
            'slotCost' => ['type' => ['number', 'null']],
        ],
    ];

    public const array SOURCING_DECISION_ROW = [
        'type' => 'object',
        'required' => [
            'typeId', 'typeName', 'stage', 'activity', 'quantity', 'runs', 'surplus', 'consumerStructureIds', 'options',
            'recommended', 'chosen', 'bought', 'volumePerUnit', 'savingIfSurplusReused', 'choiceChangesWithoutImport',
        ],
        'properties' => [
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => ['string', 'null']],
            'stage' => ['type' => 'string', 'enum' => self::SOURCING_STAGES],
            'activity' => ['type' => ['string', 'null'], 'enum' => ['manufacturing', 'reaction', null]],
            'quantity' => ['type' => 'integer'],
            'runs' => ['type' => ['integer', 'null']],
            'surplus' => ['type' => 'integer'],
            'consumerStructureIds' => ['type' => 'array', 'items' => ['type' => 'string']],
            'options' => [
                'type' => 'object',
                'properties' => [
                    'build' => self::SOURCING_OPTION,
                    'jita' => self::SOURCING_OPTION,
                    'structure' => self::SOURCING_OPTION,
                ],
            ],
            'recommended' => ['type' => ['string', 'null'], 'enum' => ['build', 'jita', 'structure', null]],
            'chosen' => ['type' => ['string', 'null'], 'enum' => ['build', 'jita', 'structure', null]],
            'bought' => ['type' => 'boolean'],
            'volumePerUnit' => ['type' => ['number', 'null']],
            'savingIfSurplusReused' => ['type' => ['number', 'null']],
            'choiceChangesWithoutImport' => ['type' => 'boolean'],
        ],
    ];

    public const array SOURCING_DECISION_TOTALS = [
        'type' => 'object',
        'required' => ['purchases', 'installation', 'transport', 'total', 'missingData'],
        'properties' => [
            'purchases' => ['type' => ['number', 'null']],
            'installation' => ['type' => ['number', 'null']],
            'transport' => ['type' => ['number', 'null']],
            'total' => ['type' => ['number', 'null']],
            'missingData' => ProjectViewSchema::MISSING_DATA_LIST,
        ],
    ];

    public const array PLACE = [
        'type' => 'object',
        'required' => ['locationId', 'stationName', 'solarSystemId', 'solarSystemName'],
        'properties' => [
            'locationId' => ['type' => ['integer', 'null']],
            'stationName' => ['type' => ['string', 'null']],
            'solarSystemId' => ['type' => ['integer', 'null']],
            'solarSystemName' => ['type' => ['string', 'null']],
        ],
    ];

    public const array TRANSPORT_LEG_LINE = [
        'type' => 'object',
        'required' => ['typeId', 'typeName', 'quantity', 'state', 'source', 'readyAt', 'unitVolume', 'volume', 'unknownReason'],
        'properties' => [
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => 'string'],
            'quantity' => ['type' => ['integer', 'null']],
            'state' => ['type' => 'string', 'enum' => self::HAUL_LINE_STATES],
            'source' => ['type' => 'string', 'enum' => self::HAUL_LINE_SOURCES],
            'readyAt' => ['type' => ['string', 'null']],
            'unitVolume' => ['type' => ['number', 'null']],
            'volume' => ['type' => ['number', 'null']],
            'unknownReason' => ['type' => ['string', 'null']],
        ],
    ];

    public const array TRANSPORT_LEG = [
        'type' => 'object',
        'required' => ['key', 'departure', 'arrival', 'access', 'carrierCharacterIds', 'volume', 'lines'],
        'properties' => [
            'key' => ['type' => 'string'],
            'departure' => self::PLACE,
            'arrival' => self::PLACE,
            'access' => ['type' => 'string', 'enum' => self::STRUCTURE_ACCESS_STATUSES],
            'carrierCharacterIds' => ['type' => 'array', 'items' => ['type' => 'integer']],
            'volume' => ['type' => ['number', 'null']],
            'lines' => ['type' => 'array', 'items' => self::TRANSPORT_LEG_LINE],
        ],
    ];

    public const array TRANSPORT_LEG_UNREADABLE = [
        'type' => 'object',
        'required' => ['typeId', 'typeName', 'locationId', 'reason'],
        'properties' => [
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => 'string'],
            'locationId' => ['type' => ['integer', 'null']],
            'reason' => ['type' => 'string'],
        ],
    ];

    public const array STATION_QUANTITY = [
        'type' => 'object',
        'required' => ['locationId', 'stationName', 'needed', 'consumed', 'inProduction', 'onSite', 'out', 'toBring', 'inTransit', 'unknownReason'],
        'properties' => [
            'locationId' => ['type' => ['integer', 'null']],
            'stationName' => ['type' => ['string', 'null']],
            'needed' => ['type' => 'integer'],
            'consumed' => ['type' => 'integer'],
            'inProduction' => ['type' => 'integer'],
            'onSite' => ['type' => ['integer', 'null']],
            'out' => ['type' => ['integer', 'null']],
            'toBring' => ['type' => ['integer', 'null']],
            'inTransit' => ['type' => ['integer', 'null']],
            'unknownReason' => ['type' => ['string', 'null']],
        ],
    ];

    public const array STATION_QUANTITIES = [
        'type' => 'object',
        'required' => ['typeId', 'typeName', 'lineIds', 'unknownReason', 'stations'],
        'properties' => [
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => 'string'],
            'lineIds' => ['type' => 'array', 'items' => ['type' => 'string']],
            'unknownReason' => ['type' => ['string', 'null']],
            'stations' => ['type' => ['array', 'null'], 'items' => self::STATION_QUANTITY],
        ],
    ];

    public const array WORK_STATIONS = [
        'type' => ['object', 'null'],
        'required' => [
            'id', 'courierHubSolarSystemId', 'courierHubSolarSystemName', 'courierIskPerCubicMeter', 'jumpBridgeIskPerCubicMeter',
            'workTypes', 'structuresToSpecify',
        ],
        'properties' => [
            'id' => ['type' => 'string'],
            'courierHubSolarSystemId' => ['type' => ['integer', 'null']],
            'courierHubSolarSystemName' => ['type' => ['string', 'null']],
            'courierIskPerCubicMeter' => ['type' => ['number', 'null']],
            'jumpBridgeIskPerCubicMeter' => ['type' => ['number', 'null']],
            'workTypes' => ['type' => 'array', 'items' => self::WORK_STATION_TYPE],
            'structuresToSpecify' => ['type' => 'array', 'items' => self::STRUCTURE_TO_SPECIFY],
        ],
    ];

    public const array SOURCING_DECISIONS = [
        'type' => ['object', 'null'],
        'required' => ['id', 'rows', 'totals', 'boughtTypeIds', 'slotHourValue', 'slotHourUnavailableReason'],
        'properties' => [
            'id' => ['type' => 'string'],
            'rows' => ['type' => 'array', 'items' => self::SOURCING_DECISION_ROW],
            'totals' => self::SOURCING_DECISION_TOTALS,
            'boughtTypeIds' => ['type' => 'array', 'items' => ['type' => 'integer']],
            'slotHourValue' => ['type' => ['number', 'null']],
            'slotHourUnavailableReason' => ['type' => ['string', 'null'], 'enum' => ['isk_per_hour_unknown', 'isk_per_hour_not_positive', null]],
        ],
    ];

    public const array TRANSPORT_LEGS = [
        'type' => ['object', 'null'],
        'required' => ['id', 'personalStockUnknownReason', 'unreadable', 'legs'],
        'properties' => [
            'id' => ['type' => 'string'],
            'personalStockUnknownReason' => ['type' => ['string', 'null']],
            'unreadable' => ['type' => 'array', 'items' => self::TRANSPORT_LEG_UNREADABLE],
            'legs' => ['type' => 'array', 'items' => self::TRANSPORT_LEG],
        ],
    ];

    public const array PLAN_READ_ERRORS = [
        'type' => 'object',
        'properties' => [
            'workStations' => ['type' => 'string'],
            'sourcingDecisions' => ['type' => 'string'],
        ],
    ];

    public const array MATCH_FAILED_CHARACTER = [
        'type' => 'object',
        'required' => ['characterName', 'reason', 'statusCode'],
        'properties' => [
            'characterName' => ['type' => 'string'],
            'reason' => ['type' => 'string'],
            'statusCode' => ['type' => ['integer', 'null']],
        ],
    ];

    public const array MATCH_FAILED_LINE = [
        'type' => 'object',
        'required' => ['typeId', 'typeName', 'reason'],
        'properties' => [
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => 'string'],
            'reason' => ['type' => 'string', 'enum' => self::LINE_MATCH_FAILURE_REASONS],
        ],
    ];
}
