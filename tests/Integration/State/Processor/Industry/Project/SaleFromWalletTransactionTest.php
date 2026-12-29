<?php

declare(strict_types=1);

namespace App\Tests\Integration\State\Processor\Industry\Project;

use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Post;
use App\ApiResource\Industry\Project\ProjectSaleResource;
use App\ApiResource\Industry\Project\ProjectSaleSuggestionListResource;
use App\ApiResource\Industry\Project\ProjectSaleSuggestionResource;
use App\ApiResource\Input\Industry\Project\RecordSaleFromWalletTransactionInput;
use App\ApiResource\Input\Industry\Project\RecordSalesFromWalletTransactionsInput;
use App\Entity\CachedWalletTransaction;
use App\Entity\Character;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectProduct;
use App\Entity\IndustryProjectParticipant;
use App\Entity\IndustryProjectSale;
use App\Entity\ProjectLifecycle;
use App\Entity\ProjectSaleSettings;
use App\Entity\User;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Enum\ProjectStatus;
use App\Repository\CachedWalletTransactionRepository;
use App\Repository\CharacterWalletReadingRepository;
use App\Repository\IndustryProjectRepository;
use App\Repository\IndustryProjectSaleRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\ProjectDistributionService;
use App\Service\Mercure\MercurePublisherService;
use App\Service\Sync\WalletReadingStateReader;
use App\State\Processor\Industry\Project\DeleteSaleProcessor;
use App\State\Processor\Industry\Project\RecordSaleFromWalletTransactionProcessor;
use App\State\Processor\Industry\Project\RecordSalesFromWalletTransactionsProcessor;
use App\Service\Industry\Project\ProjectAccessChecker;
use App\State\Provider\Industry\Project\ProjectSaleItemProvider;
use App\State\Provider\Industry\Project\ProjectSaleSuggestionProvider;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

#[Group('issue-241')]
final class SaleFromWalletTransactionTest extends IntegrationTestCase
{
    private const int SABRE_TYPE_ID = 22456;
    private const float AMOUNT_TOLERANCE = 0.01;

    private string $ownerId;
    private string $projectId;
    private string $manualSaleVId;
    private string $t1Id;
    private string $t7Id;

