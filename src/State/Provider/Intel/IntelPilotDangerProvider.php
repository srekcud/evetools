<?php

declare(strict_types=1);

namespace App\State\Provider\Intel;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Intel\IntelPilotDanger;
use App\Exception\EsiApiException;
use App\Service\Account\AuthenticatedUser;
use App\Service\Intel\IntelPilotDangerReader;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * @implements ProviderInterface<IntelPilotDanger>
 */
final readonly class IntelPilotDangerProvider implements ProviderInterface
{
    private const int MAXIMUM_PILOTS = 20;
    private const int BAD_GATEWAY = 502;

    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private IntelPilotDangerReader $dangerReader,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): IntelPilotDanger
    {
        $user = $this->authenticatedUser->require();
        $characterIds = IntelQueryParameters::positiveIntList(IntelQueryParameters::of($context), 'ids', self::MAXIMUM_PILOTS);
        if ([] === $characterIds) {
            throw new UnprocessableEntityHttpException('The "ids" parameter is required');
        }

        $danger = new IntelPilotDanger();
        try {
            $result = $this->dangerReader->read($user, $characterIds);
        } catch (EsiApiException|\UnexpectedValueException $exception) {
            throw new HttpException(self::BAD_GATEWAY, 'The EVE API could not provide the pilot standings', $exception);
        }
        $danger->retryAfterSeconds = $result['retryAfterSeconds'];
        $danger->pilots = $result['pilots'];

        return $danger;
    }
}
