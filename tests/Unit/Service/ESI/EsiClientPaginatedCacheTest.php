<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ESI;

use App\Entity\Character;
use App\Entity\EveToken;
use App\Service\ESI\EsiClient;
use App\Service\ESI\TokenManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Uid\Uuid;

#[CoversClass(EsiClient::class)]
#[Group('issue-2057')]
final class EsiClientPaginatedCacheTest extends TestCase
{
    private const string BASE_URL = 'https://esi.test/latest';
    private const string CONTRACTS_PATH = '/characters/2112205701/contracts/';
    private const string FIRST_CHARACTER_UUID = '00000000-0000-4000-8000-000000205701';
    private const string SECOND_CHARACTER_UUID = '00000000-0000-4000-8000-000000205702';

    /** @var list<string> */
    private array $requestedPaths = [];

    public function testSecondReadWithinExpiresMakesNoEsiCallAndReturnsEveryPage(): void
    {
        $esiClient = $this->esiClientAnswering([
            self::CONTRACTS_PATH.'?page=1' => [$this->page([['contract_id' => 1]], pages: 2)],
            self::CONTRACTS_PATH.'?page=2' => [$this->page([['contract_id' => 2]], pages: 2)],
        ]);
        $token = $this->tokenOf(self::FIRST_CHARACTER_UUID);

        $first = $esiClient->getPaginatedWithCache(self::CONTRACTS_PATH, $token);
        $second = $esiClient->getPaginatedWithCache(self::CONTRACTS_PATH, $token);

        self::assertSame([['contract_id' => 1], ['contract_id' => 2]], $first);
        self::assertSame($first, $second);
        self::assertCount(2, $this->requestedPaths);
    }

    public function testReadAfterExpiresReadsEsiAgain(): void
    {
        $esiClient = $this->esiClientAnswering([
            self::CONTRACTS_PATH.'?page=1' => [
                $this->page([['contract_id' => 1]], expiresIn: '-1 minute'),
                $this->page([['contract_id' => 3]]),
            ],
        ]);
        $token = $this->tokenOf(self::FIRST_CHARACTER_UUID);

        $esiClient->getPaginatedWithCache(self::CONTRACTS_PATH, $token);
        $refreshed = $esiClient->getPaginatedWithCache(self::CONTRACTS_PATH, $token);

        self::assertSame([['contract_id' => 3]], $refreshed);
        self::assertCount(2, $this->requestedPaths);
    }

    public function testTwoCharactersNeverShareACachedCopy(): void
    {
        $esiClient = $this->esiClientAnswering([
            self::CONTRACTS_PATH.'?page=1' => [
                $this->page([['contract_id' => 1]]),
                $this->page([['contract_id' => 9]]),
            ],
        ]);

        $first = $esiClient->getPaginatedWithCache(self::CONTRACTS_PATH, $this->tokenOf(self::FIRST_CHARACTER_UUID));
        $second = $esiClient->getPaginatedWithCache(self::CONTRACTS_PATH, $this->tokenOf(self::SECOND_CHARACTER_UUID));

        self::assertSame([['contract_id' => 1]], $first);
        self::assertSame([['contract_id' => 9]], $second);
        self::assertCount(2, $this->requestedPaths);
    }

    public function testPlainPaginatedReadStillGoesToEsiEveryTime(): void
    {
        $esiClient = $this->esiClientAnswering([
            self::CONTRACTS_PATH.'?page=1' => [$this->page([['contract_id' => 1]]), $this->page([['contract_id' => 1]])],
        ]);
        $token = $this->tokenOf(self::FIRST_CHARACTER_UUID);

        $esiClient->getPaginated(self::CONTRACTS_PATH, $token);
        $esiClient->getPaginated(self::CONTRACTS_PATH, $token);

        self::assertCount(2, $this->requestedPaths);
    }

    /**
     * @param array<string, list<MockResponse>> $answersByPath
     */
    private function esiClientAnswering(array $answersByPath): EsiClient
    {
        $httpClient = new MockHttpClient(function (string $method, string $url) use (&$answersByPath): MockResponse {
            $path = substr($url, strlen(self::BASE_URL));
            $this->requestedPaths[] = $path;
            $answer = isset($answersByPath[$path]) ? array_shift($answersByPath[$path]) : null;

            return $answer ?? self::fail('Unexpected request: '.$url);
        });

        return new EsiClient(
            $httpClient,
            new TagAwareAdapter(new ArrayAdapter()),
            $this->createStub(TokenManager::class),
            self::BASE_URL,
            new NullLogger(),
            new MockClock(),
        );
    }

    /**
     * @param array<mixed> $body
     */
    private function page(array $body, int $pages = 1, string $expiresIn = '+5 minutes'): MockResponse
    {
        return new MockResponse(json_encode($body, JSON_THROW_ON_ERROR), [
            'http_code' => 200,
            'response_headers' => [
                'Content-Type' => 'application/json',
                'X-Pages' => (string) $pages,
                'Expires' => (new \DateTimeImmutable($expiresIn, new \DateTimeZone('UTC')))->format('D, d M Y H:i:s \G\M\T'),
            ],
        ]);
    }

    private function tokenOf(string $characterUuid): EveToken
    {
        $character = new Character();
        new \ReflectionProperty(Character::class, 'id')->setValue($character, Uuid::fromString($characterUuid));
        $token = new EveToken();
        $token->setCharacter($character);

        return $token;
    }
}
