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
use App\Repository\UserPveSettingsRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\ESI\EsiClient;
use App\Service\ESI\TokenManager;
use App\State\Processor\Pve\ScanLootContractsProcessor;
use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

#[CoversClass(ScanLootContractsProcessor::class)]
#[AllowMockObjectsWithoutExpectations]
#[Group('issue-1959')]
class ScanLootContractsProcessorReadFailuresTest extends TestCase
{
    private const EVE_CHARACTER_ID = 12345;
    private const UNREADABLE_CONTRACT_ID = 600101;
    private const READABLE_CONTRACT_ID = 600102;
    private const THIRD_CONTRACT_ID = 600103;
    private const HTTP_SERVICE_UNAVAILABLE = 503;
    private const HTTP_RATE_LIMITED = 429;

    /** @var list<string> */
    private array $requestedEndpoints = [];

    public function testContractWhoseItemsCannotBeReadIsReportedAndTheOtherContractIsStillDetected(): void
    {
        $processor = $this->createProcessor(
            [$this->finishedLootContract(self::UNREADABLE_CONTRACT_ID), $this->finishedLootContract(self::READABLE_CONTRACT_ID)],
            [self::UNREADABLE_CONTRACT_ID => new EsiApiException('unavailable', self::HTTP_SERVICE_UNAVAILABLE)],
        );

        $result = $processor->process(null, new Post());

        $this->assertCount(1, $result->detectedContracts);
        $this->assertSame(self::READABLE_CONTRACT_ID, $result->detectedContracts[0]->contractId);
        $this->assertCount(1, $result->readFailures);
        $this->assertSame(self::UNREADABLE_CONTRACT_ID, $result->readFailures[0]->contractId);
        $this->assertSame('TestChar', $result->readFailures[0]->characterName);
        $this->assertSame('esi_error', $result->readFailures[0]->reason);
        $this->assertSame(self::HTTP_SERVICE_UNAVAILABLE, $result->readFailures[0]->httpStatus);
        $this->assertFalse($result->rateLimited);
    }

    public function testCharacterWhoseContractListCannotBeReadIsReportedWithoutContractId(): void
    {
        $processor = $this->createProcessor([], [], new EsiApiException('unavailable', self::HTTP_SERVICE_UNAVAILABLE));

        $result = $processor->process(null, new Post());

        $this->assertSame([], $result->detectedContracts);
        $this->assertCount(1, $result->readFailures);
        $this->assertNull($result->readFailures[0]->contractId);
        $this->assertSame('TestChar', $result->readFailures[0]->characterName);
    }

    public function testRateLimitStopsTheScanAndSaysSo(): void
    {
        $processor = $this->createProcessor(
            [$this->finishedLootContract(self::UNREADABLE_CONTRACT_ID), $this->finishedLootContract(self::READABLE_CONTRACT_ID), $this->finishedLootContract(self::THIRD_CONTRACT_ID)],
            [self::UNREADABLE_CONTRACT_ID => new EsiApiException('rate limited', self::HTTP_RATE_LIMITED)],
        );

        $result = $processor->process(null, new Post());

        $this->assertTrue($result->rateLimited);
        $this->assertSame([], $result->detectedContracts);
        $this->assertCount(1, $result->readFailures);
        $this->assertSame(self::HTTP_RATE_LIMITED, $result->readFailures[0]->httpStatus);
        $this->assertSame([], $this->requestsForContractItems(self::READABLE_CONTRACT_ID));
        $this->assertSame([], $this->requestsForContractItems(self::THIRD_CONTRACT_ID));
    }

    public function testScanWithoutFailureReportsNothing(): void
    {
        $processor = $this->createProcessor([$this->finishedLootContract(self::READABLE_CONTRACT_ID)], []);

        $result = $processor->process(null, new Post());

        $this->assertCount(1, $result->detectedContracts);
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
    private function createProcessor(array $contracts, array $itemFailuresByContractId, ?\Throwable $contractListFailure = null): ScanLootContractsProcessor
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
            function (string $endpoint) use ($itemFailuresByContractId): array {
                $this->requestedEndpoints[] = $endpoint;
                foreach ($itemFailuresByContractId as $contractId => $failure) {
                    if (str_contains($endpoint, "/contracts/{$contractId}/items/")) {
                        throw $failure;
                    }
                }

                return [['type_id' => UserPveSettings::PVE_LOOT_TYPE_IDS[0], 'quantity' => 4, 'is_included' => true]];
            }
        );

        $incomeRepository = $this->createStub(PveIncomeRepository::class);
        $incomeRepository->method('getImportedContractIds')->willReturn([]);
        $settingsRepository = $this->createStub(UserPveSettingsRepository::class);
        $settingsRepository->method('findByUser')->willReturn(null);

        $requestStack = new RequestStack();
        $requestStack->push(new Request());

        return new ScanLootContractsProcessor(
            new AuthenticatedUser($security),
            $esiClient,
            $this->createStub(TokenManager::class),
            $incomeRepository,
            $settingsRepository,
            $this->createStub(InvTypeRepository::class),
            $requestStack,
        );
    }

    private function createUserWithCharacter(): User
    {
        $character = $this->createStub(Character::class);
        $character->method('getEveCharacterId')->willReturn(self::EVE_CHARACTER_ID);
        $character->method('getEveToken')->willReturn($this->createStub(EveToken::class));
        $character->method('getName')->willReturn('TestChar');

        $user = $this->createStub(User::class);
        $user->method('getCharacters')->willReturn(new ArrayCollection([$character]));

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function finishedLootContract(int $contractId): array
    {
        return [
            'contract_id' => $contractId,
            'type' => 'item_exchange',
            'status' => 'finished',
            'issuer_id' => self::EVE_CHARACTER_ID,
            'price' => 0.0,
            'date_issued' => (new \DateTimeImmutable('-3 days'))->format('c'),
            'date_completed' => (new \DateTimeImmutable('-2 days'))->format('c'),
        ];
    }
}
