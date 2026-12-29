<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Provider\ShoppingList;

use ApiPlatform\Metadata\Get;
use App\Entity\Character;
use App\Entity\EveToken;
use App\Entity\User;
use App\Exception\EsiApiException;
use App\Service\Account\AuthenticatedUser;
use App\Service\ESI\EsiClient;
use App\State\Provider\ShoppingList\StructureSearchProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

#[CoversClass(StructureSearchProvider::class)]
#[Group('issue-1965')]
class StructureSearchProviderTest extends TestCase
{
    private const int STRUCTURE_ID = 1049588174021;

    public function testAnEsiFailureOnTheSearchIsFlaggedNotShownAsAnEmptyResult(): void
    {
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('get')->willThrowException(EsiApiException::fromResponse(503, 'ESI unavailable'));

        $resource = $this->provider($esiClient, 'Perimeter')->provide(new Get());

        $this->assertTrue($resource->searchFailed);
        $this->assertSame([], $resource->results);
    }

    public function testASearchThatMatchesNothingIsAnEmptyResultWithoutFailure(): void
    {
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('get')->willReturn([]);

        $resource = $this->provider($esiClient, 'Perimeter')->provide(new Get());

        $this->assertFalse($resource->searchFailed);
        $this->assertSame([], $resource->results);
    }

    public function testASuccessfulSearchReturnsItsStructuresWithoutFailure(): void
    {
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('get')->willReturnCallback(
            static fn (string $endpoint): array => str_contains($endpoint, '/search/')
                ? ['structure' => [self::STRUCTURE_ID]]
                : ['name' => 'Perimeter - Keepstar', 'type_id' => 35834, 'solar_system_id' => 30000144],
        );

        $resource = $this->provider($esiClient, 'Perimeter')->provide(new Get());

        $this->assertFalse($resource->searchFailed);
        $this->assertCount(1, $resource->results);
        $this->assertSame(self::STRUCTURE_ID, $resource->results[0]->id);
        $this->assertSame('Perimeter - Keepstar', $resource->results[0]->name);
    }

    public function testAQueryUnderTheMinimumLengthIsNotASearchFailure(): void
    {
        $esiClient = $this->createStub(EsiClient::class);

        $resource = $this->provider($esiClient, 'Pe')->provide(new Get());

        $this->assertFalse($resource->searchFailed);
        $this->assertSame([], $resource->results);
    }

    private function provider(EsiClient $esiClient, string $query): StructureSearchProvider
    {
        $character = (new Character())->setEveCharacterId(90000001)->setEveToken(new EveToken());
        $user = (new User())->addCharacter($character);
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);
        $requestStack = new RequestStack();
        $requestStack->push(new Request(['q' => $query]));

        return new StructureSearchProvider(new AuthenticatedUser($security), $esiClient, $requestStack, new NullLogger());
    }
}
