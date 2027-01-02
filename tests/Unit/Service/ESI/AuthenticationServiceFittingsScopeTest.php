<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ESI;

use App\Constant\EveConstants;
use App\Repository\CharacterRepository;
use App\Service\ESI\AuthenticationService;
use App\Service\ESI\CharacterService;
use App\Service\ESI\TokenManager;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[CoversClass(AuthenticationService::class)]
#[Group('issue-2219')]
final class AuthenticationServiceFittingsScopeTest extends TestCase
{
    private const string FITTINGS_SCOPE = 'esi-fittings.read_fittings.v1';

    public function testFittingsScopeConstantNamesTheEsiScope(): void
    {
        self::assertSame(self::FITTINGS_SCOPE, EveConstants::CHARACTER_FITTINGS_SCOPE);
    }

    public function testFittingsScopeIsRequired(): void
    {
        self::assertContains(self::FITTINGS_SCOPE, AuthenticationService::getRequiredScopes());
    }

    public function testAuthorizationUrlAsksForTheFittingsScope(): void
    {
        $service = new AuthenticationService(
            $this->createStub(HttpClientInterface::class),
            $this->createStub(TokenManager::class),
            $this->createStub(CharacterService::class),
            $this->createStub(CharacterRepository::class),
            $this->createStub(EntityManagerInterface::class),
            'test_client_id',
            'test_client_secret',
            'https://evetools.local/api/auth/eve/callback',
        );
        $query = [];
        parse_str((string) parse_url($service->getAuthorizationUrl('state-2219'), PHP_URL_QUERY), $query);

        self::assertContains(self::FITTINGS_SCOPE, explode(' ', $query['scope']));
    }
}