    protected function setUp(): void
    {
        parent::setUp();

        $owner = $this->createUser();
        $oMain = $this->createCharacter($owner, 'O-Main')->setEveCharacterId(2120000001);
        $oAlt = $this->createCharacter($owner, 'O-Alt')->setEveCharacterId(2120000002);
        $owner->setMainCharacter($oMain);
        $project = (new IndustryProject())
            ->setOwner($owner)
            ->setName('Sabre')
            ->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Selling))
            ->changeSaleSettings(ProjectSaleSettings::unset()->withFees(3.0, 4.0));
        (new \ReflectionProperty(IndustryProject::class, 'createdAt'))->setValue($project, new \DateTimeImmutable('2026-10-20T10:00:00+00:00'));
        $this->em->persist($project);
        $project->addMember((new IndustryProjectParticipant())->setUser($owner)->setRole(ParticipantRole::Owner)->setStatus(ParticipantStatus::Accepted));
        $project->addItem((new IndustryProjectProduct())->setTypeId(self::SABRE_TYPE_ID)->setTypeName('Sabre')->setMeLevel(10)->setRuns(1));
        $manualSaleV = (new IndustryProjectSale())
            ->setTypeId(0)
            ->setTypeName('Sabre')
            ->setQuantity(3)
            ->setUnitPrice(61_250_000.0)
            ->recalculateTotalPrice()
            ->setSoldAt(new \DateTimeImmutable('2026-10-24T22:00:00+00:00'))
            ->setRecordedBy($owner);
        $project->addSale($manualSaleV);
        $t1 = $this->transaction(6_100_000_001, $oMain, 3, 61_250_000.0, '2026-10-24T21:05:00+00:00');
        $t7 = $this->transaction(6_100_000_007, $oAlt, 12, 60_000_000.0, '2026-10-26T11:45:00+00:00');
        $this->em->flush();

        $this->ownerId = (string) $owner->getId();
        $this->projectId = (string) $project->getId();
        $this->manualSaleVId = (string) $manualSaleV->getId();
        $this->t1Id = (string) $t1->getId();
        $this->t7Id = (string) $t7->getId();
        $this->em->clear();
    }

    public function testL1SaleRecordedFromT1IsStoredLinkedToItAndSoldByTheMain(): void
    {
        $saleId = $this->recordSaleFrom($this->t1Id)->id;

        $sale = $this->em->find(IndustryProjectSale::class, $saleId);
        \assert($sale instanceof IndustryProjectSale);
        self::assertSame(
            [self::SABRE_TYPE_ID, 3, 183_750_000.0, '2026-10-24T21:05:00+00:00', 'O-Main', null, $this->t1Id],
            [
                $sale->getTypeId(),
                $sale->getQuantity(),
                $sale->getTotalPrice(),
                $sale->getSoldAt()->format(\DateTimeInterface::ATOM),
                $sale->getSeller()?->getName(),
                $sale->getVenue(),
                (string) $sale->getWalletTransaction()?->getId(),
            ],
        );
    }

    public function testL1T1IsNoLongerOfferedWhileT7StillIs(): void
    {
        $this->recordSaleFrom($this->t1Id);

        self::assertSame([$this->t7Id], array_keys($this->suggestedDuplicatesByTransaction()));
    }

    public function testL2SecondRecordingOfT1IsAConflictAndTheProjectKeepsTwoSales(): void
    {
        $this->recordSaleFrom($this->t1Id);

        $status = null;
        try {
            $this->recordSaleFrom($this->t1Id);
        } catch (HttpExceptionInterface $conflict) {
            $status = $conflict->getStatusCode();
        }

        self::assertSame([409, 2], [$status, $this->salesCount()]);
    }

    public function testUniqueIndexRefusesASecondSaleLinkedToTheSameTransaction(): void
    {
        $project = $this->em->find(IndustryProject::class, $this->projectId);
        $t1 = $this->em->find(CachedWalletTransaction::class, $this->t1Id);
        \assert($project instanceof IndustryProject && $t1 instanceof CachedWalletTransaction);
        $project->addSale($this->saleLinkedTo($t1, $project->getOwner()));
        $project->addSale($this->saleLinkedTo($t1, $project->getOwner()));

        $this->expectException(UniqueConstraintViolationException::class);

        $this->em->flush();
    }

    public function testD1DeletingTheSaleOfT1OffersT1AgainWithTheManualSaleVAsPossibleDuplicate(): void
    {
        $saleId = $this->recordSaleFrom($this->t1Id)->id;

        $this->deleteSale($saleId);

        self::assertSame(
            [$this->t7Id => [], $this->t1Id => [$this->manualSaleVId]],
            $this->suggestedDuplicatesByTransaction(),
        );
    }

    public function testRevenueAfterL1CountsBothT1AndTheManualSaleV(): void
    {
        $this->recordSaleFrom($this->t1Id);

        self::assertEqualsWithDelta([367_500_000.0, 11_025_000.0, 14_700_000.0, 341_775_000.0], $this->revenueSummary(), self::AMOUNT_TOLERANCE);
    }

    public function testRevenueAfterL1AndTheDeletionOfTheManualSaleVCountsT1Only(): void
    {
        $this->recordSaleFrom($this->t1Id);

        $this->deleteSale($this->manualSaleVId);

        self::assertEqualsWithDelta([183_750_000.0, 5_512_500.0, 7_350_000.0, 170_887_500.0], $this->revenueSummary(), self::AMOUNT_TOLERANCE);
    }

    public function testRecordingT1AndT7TogetherStoresTwoLinkedSalesAndPublishesOneUpdate(): void
    {
        $updates = [];
        $hub = $this->createStub(HubInterface::class);
        $hub->method('publish')->willReturnCallback(static function (Update $update) use (&$updates): string {
            $updates[] = json_decode($update->getData(), true, flags: JSON_THROW_ON_ERROR);

            return 'published';
        });
        $mercure = new MercurePublisherService($hub, new NullLogger());
        $input = new RecordSalesFromWalletTransactionsInput();
        $input->setTransactions([['transactionId' => $this->t1Id], ['transactionId' => $this->t7Id, 'quantity' => 10]]);

        $processor = new RecordSalesFromWalletTransactionsProcessor(
            new AuthenticatedUser($this->ownerSecurity()),
            self::getContainer()->get(IndustryProjectRepository::class),
            new RecordSaleFromWalletTransactionProcessor(
                new AuthenticatedUser($this->ownerSecurity()),
                self::getContainer()->get(IndustryProjectRepository::class),
                self::getContainer()->get(ProjectAccessChecker::class),
                self::getContainer()->get(CachedWalletTransactionRepository::class),
                self::getContainer()->get(IndustryProjectSaleRepository::class),
                $this->em,
                $mercure),
            $mercure);
        $batch = $processor->process($input, new Post(), ['projectId' => $this->projectId]);
        $this->em->clear();

        self::assertSame(
            [2, [], 3, 1, ['sale_recorded', ['count' => 2, 'quantity' => 13, 'totalPrice' => 783_750_000.0]]],
            [count($batch->recorded), $batch->failures, $this->salesCount(), count($updates), [$updates[0]['action'], $updates[0]['data']]],
        );
    }

    private function recordSaleFrom(string $transactionId): ProjectSaleResource
    {
        $input = new RecordSaleFromWalletTransactionInput();
        $input->transactionId = $transactionId;

        $processor = new RecordSaleFromWalletTransactionProcessor(
            new AuthenticatedUser($this->ownerSecurity()),
            self::getContainer()->get(IndustryProjectRepository::class),
            self::getContainer()->get(ProjectAccessChecker::class),
            self::getContainer()->get(CachedWalletTransactionRepository::class),
            self::getContainer()->get(IndustryProjectSaleRepository::class),
            $this->em,
            $this->silentMercurePublisher());
        $sale = $processor->process($input, new Post(), ['projectId' => $this->projectId]);
        $this->em->clear();

        return $sale;
    }

    private function deleteSale(string $saleId): void
    {
        $operation = new Delete();
        $uriVariables = ['projectId' => $this->projectId, 'id' => $saleId];
        $itemProvider = new ProjectSaleItemProvider(
            new AuthenticatedUser($this->ownerSecurity()),
            self::getContainer()->get(IndustryProjectRepository::class),
            self::getContainer()->get(IndustryProjectSaleRepository::class),
            self::getContainer()->get(ProjectAccessChecker::class));
        $sale = $itemProvider->provide($operation, $uriVariables);

        $processor = new DeleteSaleProcessor(
            new AuthenticatedUser($this->ownerSecurity()),
            self::getContainer()->get(IndustryProjectRepository::class),
            self::getContainer()->get(IndustryProjectSaleRepository::class),
            self::getContainer()->get(ProjectAccessChecker::class),
            $this->em,
            $this->silentMercurePublisher());
        $processor->process($sale, $operation, $uriVariables, ['previous_data' => $sale]);
        $this->em->clear();
    }

    private function suggestedDuplicatesByTransaction(): array
    {
        $provider = new ProjectSaleSuggestionProvider(
            new AuthenticatedUser($this->ownerSecurity()),
            self::getContainer()->get(IndustryProjectRepository::class),
            self::getContainer()->get(ProjectAccessChecker::class),
            self::getContainer()->get(CachedWalletTransactionRepository::class),
            new WalletReadingStateReader(self::getContainer()->get(CharacterWalletReadingRepository::class)));

        $list = $provider->provide(new Get(), ['projectId' => $this->projectId]);
        self::assertInstanceOf(ProjectSaleSuggestionListResource::class, $list);

        $duplicatesByTransaction = [];
        foreach ($list->suggestions as $suggestion) {
            \assert($suggestion instanceof ProjectSaleSuggestionResource);
            $duplicatesByTransaction[$suggestion->transactionId] = $suggestion->possibleDuplicateSaleIds;
        }
        $this->em->clear();

        return $duplicatesByTransaction;
    }

    private function revenueSummary(): array
    {
        $project = $this->em->find(IndustryProject::class, $this->projectId);
        \assert($project instanceof IndustryProject);
        $distributionService = self::getContainer()->get(ProjectDistributionService::class);
        \assert($distributionService instanceof ProjectDistributionService);
        $distribution = $distributionService->calculateDistribution($project);

        return [$distribution->totalRevenue, $distribution->brokerFee, $distribution->salesTax, $distribution->netRevenue];
    }

    private function salesCount(): int
    {
        return $this->em->getRepository(IndustryProjectSale::class)->count(['project' => $this->projectId]);
    }

    private function ownerSecurity(): Security
    {
        $owner = $this->em->find(User::class, $this->ownerId);
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($owner);

        return $security;
    }

    private function silentMercurePublisher(): MercurePublisherService
    {
        return new MercurePublisherService($this->createStub(HubInterface::class), new NullLogger());
    }

    private function transaction(int $transactionId, Character $character, int $quantity, float $unitPrice, string $date): CachedWalletTransaction
    {
        $transaction = (new CachedWalletTransaction())
            ->setCharacter($character)
            ->setTransactionId($transactionId)
            ->setIsBuy(false)
            ->setTypeId(self::SABRE_TYPE_ID)
            ->setQuantity($quantity)
            ->setUnitPrice($unitPrice)
            ->setDate(new \DateTimeImmutable($date))
            ->setLocationId(60003760);
        $this->em->persist($transaction);

        return $transaction;
    }

    private function saleLinkedTo(CachedWalletTransaction $transaction, User $recordedBy): IndustryProjectSale
    {
        return (new IndustryProjectSale())
            ->setTypeId(self::SABRE_TYPE_ID)
            ->setTypeName('Sabre')
            ->setQuantity($transaction->getQuantity())
            ->setUnitPrice($transaction->getUnitPrice())
            ->recalculateTotalPrice()
            ->setSoldAt($transaction->getDate())
            ->setRecordedBy($recordedBy)
            ->setWalletTransaction($transaction);
    }
}
