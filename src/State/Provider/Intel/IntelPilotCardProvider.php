<?php

declare(strict_types=1);

namespace App\State\Provider\Intel;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Intel\IntelPilotCard;
use App\Exception\EsiApiException;
use App\Service\Account\AuthenticatedUser;
use App\Service\Intel\IntelPilotCardReader;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProviderInterface<IntelPilotCard>
 */
final readonly class IntelPilotCardProvider implements ProviderInterface
{
    private const int BAD_GATEWAY = 502;

    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private IntelPilotCardReader $cardReader,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): IntelPilotCard
    {
        $user = $this->authenticatedUser->require();
        $characterId = IntelQueryParameters::requiredPositiveInt(IntelQueryParameters::of($context), 'characterId');

        try {
            $pilotCard = $this->cardReader->read($user, $characterId);
        } catch (EsiApiException|\UnexpectedValueException $exception) {
            throw new HttpException(self::BAD_GATEWAY, 'The EVE API could not provide the pilot card', $exception);
        }
        if (null === $pilotCard) {
            throw new NotFoundHttpException('Unknown character');
        }

        $card = new IntelPilotCard();
        $card->characterId = $pilotCard['characterId'];
        $card->name = $pilotCard['name'];
        $card->corporation = $pilotCard['corporation'];
        $card->alliance = $pilotCard['alliance'];
        $card->standing = $pilotCard['standing'];
        $card->profile = $pilotCard['profile'];
        $card->zkillboard = $pilotCard['zkillboard'];

        return $card;
    }
}
