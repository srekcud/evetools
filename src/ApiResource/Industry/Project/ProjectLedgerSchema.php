<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Project;

final class ProjectLedgerSchema
{
    public const array PLAN_STATUSES = ['ready', 'computing', 'failed'];

    public const array MEMBER_STATUSES = ['pending', 'accepted', 'removed'];

    public const array VIEWER_STATUSES = ['accepted', 'pending'];

    public const array CONTRIBUTION_TYPES = ['material', 'job_install', 'bpc', 'line_rental', 'courier'];

    public const array CONTRIBUTION_STATUSES = ['pending', 'approved', 'rejected'];

    public const array CONTRIBUTION_VALUE_SOURCES = ['wallet_purchase', 'jita_price', 'launch_price', 'donation'];

    public const array SALE_CHANNELS = ['market', 'contract'];

    public const array WALLET_READING_STATUSES = ['no_token', 'missing_scope', 'never_read', 'read'];

    public const array UNKNOWN_COST_REASONS = [
        'no_final_product', 'several_final_products', 'jobs_not_delivered', 'cost_unknown', 'unclaimed_stock', 'no_cost', 'fees_unknown',
    ];

    public const array TRANSFERS_UNAVAILABLE_REASONS = [
        'awaiting_sales', 'unsold_products', 'unclaimed_stock', 'unknown_fees', 'unknown_cost', 'unknown_seller',
    ];

    public const array CONTRACT_UNREADABLE_REASONS = ['no_token', 'esi_error'];

    public const array SURPLUS_SOURCES = ['contribution', 'production'];

    public const array UNCLAIMED_STOCK_MODES = ['assign', 'donate'];

    public const array INTEGERS = ['type' => 'array', 'items' => ['type' => 'integer']];

    public const array STRINGS = ['type' => 'array', 'items' => ['type' => 'string']];

    public const array PRODUCER_CHARACTER_IDS = ['type' => ['array', 'null'], 'items' => ['type' => 'integer']];

    public const array VIEWER_ROLE = ['type' => ['string', 'null'], 'enum' => ['owner', 'admin', 'member', null]];

    public const array VIEWER_STATUS = ['type' => ['string', 'null'], 'enum' => ['accepted', 'pending', null]];

    public const array CONTRIBUTION_VALUE_SOURCE = ['type' => ['string', 'null'], 'enum' => ['wallet_purchase', 'jita_price', 'launch_price', 'donation', null]];

    public const array UNKNOWN_COST_REASON = [
        'type' => ['string', 'null'],
        'enum' => ['no_final_product', 'several_final_products', 'jobs_not_delivered', 'cost_unknown', 'unclaimed_stock', 'no_cost', 'fees_unknown', null],
    ];

    public const array TRANSFERS_UNAVAILABLE_REASON = [
        'type' => ['string', 'null'],
        'enum' => ['awaiting_sales', 'unsold_products', 'unclaimed_stock', 'unknown_fees', 'unknown_cost', 'unknown_seller', null],
    ];

