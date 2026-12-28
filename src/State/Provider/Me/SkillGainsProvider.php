<?php

declare(strict_types=1);

namespace App\State\Provider\Me;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Me\SkillGainsResource;
use App\Repository\CharacterRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Skills\SkillGainEstimator;
use App\Service\Industry\Skills\SkillGainLine;
use App\Service\TypeNameResolver;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;

/**
 * @implements ProviderInterface<SkillGainsResource>
 */
class SkillGainsProvider implements ProviderInterface
{
    private const int PERIOD_DAYS = 30;

    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly CharacterRepository $characterRepository,
        private readonly SkillGainEstimator $skillGainEstimator,
        private readonly TypeNameResolver $typeNameResolver,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): SkillGainsResource
    {
        $user = $this->authenticatedUser->require();

        $characterId = (string) $uriVariables['characterId'];
        $character = Uuid::isValid($characterId) ? $this->characterRepository->find(Uuid::fromString($characterId)) : null;
        if ($character === null || $character->getUser() !== $user) {
            throw new NotFoundHttpException('Character not found');
        }

        $to = new \DateTimeImmutable();
        $from = $to->modify('-' . self::PERIOD_DAYS . ' days');
        $report = $this->skillGainEstimator->estimate($user, $character, $from, $to);

        $skillNames = $this->typeNameResolver->findNames(array_map(static fn (SkillGainLine $line): int => $line->skillId, $report->lines));

        $resource = new SkillGainsResource();
        $resource->characterId = $characterId;
        $resource->period = ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'days' => self::PERIOD_DAYS];
        $resource->iskPerHour = $report->iskPerHour;
        $resource->lines = array_map(static fn (SkillGainLine $line): array => [
            'skillId' => $line->skillId,
            'skillName' => $skillNames[$line->skillId] ?? null,
            'currentLevel' => $line->currentLevel,
            'targetLevel' => $line->targetLevel,
            'effect' => $line->effect->value,
            'hoursSavedPerMonth' => $line->hoursSavedPerMonth,
            'monthlyGain' => $line->monthlyGain,
            'gainUnknownReason' => $line->gainUnknownReason?->value,
            'trainingSeconds' => $line->trainingSeconds,
            'trainingUnknownReason' => $line->trainingUnknownReason?->value,
            'gainPerTrainingDay' => $line->gainPerTrainingDay,
        ], $report->lines);

        return $resource;
    }
}
