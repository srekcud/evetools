<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Processor\Pve;

use ApiPlatform\Metadata\Post;
use App\Entity\Character;
use App\Entity\EveToken;
use App\Entity\User;
use App\Entity\UserPveSettings;
use App\Exception\EsiApiException;
use App\Repository\PveIncomeRepository;
use App\Repository\Sde\InvTypeRepository;
use App\Repository\UserLedgerSettingsRepository;
use App\Repository\UserPveSettingsRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\ESI\EsiClient;
use App\Service\ESI\TokenManager;
use App\Service\Pve\CorpProjectContributionAccounting;
use App\Service\Pve\CorpProjectContributionReader;
use App\State\Processor\Pve\ScanLootSalesProcessor;
use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

#[CoversClass(ScanLootSalesProcessor::class)]
#[AllowMockObjectsWithoutExpectations]
#[Group('issue-1959')]
class ScanLootSalesProcessorReadFailuresTest extends TestCase
{
    private const EVE_CHARACTER_ID = 2114000001;
    private const NPC_CORPORATION_ID = 1000125;
    private const ROGUE_DRONE_INFESTATION_DATA = 60459;
    private const UNREADABLE_CONTRACT_ID = 720101;
    private const READABLE_CONTRACT_ID = 720102;
    private const THIRD_CONTRACT_ID = 720103;
    private const HTTP_SERVICE_UNAVAILABLE = 503;
    private const HTTP_RATE_LIMITED = 429;
    private const HTTP_ERROR_LIMITED = 420;

    /** @var list<string> */
    private array $requestedEndpoints = [];

    public function testWalletTransactionsThatCannotBeReadAreReportedAndContractsAreStillScanned(): void
    {
        $processor = $this->createProcessor(
            [$this->finishedContractIssued(self::READABLE_CONTRACT_ID)],
            [],
            new EsiApiException('unavailable', self::HTTP_SERVICE_UNAVAILABLE),
        );

        $result = $processor->process(null, new Post());

        $this->assertCount(1, $result->detectedSales);
        $this->assertSame(self::READABLE_CONTRACT_ID, $result->detectedSales[0]->contractId);
        $this->assertCount(1, $result->readFailures);
        $this->assertNull($result->readFailures[0]->contractId);
        $this->assertSame('Loot Seller', $result->readFailures[0]->characterName);
        $this->assertSame('esi_error', $result->readFailures[0]->reason);
        $this->assertSame(self::HTTP_SERVICE_UNAVAILABLE, $result->readFailures[0]->httpStatus);
        $this->assertFalse($result->rateLimited);
    }

    public function testContractWhoseItemsCannotBeReadIsReportedAndTheOtherContractIsStillDetected(): void
    {
        $processor = $this->createProcessor(
            [$this->finishedContractIssued(self::UNREADABLE_CONTRACT_ID), $this->finishedContractIssued(self::READABLE_CONTRACT_ID)],
            [self::UNREADABLE_CONTRACT_ID => new EsiApiException('unavailable', self::HTTP_SERVICE_UNAVAILABLE)],
        );

        $result = $processor->process(null, new Post());

        $this->assertCount(1, $result->detectedSales);
        $this->assertSame(self::READABLE_CONTRACT_ID, $result->detectedSales[0]->contractId);
        $this->assertCount(1, $result->readFailures);
        $this->assertSame(self::UNREADABLE_CONTRACT_ID, $result->readFailures[0]->contractId);
        $this->assertSame(self::HTTP_SERVICE_UNAVAILABLE, $result->readFailures[0]->httpStatus);
    }

    public function testContractListThatCannotBeReadIsReportedWithoutContractId(): void
    {
        $processor = $this->createProcessor([], [], null, new EsiApiException('unavailable', self::HTTP_SERVICE_UNAVAILABLE));

        $result = $processor->process(null, new Post());

        $this->assertCount(1, $result->readFailures);
        $this->assertNull($result->readFailures[0]->contractId);
        $this->assertSame('Loot Seller', $result->readFailures[0]->characterName);
    }

    public function testErrorLimitOnTheWalletReadStopsTheScanBeforeTheContracts(): void
    {
        $processor = $this->createProcessor(
            [$this->finishedContractIssued(self::READABLE_CONTRACT_ID)],
            [],
            new EsiApiException('error limited', self::HTTP_ERROR_LIMITED),
        );

        $result = $processor->process(null, new Post());

        $this->assertTrue($result->rateLimited);
        $this->assertSame([], $result->detectedSales);
        $this->assertCount(1, $result->readFailures);
        $this->assertSame(self::HTTP_ERROR_LIMITED, $result->readFailures[0]->httpStatus);
        $this->assertNotContains('/characters/' . self::EVE_CHARACTER_ID . '/contracts/', $this->requestedEndpoints);
    }

