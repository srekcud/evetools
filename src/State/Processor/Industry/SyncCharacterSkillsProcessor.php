<?php

declare(strict_types=1);

namespace App\State\Processor\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Industry\CharacterSkillCollectionResource;
use App\Entity\CachedCharacterSkill;
use App\Entity\Character;
use App\Entity\User;
use App\Entity\EveToken;
use App\Repository\CachedCharacterSkillRepository;
use App\Service\ESI\CharacterAttributesSynchronizer;
use App\Service\ESI\CharacterStandingsSynchronizer;
use App\Service\ESI\EsiClient;
use App\Service\ESI\TokenManager;
use App\Service\Sync\CharacterSyncFailure;
use App\State\Provider\Industry\IndustryResourceMapper;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Contracts\Service\ResetInterface;

/**
 * @implements ProcessorInterface<mixed, CharacterSkillCollectionResource>
 */
class SyncCharacterSkillsProcessor implements ProcessorInterface, ResetInterface
{
    private const string SKILLS_SCOPE = 'esi-skills.read_skills.v1';
    private const string STANDINGS_SCOPE = 'esi-characters.read_standings.v1';

    private const array SKILLS_WRITTEN_AT_ZERO = [
        CachedCharacterSkill::SKILL_SCIENCE,
        CachedCharacterSkill::SKILL_METALLURGY,
        CachedCharacterSkill::SKILL_RESEARCH,
        CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY,
        CachedCharacterSkill::SKILL_ACCOUNTING,
        CachedCharacterSkill::SKILL_BROKER_RELATIONS,
        CachedCharacterSkill::SKILL_INTERPLANETARY_CONSOLIDATION,
        CachedCharacterSkill::SKILL_COMMAND_CENTER_UPGRADES,
    ];

    private const int INVENTION_ACTIVITY_ID = 8;
    private const int UNTRAINED_SKILL_POINTS = 0;

    /** @var int[]|null */
    private ?array $relevantSkillIds = null;

    /** @var int[] */
    private array $inventionSkillIds = [];

    public function __construct(
        private readonly Security $security,
        private readonly EsiClient $esiClient,
        private readonly TokenManager $tokenManager,
        private readonly CachedCharacterSkillRepository $skillRepository,
        private readonly IndustryResourceMapper $mapper,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
        private readonly CharacterStandingsSynchronizer $standingsSynchronizer,
        private readonly CharacterAttributesSynchronizer $attributesSynchronizer,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): CharacterSkillCollectionResource
    {
        $user = $this->security->getUser();

        if (!$user instanceof User) {
            throw new UnauthorizedHttpException('Bearer', 'Unauthorized');
        }

        $result = new CharacterSkillCollectionResource();
        $syncedCount = 0;
        $failures = [];

        foreach ($user->getCharacters() as $character) {
            $token = $character->getEveToken();
            $characterFailure = null;

            if ($token === null) {
                $characterFailure = CharacterSyncFailure::missingToken($character);
            } elseif (!$token->hasScope(self::SKILLS_SCOPE)) {
                $characterFailure = CharacterSyncFailure::missingScope($character);
            } else {
                try {
                    $this->syncCharacterSkills($character, $token);
                    $this->attributesSynchronizer->sync($character, $token);
                    $syncedCount++;
                } catch (\Throwable $e) {
                    $characterFailure = CharacterSyncFailure::fromThrowable($character, $e);
                    $this->logger->warning('Failed to sync skills for character', $characterFailure->logContext($e->getMessage()));
                }
            }

            if ($token !== null) {
                if ($token->hasScope(self::STANDINGS_SCOPE)) {
                    try {
                        $this->standingsSynchronizer->sync($character, $token);
                    } catch (\Throwable $e) {
                        $standingsFailure = CharacterSyncFailure::fromThrowable($character, $e);
                        $this->logger->warning('Failed to sync standings for character', $standingsFailure->logContext($e->getMessage()));
                        $characterFailure ??= $standingsFailure;
                    }
                } else {
                    $characterFailure ??= CharacterSyncFailure::missingScope($character);
                }
            }

            if ($characterFailure !== null) {
                $failures[] = $characterFailure;
            }

            $skills = $this->skillRepository->findBy(['character' => $character]);
            $result->characters[] = $this->mapper->characterSkillsToResource($character, $skills);
        }

        $result->syncedCount = $syncedCount;
        $result->failedCharacters = array_map(
            static fn (CharacterSyncFailure $failure): array => $failure->toArray(),
            $failures,
        );

        return $result;
    }

