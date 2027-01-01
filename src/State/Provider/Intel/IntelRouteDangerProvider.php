<?php

declare(strict_types=1);

namespace App\State\Provider\Intel;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Intel\IntelRouteDanger;
use App\Service\Account\AuthenticatedUser;
use App\Service\Intel\IntelRouteDangerReader;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * @implements ProviderInterface<IntelRouteDanger>
 */
final readonly class IntelRouteDangerProvider implements ProviderInterface
{
    private const int MAXIMUM_SYSTEMS = 20;

    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private IntelRouteDangerReader $dangerReader,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): IntelRouteDanger
    {
        $this->authenticatedUser->require();
        $solarSystemIds = IntelQueryParameters::positiveIntList(IntelQueryParameters::of($context), 'ids', self::MAXIMUM_SYSTEMS);
        if ([] === $solarSystemIds) {
            throw new UnprocessableEntityHttpException('The "ids" parameter is required');
        }

        $result = $this->dangerReader->read($solarSystemIds);
        $danger = new IntelRouteDanger();
        $danger->retryAfterSeconds = $result['retryAfterSeconds'];
        $danger->systems = $result['systems'];

        return $danger;
    }
}