    public function testRateLimitOnContractItemsStopsTheScanAndSaysSo(): void
    {
        $processor = $this->createProcessor(
            [$this->finishedContractIssued(self::UNREADABLE_CONTRACT_ID), $this->finishedContractIssued(self::READABLE_CONTRACT_ID), $this->finishedContractIssued(self::THIRD_CONTRACT_ID)],
            [self::UNREADABLE_CONTRACT_ID => new EsiApiException('rate limited', self::HTTP_RATE_LIMITED)],
        );

        $result = $processor->process(null, new Post());

        $this->assertTrue($result->rateLimited);
        $this->assertSame([], $result->detectedSales);
        $this->assertCount(1, $result->readFailures);
        $this->assertSame([], $this->requestsForContractItems(self::READABLE_CONTRACT_ID));
        $this->assertSame([], $this->requestsForContractItems(self::THIRD_CONTRACT_ID));
    }

    public function testScanWithoutFailureReportsNothing(): void
    {
        $processor = $this->createProcessor([$this->finishedContractIssued(self::READABLE_CONTRACT_ID)], []);

        $result = $processor->process(null, new Post());

        $this->assertCount(1, $result->detectedSales);
        $this->assertSame([], $result->readFailures);
        $this->assertFalse($result->rateLimited);
    }

    /**
     * @return list<string>
     */
    private function requestsForContractItems(int $contractId): array
    {
        return array_values(array_filter(
            $this->requestedEndpoints,
            static fn (string $endpoint): bool => str_contains($endpoint, "/contracts/{$contractId}/items/"),
        ));
    }

    /**
     * @param list<array<string, mixed>> $contracts
     * @param array<int, \Throwable> $itemFailuresByContractId
     */
    private function createProcessor(array $contracts, array $itemFailuresByContractId, ?\Throwable $walletFailure = null, ?\Throwable $contractListFailure = null): ScanLootSalesProcessor
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($this->createUserWithNpcCorporationCharacter());

        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('getPaginated')->willReturnCallback(
            function (string $endpoint) use ($contracts, $contractListFailure): array {
                $this->requestedEndpoints[] = $endpoint;
                if ($contractListFailure !== null) {
                    throw $contractListFailure;
                }

                return $contracts;
            }
        );
        $esiClient->method('get')->willReturnCallback(
            function (string $endpoint) use ($itemFailuresByContractId, $walletFailure): array {
                $this->requestedEndpoints[] = $endpoint;
                if (str_ends_with($endpoint, '/wallet/transactions/')) {
                    if ($walletFailure !== null) {
                        throw $walletFailure;
                    }

                    return [];
                }
                foreach ($itemFailuresByContractId as $contractId => $failure) {
                    if (str_contains($endpoint, "/contracts/{$contractId}/items/")) {
                        throw $failure;
                    }
                }

                return [['type_id' => self::ROGUE_DRONE_INFESTATION_DATA, 'quantity' => 3, 'is_included' => true]];
            }
        );

        $settings = new UserPveSettings();
        $settings->setLootTypeIds([self::ROGUE_DRONE_INFESTATION_DATA]);
        $settingsRepository = $this->createStub(UserPveSettingsRepository::class);
        $settingsRepository->method('getOrCreate')->willReturn($settings);

        $incomeRepository = $this->createStub(PveIncomeRepository::class);
        $incomeRepository->method('getImportedTransactionIds')->willReturn([]);
        $incomeRepository->method('findCorpProjectImports')->willReturn([]);

        $requestStack = new RequestStack();
        $requestStack->push(new Request());

        $tokenManager = $this->createStub(TokenManager::class);

        return new ScanLootSalesProcessor(
            authenticatedUser: new AuthenticatedUser($security),
            esiClient: $esiClient,
            tokenManager: $tokenManager,
            incomeRepository: $incomeRepository,
            settingsRepository: $settingsRepository,
            invTypeRepository: $this->createStub(InvTypeRepository::class),
            requestStack: $requestStack,
            logger: new NullLogger(),
            corpProjectContributionReader: new CorpProjectContributionReader(
                esiClient: $esiClient,
                tokenManager: $tokenManager,
                cache: new ArrayAdapter(),
                logger: new NullLogger(),
                contributionAccounting: new CorpProjectContributionAccounting(
                    incomeRepository: $incomeRepository,
                    settingsRepository: $settingsRepository,
                ),
            ),
            ledgerSettingsRepository: $this->createStub(UserLedgerSettingsRepository::class),
        );
    }

    private function createUserWithNpcCorporationCharacter(): User
    {
        $character = $this->createStub(Character::class);
        $character->method('getEveCharacterId')->willReturn(self::EVE_CHARACTER_ID);
        $character->method('getCorporationId')->willReturn(self::NPC_CORPORATION_ID);
        $character->method('getEveToken')->willReturn($this->createStub(EveToken::class));
        $character->method('getName')->willReturn('Loot Seller');
        $character->method('isAuthValid')->willReturn(true);

        $user = $this->createStub(User::class);
        $user->method('getCharacters')->willReturn(new ArrayCollection([$character]));

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function finishedContractIssued(int $contractId): array
    {
        $completedAt = new \DateTimeImmutable('-2 days');

        return [
            'contract_id' => $contractId,
            'type' => 'item_exchange',
            'status' => 'finished',
            'issuer_id' => self::EVE_CHARACTER_ID,
            'acceptor_id' => 2114000999,
            'price' => 52000000.0,
            'date_issued' => $completedAt->modify('-1 day')->format('c'),
            'date_completed' => $completedAt->format('c'),
        ];
    }
}
