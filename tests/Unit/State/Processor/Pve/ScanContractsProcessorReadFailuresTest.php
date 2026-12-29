<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Processor\Pve;

use ApiPlatform\Metadata\Post;
use App\Entity\Character;
use App\Entity\EveToken;
use App\Entity\User;
use App\Entity\UserPveSettings;
use App\Exception\EsiApiException;
use App\Repository\PveExpenseRepository;
use App\Repository\Sde\InvTypeRepository;
use App\Repository\UserLedgerSettingsRepository;
use App\Repository\UserPveSettingsRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\ESI\EsiClient;
use App\Service\ESI\TokenManager;
use App\State\Processor\Pve\ScanContractsProcessor;
use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

#[CoversClass(ScanContractsProcessor::class)]
#[AllowMockObjectsWithoutExpectations]
#[Group('issue-1959')]
class ScanContractsProcessorReadFailuresTest extends TestCase
{
    private const EVE_CHARACTER_ID = 2113000001;
    private const AMMO_TYPE_ID = 2629;
    private const UNREADABLE_CONTRACT_ID = 710101;
    private const READABLE_CONTRACT_ID = 710102;
    private const THIRD_CONTRACT_ID = 710103;
    private const HTTP_SERVICE_UNAVAILABLE = 503;
    private const HTTP_RATE_LIMITED = 429;
    private const HTTP_ERROR_LIMITED = 420;

    /** @var list<string> */
    private array $requestedEndpoints = [];

    public function testContractWhoseItemsCannotBeReadIsReportedAndTheOtherContractIsStillDetected(): void
    {
        $processor = $this->createProcessor(
            [$this->finishedContract(self::UNREADABLE_CONTRACT_ID), $this->finishedContract(self::READABLE_CONTRACT_ID)],
            [self::UNREADABLE_CONTRACT_ID => new EsiApiException('unavailable', self::HTTP_SERVICE_UNAVAILABLE)],
        );

        $result = $processor->process(null, new Post());

        $this->assertCount(1, $result->detectedExpenses);
        $this->assertSame(self::READABLE_CONTRACT_ID, $result->detectedExpenses[0]->contractId);
        $this->assertCount(1, $result->readFailures);
        $this->assertSame(self::UNREADABLE_CONTRACT_ID, $result->readFailures[0]->contractId);
        $this->assertSame('Ammo Buyer', $result->readFailures[0]->characterName);
        $this->assertSame('esi_error', $result->readFailures[0]->reason);
        $this->assertSame(self::HTTP_SERVICE_UNAVAILABLE, $result->readFailures[0]->httpStatus);
        $this->assertFalse($result->rateLimited);
    }

    public function testCharacterWhoseContractListCannotBeReadIsReportedWithoutContractId(): void
    {
        $processor = $this->createProcessor([], [], new EsiApiException('unavailable', self::HTTP_SERVICE_UNAVAILABLE));

        $result = $processor->process(null, new Post());

        $this->assertSame([], $result->detectedExpenses);
        $this->assertNotEmpty($result->readFailures);
        $this->assertNull($result->readFailures[0]->contractId);
        $this->assertSame('Ammo Buyer', $result->readFailures[0]->characterName);
        $this->assertSame(self::HTTP_SERVICE_UNAVAILABLE, $result->readFailures[0]->httpStatus);
    }

    public function testNetworkFailureIsReportedWithoutHttpStatus(): void
    {
        $processor = $this->createProcessor(
            [$this->finishedContract(self::UNREADABLE_CONTRACT_ID)],
            [self::UNREADABLE_CONTRACT_ID => new EsiApiException('Network error', 0)],
        );

        $result = $processor->process(null, new Post());

        $this->assertSame('esi_error', $result->readFailures[0]->reason);
        $this->assertNull($result->readFailures[0]->httpStatus);
    }

