<?php

declare(strict_types=1);

namespace App\ApiResource\Me;

final class SkillGainsSchema
{
    public const array PERIOD = [
        'type' => 'object',
        'required' => ['from', 'to', 'days'],
        'properties' => [
            'from' => ['type' => 'string'],
            'to' => ['type' => 'string'],
            'days' => ['type' => 'integer'],
        ],
    ];

    public const array LINE = [
        'type' => 'object',
        'required' => [
            'skillId', 'skillName', 'currentLevel', 'targetLevel', 'effect', 'hoursSavedPerMonth', 'monthlyGain',
            'gainUnknownReason', 'trainingSeconds', 'trainingUnknownReason', 'gainPerTrainingDay',
        ],
        'properties' => [
            'skillId' => ['type' => 'integer'],
            'skillName' => ['type' => ['string', 'null']],
            'currentLevel' => ['type' => 'integer'],
            'targetLevel' => ['type' => 'integer'],
            'effect' => [
                'type' => 'string',
                'enum' => [
                    'manufacturing_time', 'reaction_time', 'invention_chance',
                    'manufacturing_slot', 'reaction_slot', 'science_slot',
                ],
            ],
            'hoursSavedPerMonth' => ['type' => ['number', 'null']],
            'monthlyGain' => ['type' => ['number', 'null']],
            'gainUnknownReason' => [
                'type' => ['string', 'null'],
                'enum' => ['skills_not_synchronized', 'project_jobs_not_cached', 'isk_per_hour_unknown', null],
            ],
            'trainingSeconds' => ['type' => ['integer', 'null']],
            'trainingUnknownReason' => [
                'type' => ['string', 'null'],
                'enum' => [
                    'attributes_not_synchronized', 'skill_not_in_sde', 'skill_points_unknown',
                    'active_level_below_trained_level', 'max_level_reached', null,
                ],
            ],
            'gainPerTrainingDay' => ['type' => ['number', 'null']],
        ],
    ];
}
