<?php

declare(strict_types=1);

namespace App\State\Provider\Intel;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Intel\IntelSystemStats;
use App\Exception\EsiApiException;
use App\Service\Intel\IntelCurrentUser;
use App\Service\Intel\IntelSystemStatsReader;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * @implements ProviderInterface<IntelSystemStats>
 */
final readonly class IntelSystemStatsProvider implements ProviderInterface
{
    private const int MAXIMUM_SYSTEMS = 50;
    private const int BAD_GATEWAY = 502;

    public function __construct(
        private IntelCurrentUser $currentUser,
        private IntelSystemStatsReader $statsReader,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): IntelSystemStats
    {
        $this->currentUser->get();
        $solarSystemIds = IntelQueryParameters::positiveIntList(IntelQueryParameters::of($context), 'ids', self::MAXIMUM_SYSTEMS);
        if ([] === $solarSystemIds) {
            throw new UnprocessableEntityHttpException('The "ids" parameter is required');
        }

        $stats = new IntelSystemStats();
        try {
            $stats->systems = $this->statsReader->read($solarSystemIds);
        } catch (EsiApiException|\UnexpectedValueException $exception) {
            throw new HttpException(self::BAD_GATEWAY, 'The EVE API could not provide the system statistics: '.$exception->getMessage(), $exception);
        }

        return $stats;
    }
}
