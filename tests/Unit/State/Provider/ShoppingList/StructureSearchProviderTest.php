<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Provider\ShoppingList;

use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use App\Entity\Character;
use App\Entity\EveToken;
use App\Entity\User;
use App\Exception\EsiApiException;
use App\Repository\CachedStructureRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\ESI\EsiClient;
use App\Service\ESI\Structure\StructureResolver;
use App\State\Provider\ShoppingList\StructureSearchProvider;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

#[CoversClass(StructureSearchProvider::class)]
final class StructureSearchProviderTest extends TestCase
{
    private const int EVE_CHARACTER_ID = 2112000001;
    private const int ACCESSIBLE_STRUCTURE_ID = 1035466617947;
    private const int FORBIDDEN_STRUCTURE_ID = 1035466617948;
    private const int NAMELESS_STRUCTURE_ID = 1035466617949;
    private const int SOLAR_SYSTEM_ID = 30000142;
    private const int AZBEL_TYPE_ID = 35826;

    public function testOnlyStructuresTheCharacterCanReadAreOffered(): void
    {
        $results = $this->search([
            self::ACCESSIBLE_STRUCTURE_ID => ['name' => 'Jita - Azbel One', 'solar_system_id' => self::SOLAR_SYSTEM_ID, 'type_id' => self::AZBEL_TYPE_ID, 'owner_id' => 98000001],
            self::FORBIDDEN_STRUCTURE_ID => EsiApiException::forbidden('Forbidden', '/universe/structures/' . self::FORBIDDEN_STRUCTURE_ID . '/'),
        ]);

        self::assertCount(1, $results);
        self::assertSame(self::ACCESSIBLE_STRUCTURE_ID, $results[0]->id);
        self::assertSame('Jita - Azbel One', $results[0]->name);
        self::assertSame(self::AZBEL_TYPE_ID, $results[0]->typeId);
        self::assertSame(self::SOLAR_SYSTEM_ID, $results[0]->solarSystemId);
    }

    public function testAnUnreadableStructureDoesNotHideTheOnesAfterIt(): void
    {
        $results = $this->search([
            self::FORBIDDEN_STRUCTURE_ID => EsiApiException::forbidden('Forbidden', '/universe/structures/' . self::FORBIDDEN_STRUCTURE_ID . '/'),
            self::ACCESSIBLE_STRUCTURE_ID => ['name' => 'Jita - Azbel One', 'solar_system_id' => self::SOLAR_SYSTEM_ID, 'type_id' => self::AZBEL_TYPE_ID],
        ]);

        self::assertSame([self::ACCESSIBLE_STRUCTURE_ID], array_column($results, 'id'));
    }

    public function testAStructureWithoutAnExplicitNameIsNotOfferedUnderAPlaceholderName(): void
    {
        $results = $this->search([
            self::NAMELESS_STRUCTURE_ID => ['solar_system_id' => self::SOLAR_SYSTEM_ID, 'type_id' => self::AZBEL_TYPE_ID],
        ]);

        self::assertSame([], $results);
    }

    #[Group('issue-1965')]
    public function testAnEsiFailureOnTheSearchIsFlaggedNotShownAsAnEmptyResult(): void
    {
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('get')->willThrowException(EsiApiException::fromResponse(503, 'ESI unavailable'));

        $resource = $this->provider($esiClient, 'Perimeter')->provide(new Get());

        $this->assertTrue($resource->searchFailed);
        $this->assertSame([], $resource->results);
    }

    #[Group('issue-1965')]
    public function testASearchThatMatchesNothingIsAnEmptyResultWithoutFailure(): void
    {
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('get')->willReturn([]);

        $resource = $this->provider($esiClient, 'Perimeter')->provide(new Get());

        $this->assertFalse($resource->searchFailed);
        $this->assertSame([], $resource->results);
    }

    #[Group('issue-1965')]
    public function testASuccessfulSearchReturnsItsStructuresWithoutFailure(): void
    {
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('get')->willReturnCallback(
            static fn (string $endpoint): array => str_contains($endpoint, '/search/')
                ? ['structure' => [self::ACCESSIBLE_STRUCTURE_ID]]
                : ['name' => 'Perimeter - Keepstar', 'type_id' => 35834, 'solar_system_id' => 30000144],
        );

        $resource = $this->provider($esiClient, 'Perimeter')->provide(new Get());

        $this->assertFalse($resource->searchFailed);
        $this->assertCount(1, $resource->results);
        $this->assertSame(self::ACCESSIBLE_STRUCTURE_ID, $resource->results[0]->id);
        $this->assertSame('Perimeter - Keepstar', $resource->results[0]->name);
    }

    #[Group('issue-1965')]
    public function testAQueryUnderTheMinimumLengthIsNotASearchFailure(): void
    {
        $esiClient = $this->createStub(EsiClient::class);

        $resource = $this->provider($esiClient, 'Pe')->provide(new Get());

        $this->assertFalse($resource->searchFailed);
        $this->assertSame([], $resource->results);
    }

    /**
     * @param array<int, array<string, mixed>|EsiApiException> $structureAnswers
     * @return list<\App\ApiResource\ShoppingList\StructureSearchResultResource>
     */
    private function search(array $structureAnswers): array
    {
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('get')->willReturnCallback(static function (string $endpoint) use ($structureAnswers): array {
            if (str_starts_with($endpoint, '/characters/')) {
                return ['structure' => array_keys($structureAnswers)];
            }

            foreach ($structureAnswers as $structureId => $answer) {
                if ($endpoint === sprintf('/universe/structures/%d/', $structureId)) {
                    return $answer instanceof EsiApiException ? throw $answer : $answer;
                }
            }

            throw new \LogicException('Unexpected ESI endpoint ' . $endpoint);
        });

        return $this->provider($esiClient, 'Azbel')->provide(new GetCollection())->results;
    }

    private function provider(EsiClient $esiClient, string $query): StructureSearchProvider
    {
        $character = $this->createStub(Character::class);
        $character->method('getEveToken')->willReturn($this->createStub(EveToken::class));
        $character->method('getEveCharacterId')->willReturn(self::EVE_CHARACTER_ID);
        $user = $this->createStub(User::class);
        $user->method('getCharacters')->willReturn(new ArrayCollection([$character]));
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);
        $requestStack = new RequestStack();
        $requestStack->push(new Request(['q' => $query]));

        return new StructureSearchProvider(
            new AuthenticatedUser($security),
            $esiClient,
            new StructureResolver($esiClient, $this->createStub(CachedStructureRepository::class), $this->createStub(EntityManagerInterface::class), new NullLogger()),
            $requestStack,
            new NullLogger(),
        );
    }
}
