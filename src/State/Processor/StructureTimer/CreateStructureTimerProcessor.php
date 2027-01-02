<?php

declare(strict_types=1);

namespace App\State\Processor\StructureTimer;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Input\StructureTimer\CreateStructureTimerInput;
use App\ApiResource\StructureTimer\StructureTimerResource;
use App\Entity\StructureTimer;
use App\Enum\StructureTimerKind;
use App\Enum\StructureTimerSource;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Mercure\MercurePublisherService;
use App\State\Mapper\StructureTimer\StructureTimerResourceMapper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * @implements ProcessorInterface<CreateStructureTimerInput, StructureTimerResource>
 */
final readonly class CreateStructureTimerProcessor implements ProcessorInterface
{
    private const string MAX_EXIT_HORIZON = '+30 days';

    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private EntityManagerInterface $entityManager,
        private MapSolarSystemRepository $solarSystemRepository,
        private StructureTimerResourceMapper $mapper,
        private MercurePublisherService $mercurePublisher,
        private ClockInterface $clock,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): StructureTimerResource
    {
        $user = $this->authenticatedUser->require();
        \assert($data instanceof CreateStructureTimerInput);

        if (!\in_array($data->corporationId, $user->getPlayerCorporationIds(), true)) {
            throw new AccessDeniedHttpException('Not a member of this corporation');
        }

        $now = $this->clock->now();
        $exitAt = new \DateTimeImmutable($data->exitAt);
        if ($exitAt <= $now || $exitAt > $now->modify(self::MAX_EXIT_HORIZON)) {
            throw new UnprocessableEntityHttpException('The exit time must be in the future and within 30 days');
        }

        if ($this->solarSystemRepository->findBySolarSystemId($data->solarSystemId) === null) {
            throw new UnprocessableEntityHttpException('Unknown solar system');
        }

        $timer = new StructureTimer(
            corporationId: $data->corporationId,
            kind: StructureTimerKind::from($data->kind),
            source: StructureTimerSource::Manual,
            exitAt: $exitAt,
            createdAt: $now,
            solarSystemId: $data->solarSystemId,
            structureName: $this->blankToNull($data->structureName),
            createdBy: $user,
            note: $this->blankToNull($data->note),
        );
        $this->entityManager->persist($timer);
        $this->entityManager->flush();
        $this->mercurePublisher->publishStructureTimersChanged($data->corporationId);

        return $this->mapper->toResource($timer);
    }

    private function blankToNull(?string $text): ?string
    {
        $trimmed = $text === null ? '' : trim($text);

        return $trimmed === '' ? null : $trimmed;
    }
}
