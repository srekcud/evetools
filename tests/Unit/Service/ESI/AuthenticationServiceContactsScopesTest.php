<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ESI;

use App\Repository\CharacterRepository;
use App\Service\ESI\AuthenticationService;
use App\Service\ESI\CharacterService;
use App\Service\ESI\TokenManager;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[CoversClass(AuthenticationService::class)]
#[Group('issue-1666')]
final class AuthenticationServiceContactsScopesTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function contactsScopes(): iterable
    {
        yield 'corporation contacts' => ['esi-corporations.read_contacts.v1'];
        yield 'alliance contacts' => ['esi-alliances.read_contacts.v1'];
    }

    #[DataProvider('contactsScopes')]
    public function testContactsScopeIsRequired(string $scope): void
    {
        self::assertContains($scope, AuthenticationService::getRequiredScopes());
    }

    #[DataProvider('contactsScopes')]
    public function testAuthorizationUrlAsksForContactsScope(string $scope): void
    {
        $query = [];
        parse_str((string) parse_url($this->authenticationService()->getAuthorizationUrl('state-1666'), PHP_URL_QUERY), $query);

        self::assertContains($scope, explode(' ', $query['scope']));
    }

    public function testStandingsScopeIsStillRequired(): void
    {
        self::assertContains('esi-characters.read_standings.v1', AuthenticationService::getRequiredScopes());
    }

    public function testRequiredScopesHaveNoDuplicate(): void
    {
        $scopes = AuthenticationService::getRequiredScopes();

        self::assertCount(count($scopes), array_unique($scopes));
    }

    private function authenticationService(): AuthenticationService
    {
        return new AuthenticationService(
            $this->createStub(HttpClientInterface::class),
            $this->createStub(TokenManager::class),
            $this->createStub(CharacterService::class),
            $this->createStub(CharacterRepository::class),
            $this->createStub(EntityManagerInterface::class),
            'test_client_id',
            'test_client_secret',
            'https://evetools.local/api/auth/eve/callback',
        );
    }
}