    public function testRateLimitStopsTheScanAndSaysSo(): void
    {
        $processor = $this->createProcessor(
            [$this->finishedContract(self::UNREADABLE_CONTRACT_ID), $this->finishedContract(self::READABLE_CONTRACT_ID), $this->finishedContract(self::THIRD_CONTRACT_ID)],
            [self::UNREADABLE_CONTRACT_ID => new EsiApiException('rate limited', self::HTTP_RATE_LIMITED)],
        );

        $result = $processor->process(null, new Post());

        $this->assertTrue($result->rateLimited);
        $this->assertSame([], $result->detectedExpenses);
        $this->assertCount(1, $result->readFailures);
        $this->assertSame(self::HTTP_RATE_LIMITED, $result->readFailures[0]->httpStatus);
        $this->assertSame([], $this->requestedContractItems(self::READABLE_CONTRACT_ID));
        $this->assertSame([], $this->requestedContractItems(self::THIRD_CONTRACT_ID));
        $this->assertNotContains('/characters/' . self::EVE_CHARACTER_ID . '/wallet/transactions/', $this->requestedEndpoints);
    }

    public function testErrorLimitOnTheWalletReadStopsTheScanAndSaysSo(): void
    {
        $processor = $this->createProcessor([], [], null, new EsiApiException('error limited', self::HTTP_ERROR_LIMITED));

        $result = $processor->process(null, new Post());

        $this->assertTrue($result->rateLimited);
        $this->assertCount(1, $result->readFailures);
        $this->assertNull($result->readFailures[0]->contractId);
    }

    public function testScanWithoutFailureReportsNothing(): void
    {
        $processor = $this->createProcessor([$this->finishedContract(self::READABLE_CONTRACT_ID)], []);

        $result = $processor->process(null, new Post());

        $this->assertCount(1, $result->detectedExpenses);
        $this->assertSame([], $result->readFailures);
        $this->assertFalse($result->rateLimited);
    }

    /**
     * @return list<string>
     */
    private function requestedContractItems(int $contractId): array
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
    private function createProcessor(array $contracts, array $itemFailuresByContractId, ?\Throwable $contractListFailure = null, ?\Throwable $walletFailure = null): ScanContractsProcessor
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($this->createUserWithCharacter());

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

                return [['type_id' => self::AMMO_TYPE_ID, 'quantity' => 4, 'is_included' => true]];
            }
        );

        $settings = new UserPveSettings();
        $settings->setAmmoTypeIds([self::AMMO_TYPE_ID]);
        $settingsRepository = $this->createStub(UserPveSettingsRepository::class);
        $settingsRepository->method('getOrCreate')->willReturn($settings);

        $expenseRepository = $this->createStub(PveExpenseRepository::class);
        $expenseRepository->method('getImportedContractIds')->willReturn([]);
        $expenseRepository->method('getImportedTransactionIds')->willReturn([]);

        $requestStack = new RequestStack();
        $requestStack->push(new Request());

        return new ScanContractsProcessor(
            new AuthenticatedUser($security),
            $esiClient,
            $this->createStub(TokenManager::class),
            $expenseRepository,
            $settingsRepository,
            $this->createStub(InvTypeRepository::class),
            $requestStack,
            $this->createStub(UserLedgerSettingsRepository::class),
        );
    }

    private function createUserWithCharacter(): User
    {
        $character = $this->createStub(Character::class);
        $character->method('getEveCharacterId')->willReturn(self::EVE_CHARACTER_ID);
        $character->method('getEveToken')->willReturn($this->createStub(EveToken::class));
        $character->method('getName')->willReturn('Ammo Buyer');

        $user = $this->createStub(User::class);
        $user->method('getCharacters')->willReturn(new ArrayCollection([$character]));

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function finishedContract(int $contractId): array
    {
        $completedAt = new \DateTimeImmutable('-3 days');

        return [
            'contract_id' => $contractId,
            'type' => 'item_exchange',
            'status' => 'finished',
            'acceptor_id' => self::EVE_CHARACTER_ID,
            'issuer_id' => 2113000999,
            'price' => 1840000.0,
            'date_issued' => $completedAt->modify('-1 day')->format('c'),
            'date_completed' => $completedAt->format('c'),
        ];
    }
}
