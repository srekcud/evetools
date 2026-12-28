<?php

declare(strict_types=1);

namespace App\State\Processor\Escalation;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Escalation\EscalationResource;
use App\ApiResource\Input\Escalation\CreateEscalationInput;
use App\Entity\Escalation;
use App\Enum\EscalationVisibility;
use App\Service\Account\AuthenticatedUser;
use App\Service\Mercure\MercurePublisherService;
use App\State\Provider\Escalation\EscalationResourceMapper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * @implements ProcessorInterface<CreateEscalationInput, EscalationResource>
 */
class CreateEscalationProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly EntityManagerInterface $em,
        private readonly MercurePublisherService $mercurePublisher,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): EscalationResource
    {
        $user = $this->authenticatedUser->require();

        assert($data instanceof CreateEscalationInput);

        // Find the character
        $character = null;
        foreach ($user->getCharacters() as $c) {
            if ($c->getEveCharacterId() === $data->characterId) {
                $character = $c;
                break;
            }
        }

        if ($character === null) {
            throw new BadRequestHttpException('Character not found');
        }

        $timerHours = min(72.0, max(0.1, $data->timerHours));

        // Validate visibility
        $visibility = EscalationVisibility::tryFrom($data->visibility) ?? EscalationVisibility::Perso;

        $escalation = new Escalation();
        $escalation->setUser($user);
        $escalation->setCharacterId($character->getEveCharacterId());
        $escalation->setCharacterName($character->getName());
        $escalation->setType($data->type);
        $escalation->setSolarSystemId($data->solarSystemId);
        $escalation->setSolarSystemName($data->solarSystemName);
        $escalation->setSecurityStatus($data->securityStatus);
        $escalation->setPrice($data->price);
        $escalation->setCorporationId($character->getCorporationId());
        $escalation->setAllianceId($character->getAllianceId());
        $escalation->setNotes($data->notes);
        $escalation->setVisibility($visibility);
        $escalation->setExpiresAt(new \DateTimeImmutable(sprintf('+%d minutes', (int) ($timerHours * 60))));

        $this->em->persist($escalation);
        $this->em->flush();

        // Publish Mercure event for non-personal escalations
        if ($visibility !== EscalationVisibility::Perso) {
            $this->mercurePublisher->publishEscalationEvent(
                'created',
                [
                    'id' => $escalation->getId()?->toRfc4122(),
                    'type' => $escalation->getType(),
                    'solarSystemName' => $escalation->getSolarSystemName(),
                    'characterName' => $escalation->getCharacterName(),
                    'visibility' => $visibility->value,
                ],
                $escalation->getCorporationId(),
                $escalation->getAllianceId(),
                $visibility->value,
            );
        }

        return EscalationResourceMapper::toResource($escalation, true);
    }
}