    public const array ITEM = [
        'type' => 'object',
        'required' => ['typeId', 'typeName', 'meLevel', 'teLevel', 'runs'],
        'properties' => [
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => 'string'],
            'meLevel' => ['type' => 'integer'],
            'teLevel' => ['type' => 'integer'],
            'runs' => ['type' => 'integer'],
        ],
    ];

    public const array ITEMS = ['type' => 'array', 'items' => self::ITEM];

    public const array WORK_STATIONS = [
        'type' => 'object',
        'additionalProperties' => [
            'type' => 'object',
            'required' => ['structureId', 'recommendedStructureId'],
            'properties' => [
                'structureId' => ['type' => 'string'],
                'recommendedStructureId' => ['type' => ['string', 'null']],
            ],
        ],
    ];

    public const array LINE_RENTAL_RATES = [
        'type' => ['object', 'null'],
        'additionalProperties' => ['type' => 'number'],
    ];

    public const array SALE = [
        'type' => 'object',
        'required' => [
            'id', 'typeId', 'typeName', 'quantity', 'unitPrice', 'totalPrice', 'venue', 'channel', 'contractId', 'contractFees',
            'soldAt', 'recordedByCharacterName', 'sellerCharacterId', 'sellerCharacterName', 'linkedToWalletTransaction',
            'heldByViewer', 'createdAt',
        ],
        'properties' => [
            'id' => ['type' => 'string'],
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => 'string'],
            'quantity' => ['type' => 'integer'],
            'unitPrice' => ['type' => 'number'],
            'totalPrice' => ['type' => 'number'],
            'venue' => ['type' => ['string', 'null']],
            'channel' => ['type' => 'string', 'enum' => self::SALE_CHANNELS],
            'contractId' => ['type' => ['integer', 'null']],
            'contractFees' => ['type' => ['number', 'null']],
            'soldAt' => ['type' => 'string'],
            'recordedByCharacterName' => ['type' => ['string', 'null']],
            'sellerCharacterId' => ['type' => ['integer', 'null']],
            'sellerCharacterName' => ['type' => ['string', 'null']],
            'linkedToWalletTransaction' => ['type' => 'boolean'],
            'heldByViewer' => ['type' => 'boolean'],
            'createdAt' => ['type' => 'string'],
        ],
    ];

    public const array SALE_FAILURE = [
        'type' => 'object',
        'required' => ['transactionId', 'message'],
        'properties' => [
            'transactionId' => ['type' => 'string'],
            'message' => ['type' => 'string'],
        ],
    ];

    public const array SALE_SUGGESTION = [
        'type' => 'object',
        'required' => [
            'transactionId', 'typeId', 'typeName', 'quantity', 'unitPrice', 'totalPrice', 'date', 'sellerCharacterId',
            'sellerCharacterName', 'locationId', 'possibleDuplicateSaleIds',
        ],
        'properties' => [
            'transactionId' => ['type' => 'string'],
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => 'string'],
            'quantity' => ['type' => 'integer'],
            'unitPrice' => ['type' => 'number'],
            'totalPrice' => ['type' => 'number'],
            'date' => ['type' => 'string'],
            'sellerCharacterId' => ['type' => 'integer'],
            'sellerCharacterName' => ['type' => 'string'],
            'locationId' => ['type' => 'integer'],
            'possibleDuplicateSaleIds' => self::STRINGS,
        ],
    ];

    public const array WALLET_READING = [
        'type' => 'object',
        'required' => ['characterName', 'status', 'readAt', 'nextReadAt'],
        'properties' => [
            'characterName' => ['type' => 'string'],
            'status' => ['type' => 'string', 'enum' => self::WALLET_READING_STATUSES],
            'readAt' => ['type' => ['string', 'null']],
            'nextReadAt' => ['type' => ['string', 'null']],
        ],
    ];

    public const array FORECAST_MARKET = [
        'type' => 'object',
        'required' => ['name', 'unitPrice', 'coveragePercent', 'feeRate', 'netUnitPrice', 'netRevenue', 'transportCost', 'daysToSell'],
        'properties' => [
            'name' => ['type' => 'string'],
            'unitPrice' => ['type' => ['number', 'null']],
            'coveragePercent' => ['type' => ['number', 'null']],
            'feeRate' => ['type' => ['number', 'null']],
            'netUnitPrice' => ['type' => ['number', 'null']],
            'netRevenue' => ['type' => ['number', 'null']],
            'transportCost' => ['type' => ['number', 'null']],
            'daysToSell' => ['type' => ['number', 'null']],
        ],
    ];

    public const array FORECAST_PRODUCT = [
        'type' => 'object',
        'required' => ['typeId', 'typeName', 'quantity', 'structure', 'jita'],
        'properties' => [
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => 'string'],
            'quantity' => ['type' => 'integer'],
            'structure' => [...self::FORECAST_MARKET, 'type' => ['object', 'null']],
            'jita' => self::FORECAST_MARKET,
        ],
    ];

    public const array FORECAST_STRUCTURE = [
        'type' => ['object', 'null'],
        'required' => ['id', 'name'],
        'properties' => [
            'id' => ['type' => 'integer'],
            'name' => ['type' => 'string'],
        ],
    ];

    public const array FORECAST_TOTALS = [
        'type' => 'object',
        'required' => [
            'structureNetRevenue', 'jitaNetRevenue', 'structureUnknownProductCount', 'jitaUnknownProductCount', 'remainingCost',
            'remainingCostUnknownLineCount', 'structureProfit', 'jitaProfit', 'undeclaredConsumptionValue', 'undeclaredConsumption', 'structureTransportCost', 'jitaTransportCost',
            'structureTransportUnknownProductCount', 'jitaTransportUnknownProductCount',
        ],
        'properties' => [
            'structureNetRevenue' => ['type' => ['number', 'null']],
            'jitaNetRevenue' => ['type' => ['number', 'null']],
            'structureUnknownProductCount' => ['type' => 'integer'],
            'jitaUnknownProductCount' => ['type' => 'integer'],
            'remainingCost' => ['type' => ['number', 'null']],
            'remainingCostUnknownLineCount' => ['type' => 'integer'],
            'structureProfit' => ['type' => ['number', 'null']],
            'jitaProfit' => ['type' => ['number', 'null']],
            'undeclaredConsumptionValue' => ['type' => ['number', 'null']],
            'undeclaredConsumption' => ['type' => 'array', 'items' => self::UNDECLARED_CONSUMPTION_LINE],
            'structureTransportCost' => ['type' => ['number', 'null']],
            'jitaTransportCost' => ['type' => ['number', 'null']],
            'structureTransportUnknownProductCount' => ['type' => 'integer'],
            'jitaTransportUnknownProductCount' => ['type' => 'integer'],
        ],
    ];

    public const array UNDECLARED_CONSUMPTION_LINE = [
        'type' => 'object',
        'required' => ['typeId', 'typeName', 'quantity', 'value'],
        'properties' => [
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => 'string'],
            'quantity' => ['type' => 'integer'],
            'value' => ['type' => ['number', 'null']],
        ],
    ];

    public const array UNSOLD_PRODUCT = [
        'type' => 'object',
        'required' => ['typeId', 'typeName', 'unsoldQuantity', 'lastUnitPrice'],
        'properties' => [
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => 'string'],
            'unsoldQuantity' => ['type' => 'integer'],
            'lastUnitPrice' => ['type' => ['number', 'null']],
        ],
    ];

    public const array UNMATCHED_SALE = [
        'type' => 'object',
        'required' => ['typeId', 'typeName', 'quantity', 'revenue'],
        'properties' => [
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => 'string'],
            'quantity' => ['type' => 'integer'],
            'revenue' => ['type' => 'number'],
        ],
    ];

    public const array UNCLAIMED_STOCK_LINE = [
        'type' => 'object',
        'required' => ['bomLineId', 'typeId', 'typeName', 'quantity'],
        'properties' => [
            'bomLineId' => ['type' => 'string'],
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => 'string'],
            'quantity' => ['type' => 'integer'],
        ],
    ];

    public const array MEMBER_DISTRIBUTION = [
        'type' => 'object',
        'required' => [
            'memberId', 'characterName', 'totalCostsEngaged', 'materialCosts', 'jobInstallCosts', 'bpcCosts', 'lineRentalCosts',
            'courierCosts', 'sharePercent', 'profitPart', 'payoutTotal',
        ],
        'properties' => [
            'memberId' => ['type' => 'string'],
            'characterName' => ['type' => ['string', 'null']],
            'totalCostsEngaged' => ['type' => ['number', 'null']],
            'materialCosts' => ['type' => ['number', 'null']],
            'jobInstallCosts' => ['type' => ['number', 'null']],
            'bpcCosts' => ['type' => ['number', 'null']],
            'lineRentalCosts' => ['type' => ['number', 'null']],
            'courierCosts' => ['type' => ['number', 'null']],
            'sharePercent' => ['type' => ['number', 'null']],
            'profitPart' => ['type' => ['number', 'null']],
            'payoutTotal' => ['type' => ['number', 'null']],
        ],
    ];

    public const array TRANSFER = [
        'type' => 'object',
        'required' => [
            'fromParticipantId', 'fromName', 'toParticipantId', 'toName', 'amount', 'received', 'journalVerified', 'receivedAt',
            'canConfirm',
        ],
        'properties' => [
            'fromParticipantId' => ['type' => 'string'],
            'fromName' => ['type' => ['string', 'null']],
            'toParticipantId' => ['type' => 'string'],
            'toName' => ['type' => ['string', 'null']],
            'amount' => ['type' => 'number'],
            'received' => ['type' => 'boolean'],
            'journalVerified' => ['type' => 'boolean'],
            'receivedAt' => ['type' => ['string', 'null']],
            'canConfirm' => ['type' => 'boolean'],
        ],
    ];

    public const array CLOSING_CHECKS = [
        'type' => 'object',
        'required' => ['pendingContributionCount', 'unsoldProducts', 'marginPercent', 'transfersTotal', 'transfersReceived'],
        'properties' => [
            'pendingContributionCount' => ['type' => 'integer'],
            'unsoldProducts' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'required' => ['typeId', 'typeName', 'quantity'],
                    'properties' => [
                        'typeId' => ['type' => 'integer'],
                        'typeName' => ['type' => 'string'],
                        'quantity' => ['type' => 'integer'],
                    ],
                ],
            ],
            'marginPercent' => ['type' => ['number', 'null']],
            'transfersTotal' => ['type' => ['integer', 'null']],
            'transfersReceived' => ['type' => ['integer', 'null']],
        ],
    ];

    public const array CONTRACT_CANDIDATE = [
        'type' => 'object',
        'required' => [
            'contractId', 'typeId', 'typeName', 'quantity', 'price', 'unitPrice', 'completedAt', 'sellerCharacterId',
            'sellerCharacterName', 'contractFees',
        ],
        'properties' => [
            'contractId' => ['type' => 'integer'],
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => 'string'],
            'quantity' => ['type' => 'integer'],
            'price' => ['type' => 'number'],
            'unitPrice' => ['type' => 'number'],
            'completedAt' => ['type' => 'string'],
            'sellerCharacterId' => ['type' => 'integer'],
            'sellerCharacterName' => ['type' => 'string'],
            'contractFees' => ['type' => ['number', 'null']],
        ],
    ];

    public const array UNREADABLE_CHARACTER = [
        'type' => 'object',
        'required' => ['characterId', 'reason'],
        'properties' => [
            'characterId' => ['type' => 'integer'],
            'reason' => ['type' => 'string', 'enum' => self::CONTRACT_UNREADABLE_REASONS],
        ],
    ];

    public const array ALLOCATION_LINE = [
        'type' => 'object',
        'required' => ['bomItemId', 'typeName', 'quantity'],
        'properties' => [
            'bomItemId' => ['type' => 'string'],
            'typeName' => ['type' => 'string'],
            'quantity' => ['type' => 'integer'],
        ],
    ];

    public const array MATERIAL_MATCH = [
        'type' => 'object',
        'required' => ['date', 'quantity', 'unitPrice'],
        'properties' => [
            'date' => ['type' => 'string'],
            'quantity' => ['type' => 'integer'],
            'unitPrice' => ['type' => 'number'],
        ],
    ];

    public const array SURPLUS_LINE = [
        'type' => 'object',
        'required' => [
            'lineId', 'typeId', 'typeName', 'requiredQuantity', 'contributedQuantity', 'surplusQuantity', 'unitPrice',
            'surplusValue', 'source',
        ],
        'properties' => [
            'lineId' => ['type' => 'string'],
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => 'string'],
            'requiredQuantity' => ['type' => 'integer'],
            'contributedQuantity' => ['type' => 'integer'],
            'surplusQuantity' => ['type' => 'integer'],
            'unitPrice' => ['type' => ['number', 'null']],
            'surplusValue' => ['type' => ['number', 'null']],
            'source' => ['type' => 'string', 'enum' => self::SURPLUS_SOURCES],
        ],
    ];
}
