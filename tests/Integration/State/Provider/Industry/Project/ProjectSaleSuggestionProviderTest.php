<?php

declare(strict_types=1);

namespace App\Tests\Integration\State\Provider\Industry\Project;

use ApiPlatform\Metadata\Get;
use App\ApiResource\Industry\Project\ProjectSaleSuggestionListResource;
use App\Entity\CachedWalletTransaction;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectProduct;
use App\Entity\IndustryProjectParticipant;
use App\Entity\IndustryProjectSale;
use App\Entity\ProjectLifecycle;
use App\Entity\User;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Enum\ProjectStatus;
use App\Repository\CachedWalletTransactionRepository;
use App\Repository\CharacterWalletReadingRepository;
use App\Repository\IndustryProjectRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Sync\WalletReadingStateReader;
use App\Service\Industry\Project\ProjectAccessChecker;
use App\State\Provider\Industry\Project\ProjectSaleSuggestionProvider;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Integration\RecordsSqlQueries;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\SecurityBundle\Security;

#[Group('issue-241')]
final class ProjectSaleSuggestionProviderTest extends IntegrationTestCase
{
    use RecordsSqlQueries;

    private const int MAX_QUERIES = 6;
    private const int SABRE_TYPE_ID = 22456;
    private const int TRANSACTIONS_PER_CHARACTER = 2;

    private static int $lastTransactionId = 6_241_100_000;

    public function testSuggestionsIssueTheSameQueriesForTwoOrFourCharactersOfTheUser(): void
    {
        [$twoCharactersOwnerId, $twoCharactersProjectId] = $this->createOwnerSellingWithCharacters('Rhea Tallis', charactersCount: 2);
        [$fourCharactersOwnerId, $fourCharactersProjectId] = $this->createOwnerSellingWithCharacters('Joss Varn', charactersCount: 4);

        [$twoCharactersQueries, $twoCharactersSuggestions] = $this->queriesSuggestingTheSales($twoCharactersOwnerId, $twoCharactersProjectId);
        [$fourCharactersQueries, $fourCharactersSuggestions] = $this->queriesSuggestingTheSales($fourCharactersOwnerId, $fourCharactersProjectId);

        self::assertSame([4, 8], [$twoCharactersSuggestions, $fourCharactersSuggestions]);
        self::assertCount(
            \count($twoCharactersQueries),
            $fourCharactersQueries,
            sprintf(
                "2 characters: %d queries; 4 characters: %d queries:\n%s",
                \count($twoCharactersQueries),
                \count($fourCharactersQueries),
                implode("\n", $fourCharactersQueries),
            ),
        );
    }

    public function testSuggestionsOfFourCharactersIssueABoundedNumberOfQueries(): void
    {
        [$ownerId, $projectId] = $this->createOwnerSellingWithCharacters('Nadia Prell', charactersCount: 4);

        [$queries] = $this->queriesSuggestingTheSales($ownerId, $projectId);

        self::assertLessThanOrEqual(
            self::MAX_QUERIES,
            \count($queries),
            sprintf("expected at most %d queries, got %d:\n%s", self::MAX_QUERIES, \count($queries), implode("\n", $queries)),
        );
    }

    private function createOwnerSellingWithCharacters(string $prefix, int $charactersCount): array
    {
        $owner = $this->createUser();
        $characters = [];
        for ($characterIndex = 1; $characterIndex <= $charactersCount; ++$characterIndex) {
            $characters[] = $this->createCharacter($owner, sprintf('Seller %d of %s', $characterIndex, $prefix));
        }
        $owner->setMainCharacter($characters[0]);

        $project = (new IndustryProject())->setOwner($owner)->setName(sprintf('%s project', $prefix))->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Selling));
        (new \ReflectionProperty(IndustryProject::class, 'createdAt'))->setValue($project, new \DateTimeImmutable('2026-10-20T10:00:00+00:00'));
        $this->em->persist($project);
        $project->addMember((new IndustryProjectParticipant())->setUser($owner)->setRole(ParticipantRole::Owner)->setStatus(ParticipantStatus::Accepted));
        $project->addItem((new IndustryProjectProduct())->setTypeId(self::SABRE_TYPE_ID)->setTypeName('Sabre')->setMeLevel(10)->setRuns(1));
        $project->addSale($this->manualSale($owner, 3, 61_250_000.0));
        $project->addSale($this->manualSale($owner, 2, 60_000_000.0));

        foreach ($characters as $characterIndex => $character) {
            for ($transactionIndex = 1; $transactionIndex <= self::TRANSACTIONS_PER_CHARACTER; ++$transactionIndex) {
                $this->em->persist((new CachedWalletTransaction())
                    ->setCharacter($character)
                    ->setTransactionId(++self::$lastTransactionId)
                    ->setIsBuy(false)
                    ->setTypeId(self::SABRE_TYPE_ID)
                    ->setQuantity($transactionIndex + 1)
                    ->setUnitPrice(60_000_000.0 + $characterIndex * 250_000.0)
                    ->setDate(new \DateTimeImmutable(sprintf('2026-10-%02dT12:00:00+00:00', 21 + $characterIndex)))
                    ->setLocationId(60003760));
            }
        }

        $this->em->flush();

        return [(string) $owner->getId(), (string) $project->getId()];
    }

    private function queriesSuggestingTheSales(string $ownerId, string $projectId): array
    {
        $this->em->clear();
        $owner = $this->em->find(User::class, $ownerId);
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($owner);
        $provider = new ProjectSaleSuggestionProvider(
            new AuthenticatedUser($security),
            self::getContainer()->get(IndustryProjectRepository::class),
            self::getContainer()->get(ProjectAccessChecker::class),
            self::getContainer()->get(CachedWalletTransactionRepository::class),
            new WalletReadingStateReader(self::getContainer()->get(CharacterWalletReadingRepository::class)));

        $suggestions = [];
        $queries = $this->sqlExecutedDuring(function () use ($provider, $projectId, &$suggestions): void {
            $list = $provider->provide(new Get(), ['projectId' => $projectId]);
            self::assertInstanceOf(ProjectSaleSuggestionListResource::class, $list);
            $suggestions = $list->suggestions;
        });

        return [$queries, \count($suggestions)];
    }

    private function manualSale(User $recordedBy, int $quantity, float $unitPrice): IndustryProjectSale
    {
        return (new IndustryProjectSale())
            ->setTypeId(0)
            ->setTypeName('Sabre')
            ->setQuantity($quantity)
            ->setUnitPrice($unitPrice)
            ->recalculateTotalPrice()
            ->setSoldAt(new \DateTimeImmutable('2026-10-24T22:00:00+00:00'))
            ->setRecordedBy($recordedBy);
    }
}
