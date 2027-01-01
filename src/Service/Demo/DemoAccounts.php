<?php

declare(strict_types=1);

namespace App\Service\Demo;

use App\Entity\CachedAsset;
use App\Entity\Character;
use App\Entity\CorpAssetVisibility;
use App\Entity\CorporationMiningExtraction;
use App\Entity\CorporationMiningSyncState;
use App\Entity\CachedStructure;
use App\Entity\EveToken;
use App\Entity\MoonComposition;
use App\Entity\MoonObserverRecord;
use App\Entity\MoonTaxRefinerySetting;
use App\Entity\MoonTaxStatement;
use App\Entity\MoonTaxSyncState;
use App\Entity\User;
use App\Repository\CharacterRepository;
use App\Service\ESI\AuthenticationService;
use App\Service\ESI\TokenManager;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DemoAccounts
{
    private const string TOKEN_LIFETIME = '+10 years';
    public const string PLACEHOLDER_TOKEN = 'demo-placeholder-token';
    private const array CORPORATION_SCOPED_ENTITIES = [
        CachedAsset::class,
        CorpAssetVisibility::class,
        CorporationMiningExtraction::class,
        CorporationMiningSyncState::class,
        MoonComposition::class,
        MoonObserverRecord::class,
        MoonTaxRefinerySetting::class,
        MoonTaxStatement::class,
        MoonTaxSyncState::class,
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private CharacterRepository $characterRepository,
        private TokenManager $tokenManager,
    ) {
    }

    public function existingOwner(): ?User
    {
        return $this->characterRepository
            ->findOneBy(['eveCharacterId' => array_key_first(DemoCast::OWNER_CHARACTERS)])
            ?->getUser();
    }

    public function keepActive(User $owner): void
    {
        $owner->updateLastLogin();
        $this->entityManager->flush();
    }

    public function create(): DemoWorld
    {
        $owner = $this->user(DemoCast::OWNER_CHARACTERS);
        $owner->setPlanetaryHomeLocation(DemoCast::ASSEMBLY_STRUCTURE_ID, DemoCast::ASSEMBLY_STRUCTURE_NAME);
        $participants = [];
        foreach (DemoCast::PARTICIPANT_CHARACTERS as $eveCharacterId => $name) {
            $participants[] = $this->user([$eveCharacterId => $name]);
        }
        $this->entityManager->flush();

        $characters = $owner->getCharacters()->getValues();
        if ($characters === []) {
            throw new \LogicException('The demo owner has no character.');
        }
        $owner->setMainCharacter($characters[0]);
        foreach ($participants as $participant) {
            $participant->setMainCharacter($participant->getCharacters()->first() ?: null);
        }
        $this->entityManager->flush();

        return new DemoWorld($owner, $characters, $participants);
    }

    public function clear(): void
    {
        $userIds = [];
        foreach ($this->characterRepository->findBy(['eveCharacterId' => DemoCast::characterIds()]) as $character) {
            $userId = $character->getUser()?->getId();
            if ($userId !== null) {
                $userIds[$userId->toRfc4122()] = $userId->toRfc4122();
            }
        }
        if ($userIds !== []) {
            $this->entityManager->getConnection()->executeStatement(
                'DELETE FROM industry_projects WHERE owner_id IN (?)',
                [array_values($userIds)],
                [ArrayParameterType::STRING],
            );
            $this->entityManager->getConnection()->executeStatement(
                'DELETE FROM users WHERE id IN (?)',
                [array_values($userIds)],
                [ArrayParameterType::STRING],
            );
        }

        foreach (self::CORPORATION_SCOPED_ENTITIES as $entityClass) {
            $this->entityManager->createQuery(sprintf('DELETE FROM %s e WHERE e.corporationId = :corporationId', $entityClass))
                ->execute(['corporationId' => DemoCast::CORPORATION_ID]);
        }
        $this->entityManager->createQuery(sprintf('DELETE FROM %s s WHERE s.structureId BETWEEN :first AND :last', CachedStructure::class))
            ->execute(['first' => DemoCast::FIRST_STRUCTURE_ID, 'last' => DemoCast::FIRST_STRUCTURE_ID + DemoCast::STRUCTURE_COUNT - 1]);
        $this->entityManager->clear();
    }

    /**
     * @param array<int, string> $characterNames
     */
    private function user(array $characterNames): User
    {
        $user = new User();
        $user->updateLastLogin();
        $this->entityManager->persist($user);

        foreach ($characterNames as $eveCharacterId => $name) {
            $character = (new Character())
                ->setEveCharacterId($eveCharacterId)
                ->setName($name)
                ->setCorporationId(DemoCast::CORPORATION_ID)
                ->setCorporationName(DemoCast::CORPORATION_NAME)
                ->setAllianceId(DemoCast::ALLIANCE_ID)
                ->setAllianceName(DemoCast::ALLIANCE_NAME)
                ->updateLastSync()
                ->setStandingsSyncedAt(new \DateTimeImmutable());
            $token = (new EveToken())
                ->setAccessToken(self::PLACEHOLDER_TOKEN)
                ->setRefreshTokenEncrypted($this->tokenManager->encryptRefreshToken(self::PLACEHOLDER_TOKEN))
                ->setAccessTokenExpiresAt(new \DateTimeImmutable(self::TOKEN_LIFETIME))
                ->setScopes(AuthenticationService::REQUIRED_SCOPES);
            $character->setEveToken($token);
            $user->addCharacter($character);
            $this->entityManager->persist($character);
        }

        return $user;
    }
}
