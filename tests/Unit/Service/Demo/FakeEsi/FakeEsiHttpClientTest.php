<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Demo\FakeEsi;

use App\Entity\Character;
use App\Entity\EveToken;
use App\Service\Demo\DemoAccounts;
use App\Service\Demo\DemoCast;
use App\Service\Demo\DemoIndustry;
use App\Service\Demo\FakeEsi\FakeEsiHttpClient;
use App\Service\ESI\Dto\EsiBatchRequest;
use App\Service\ESI\EsiClient;
use App\Service\ESI\TokenManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

#[CoversClass(FakeEsiHttpClient::class)]
#[Group('issue-1912')]
final class FakeEsiHttpClientTest extends TestCase
{
    private const string BASE_URL = 'https://esi.evetech.net/latest';
    private const string NOW = '2031-03-15T12:00:00Z';
    private const string OTHER_TOKEN = 'real-access-token';
    private const int MAIN_CHARACTER_ID = 2_147_100_001;
    private const int SECOND_CHARACTER_ID = 2_147_100_002;
    private const int OUTSIDE_CHARACTER_ID = 95_000_123;
    private const int OUTSIDE_CORPORATION_ID = 98_000_456;
    private const int DELEGATED_STATUS = 418;

    /** @var list<string> */
    private array $delegatedUrls = [];

    /** @var list<string> */
    private array $logMessages = [];

    public function testServesTheDemoWalletBalanceFromTheFixtureWithoutCallingTheRealClient(): void
    {
        $response = $this->demoGet('/characters/' . self::MAIN_CHARACTER_ID . '/wallet/?datasource=tranquility');

        self::assertSame(200, $response->getStatusCode());
        $balances = $this->fixture('wallet');
        $balance = json_decode($response->getContent(), false, 512, JSON_THROW_ON_ERROR);
        self::assertSame($balances[(string) self::MAIN_CHARACTER_ID], $balance);
        self::assertGreaterThan(0, $balance);
        self::assertNotEquals($balances[(string) self::SECOND_CHARACTER_ID], $balance);
        foreach (['etag', 'x-pages', 'x-esi-error-limit-remain', 'x-ratelimit-remaining'] as $header) {
            self::assertArrayNotHasKey($header, $response->getHeaders());
        }
        self::assertSame([], $this->delegatedUrls);
    }

    public function testDelegatesTheDemoWalletWhenTheSwitchIsOff(): void
    {
        $path = '/characters/' . self::MAIN_CHARACTER_ID . '/wallet/';

        $response = $this->get($this->fakeEsi(enabled: false), $path, DemoAccounts::PLACEHOLDER_TOKEN);

        self::assertSame(self::DELEGATED_STATUS, $response->getStatusCode());
        self::assertSame([self::BASE_URL . $path], $this->delegatedUrls);
    }

    public function testDelegatesARequestCarryingAnotherToken(): void
    {
        $path = '/characters/' . self::OUTSIDE_CHARACTER_ID . '/wallet/';

        $response = $this->get($this->fakeEsi(), $path, self::OTHER_TOKEN);

        self::assertSame(self::DELEGATED_STATUS, $response->getStatusCode());
        self::assertSame([self::BASE_URL . $path], $this->delegatedUrls);
    }

    public function testDelegatesAPublicRequestWithoutToken(): void
    {
        $path = '/markets/10000002/history/?type_id=34';

        $response = $this->get($this->fakeEsi(), $path, null);

        self::assertSame(self::DELEGATED_STATUS, $response->getStatusCode());
        self::assertSame([self::BASE_URL . $path], $this->delegatedUrls);
    }

    public function testAnswers404AndLogsAnUnknownRouteOrMethodOfADemoRequest(): void
    {
        $unknownRoute = $this->demoGet('/characters/' . self::MAIN_CHARACTER_ID . '/skills/');
        $unknownMethod = $this->fakeEsi()->request('POST', self::BASE_URL . '/characters/' . self::MAIN_CHARACTER_ID . '/wallet/', $this->options(DemoAccounts::PLACEHOLDER_TOKEN));

        self::assertSame([404, 404], [$unknownRoute->getStatusCode(), $unknownMethod->getStatusCode()]);
        self::assertCount(2, $this->logMessages);
        self::assertSame([], $this->delegatedUrls);
    }