    private function syncCharacterSkills(Character $character, EveToken $token): void
    {
        $this->tokenManager->getValidAccessToken($token);

        $characterId = $character->getEveCharacterId();
        $skillsData = $this->esiClient->get(
            "/characters/{$characterId}/skills/",
            $token,
        );

        $allEsiSkills = $skillsData['skills'] ?? null;
        if (!is_array($allEsiSkills) || !array_is_list($allEsiSkills)) {
            throw new \UnexpectedValueException("ESI skills response of character {$characterId} has no 'skills' list");
        }

        $now = new \DateTimeImmutable();

        // Only sync manufacturing-relevant skills (base industry + blueprint science skills)
        $relevantSkillIds = $this->getManufacturingRelevantSkillIds();
        $inventionSkillIds = $this->inventionSkillIds;

        // Index ESI skills by ID for fast lookup
        $esiBySkillId = [];
        foreach ($allEsiSkills as $esiSkill) {
            if (!isset($esiSkill['skill_id'])) {
                throw new \UnexpectedValueException("ESI skills response of character {$characterId} has an entry without 'skill_id'");
            }
            if (!isset($esiSkill['active_skill_level'])) {
                throw new \UnexpectedValueException("ESI skills response of character {$characterId} has skill {$esiSkill['skill_id']} without 'active_skill_level'");
            }
            $esiBySkillId[$esiSkill['skill_id']] = $esiSkill;
        }

        // Load all existing skills for this character in one query
        $existingSkills = $this->skillRepository->findBy(['character' => $character]);
        $existingBySkillId = [];
        foreach ($existingSkills as $skill) {
            $existingBySkillId[$skill->getSkillId()] = $skill;
        }

        // Upsert only relevant skills (skip manual overrides)
        foreach ($relevantSkillIds as $skillId) {
            $level = 0;
            $skillPoints = self::UNTRAINED_SKILL_POINTS;
            if (isset($esiBySkillId[$skillId])) {
                $level = $esiBySkillId[$skillId]['active_skill_level'];
                $esiSkillPoints = $esiBySkillId[$skillId]['skillpoints_in_skill'] ?? null;
                $skillPoints = is_int($esiSkillPoints) ? $esiSkillPoints : null;
            }

            if (isset($existingBySkillId[$skillId])) {
                $existing = $existingBySkillId[$skillId];
                if (!$existing->isManual()) {
                    $existing->setLevel($level);
                    $existing->setSkillPoints($skillPoints);
                    $existing->setCachedAt($now);
                }
            } elseif ($level > 0 || in_array($skillId, self::SKILLS_WRITTEN_AT_ZERO, true) || in_array($skillId, $inventionSkillIds, true)) {
                $skill = new CachedCharacterSkill();
                $skill->setCharacter($character);
                $skill->setSkillId($skillId);
                $skill->setLevel($level);
                $skill->setSkillPoints($skillPoints);
                $skill->setIsManual(false);
                $skill->setCachedAt($now);
                $this->entityManager->persist($skill);
            }
        }

        $this->entityManager->flush();
    }

    /**
     * Get all skill IDs relevant to manufacturing/reactions from the SDE.
     * Includes base industry skills + all science skills required by blueprints.
     *
     * @return int[]
     */
    private function getManufacturingRelevantSkillIds(): array
    {
        if ($this->relevantSkillIds !== null) {
            return $this->relevantSkillIds;
        }

        $conn = $this->entityManager->getConnection();
        $rows = $conn->fetchAllAssociative(
            'SELECT DISTINCT skill_id, activity_id FROM sde_industry_activity_skills WHERE activity_id IN (1, 8, 11)'
        );

        $skillIds = array_values(array_unique(array_map(fn ($r) => (int) $r['skill_id'], $rows)));
        $this->inventionSkillIds = array_values(array_unique(array_map(
            fn ($r) => (int) $r['skill_id'],
            array_filter($rows, fn ($r) => self::INVENTION_ACTIVITY_ID === (int) $r['activity_id']),
        )));

        // Ensure base industry skills and slot skills are always included
        $alwaysInclude = array_unique(array_merge(
            CachedCharacterSkill::INDUSTRY_SKILL_IDS,
            CachedCharacterSkill::SLOT_SKILL_IDS,
            self::SKILLS_WRITTEN_AT_ZERO,
        ));
        foreach ($alwaysInclude as $id) {
            if (!in_array($id, $skillIds, true)) {
                $skillIds[] = $id;
            }
        }

        $this->relevantSkillIds = $skillIds;

        return $skillIds;
    }

    public function reset(): void
    {
        $this->relevantSkillIds = null;
        $this->inventionSkillIds = [];
    }
}