    public function testAnswers404ForIdentifiersOutsideTheDemoCast(): void
    {
        $character = $this->demoGet('/characters/' . self::OUTSIDE_CHARACTER_ID . '/wallet/');
        $corporation = $this->demoGet('/corporations/' . self::OUTSIDE_CORPORATION_ID . '/structures/');

        self::assertSame([404, 404], [$character->getStatusCode(), $corporation->getStatusCode()]);
        self::assertSame([], $this->delegatedUrls);
    }

    public function testTheFirstSkillOfTheQueueFinishesAfterTheClockInIso8601(): void
    {
        $response = $this->demoGet('/characters/' . self::MAIN_CHARACTER_ID . '/skillqueue/');

        self::assertSame(200, $response->getStatusCode());
        $queue = $response->toArray();
        self::assertGreaterThanOrEqual(2, count($queue));
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $queue[0]['finish_date']);
        self::assertGreaterThan(new \DateTimeImmutable(self::NOW), new \DateTimeImmutable($queue[0]['finish_date']));
    }

    public function testTheMainCharacterContractsHoldACourierAndAFinishedSaleDatedAtTheRequest(): void
    {
        $response = $this->demoGet('/characters/' . self::MAIN_CHARACTER_ID . '/contracts/?page=1');

        self::assertSame(200, $response->getStatusCode());
        $contracts = $response->toArray();
        $couriers = array_values(array_filter($contracts, static fn (array $contract): bool => $contract['type'] === 'courier'));
        self::assertCount(1, $couriers);
        self::assertSame('in_progress', $couriers[0]['status']);
        self::assertSame(self::NOW, $couriers[0]['date_issued']);
        $sale = $this->finishedSale($contracts);
        self::assertSame(self::MAIN_CHARACTER_ID, $sale['issuer_id']);
        self::assertSame(self::NOW, $sale['date_completed']);
    }

    public function testTheFinishedSaleItemsHoldOneDemoProjectProductAndAreHiddenFromAnotherCharacter(): void
    {
        $contracts = $this->demoGet('/characters/' . self::MAIN_CHARACTER_ID . '/contracts/');
        self::assertSame(200, $contracts->getStatusCode());
        $contractId = $this->finishedSale($contracts->toArray())['contract_id'];

        $items = $this->demoGet('/characters/' . self::MAIN_CHARACTER_ID . '/contracts/' . $contractId . '/items/');
        $foreignItems = $this->demoGet('/characters/' . self::SECOND_CHARACTER_ID . '/contracts/' . $contractId . '/items/');

        self::assertSame(200, $items->getStatusCode());
        $typeIds = array_values(array_unique(array_column($items->toArray(), 'type_id')));
        self::assertCount(1, $typeIds);
        self::assertContains($typeIds[0], [DemoIndustry::T2_PRODUCT_TYPE_ID, DemoIndustry::COMPLETED_PRODUCT_TYPE_ID, DemoIndustry::GROUP_PRODUCT_TYPE_ID]);
        self::assertSame(404, $foreignItems->getStatusCode());
        self::assertSame([], $this->delegatedUrls);
    }

    public function testTheCorporationStructuresIncludeTheAssemblyStructureWithFuelLeft(): void
    {
        $response = $this->demoGet('/corporations/' . DemoCast::CORPORATION_ID . '/structures/');

        self::assertSame(200, $response->getStatusCode());
        $structures = $response->toArray();
        $structureIds = array_column($structures, 'structure_id');
        sort($structureIds);
        self::assertSame([DemoCast::FIRST_STRUCTURE_ID, DemoCast::FIRST_STRUCTURE_ID + 1, DemoCast::ASSEMBLY_STRUCTURE_ID], $structureIds);
        foreach ($structures as $structure) {
            self::assertGreaterThan(new \DateTimeImmutable(self::NOW), new \DateTimeImmutable($structure['fuel_expires']));
        }
    }

    public function testAnEsiClientReadsTheDemoWalletInAScalarBatch(): void
    {
        $token = (new EveToken())
            ->setAccessToken(DemoAccounts::PLACEHOLDER_TOKEN)
            ->setAccessTokenExpiresAt(new \DateTimeImmutable('+10 years'))
            ->setCharacter((new Character())->setEveCharacterId(self::MAIN_CHARACTER_ID)->setName('Aelys Vantar'));
        $tokenManager = $this->createStub(TokenManager::class);
        $tokenManager->method('getValidAccessToken')->willReturn(DemoAccounts::PLACEHOLDER_TOKEN);
        $esiClient = new EsiClient($this->fakeEsi(), new ArrayAdapter(), $tokenManager, self::BASE_URL, new NullLogger());

        $balances = $esiClient->getScalarBatch([
            self::MAIN_CHARACTER_ID => new EsiBatchRequest('/characters/' . self::MAIN_CHARACTER_ID . '/wallet/', $token),
        ]);

        self::assertNotNull($balances[self::MAIN_CHARACTER_ID]);
        self::assertSame($this->fixture('wallet')[(string) self::MAIN_CHARACTER_ID], $balances[self::MAIN_CHARACTER_ID]);
        self::assertSame([], $this->delegatedUrls);
    }

    /**
     * @param array<mixed> $contracts
     * @return array<string, mixed>
     */
    private function finishedSale(array $contracts): array
    {
        $sales = array_values(array_filter(
            $contracts,
            static fn (array $contract): bool => $contract['type'] === 'item_exchange' && $contract['status'] === 'finished',
        ));
        self::assertCount(1, $sales);

        return $sales[0];
    }

    public function testAnswersRolesLocationOnlineAndDivisionsOfTheDemoCast(): void
    {
        $owner = array_key_first(DemoCast::OWNER_CHARACTERS);

        self::assertSame(['roles' => ['Director']], $this->demoGet("/characters/{$owner}/roles/")->toArray());
        self::assertSame(DemoCast::SOLAR_SYSTEM_ID, $this->demoGet("/characters/{$owner}/location/")->toArray()['solar_system_id']);
        $online = $this->demoGet("/characters/{$owner}/online/")->toArray();
        self::assertTrue($online['online']);
        self::assertSame((new \DateTimeImmutable(self::NOW))->modify('-2 hours')->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'), $online['last_login']);
        self::assertSame(
            [1, 2, 3],
            array_column($this->demoGet('/corporations/' . DemoCast::CORPORATION_ID . '/divisions/')->toArray()['hangar'], 'division'),
        );
    }

    /**
     * @return array<mixed>
     */
    private function fixture(string $name): array
    {
        $path = dirname(__DIR__, 5) . '/src/Service/Demo/FakeEsi/fixtures/' . $name . '.json';
        self::assertFileExists($path);

        return json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    }

    private function fakeEsi(bool $enabled = true): FakeEsiHttpClient
    {
        $realClient = new MockHttpClient(function (string $method, string $url): MockResponse {
            $this->delegatedUrls[] = $url;

            return new MockResponse('{"delegated":true}', ['http_code' => self::DELEGATED_STATUS]);
        });
        $logger = new class (function (string $message): void { $this->logMessages[] = $message; }) extends AbstractLogger {
            public function __construct(private readonly \Closure $record)
            {
            }

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                ($this->record)((string) $message);
            }
        };

        return new FakeEsiHttpClient($realClient, new MockClock(self::NOW), $logger, $enabled);
    }

    private function demoGet(string $path): ResponseInterface
    {
        return $this->get($this->fakeEsi(), $path, DemoAccounts::PLACEHOLDER_TOKEN);
    }

    private function get(FakeEsiHttpClient $client, string $path, ?string $accessToken): ResponseInterface
    {
        return $client->request('GET', self::BASE_URL . $path, $this->options($accessToken));
    }

    /**
     * @return array<string, mixed>
     */
    private function options(?string $accessToken): array
    {
        $headers = ['Accept' => 'application/json'];
        if ($accessToken !== null) {
            $headers['Authorization'] = 'Bearer ' . $accessToken;
        }

        return ['headers' => $headers, 'timeout' => 10];
    }
}
