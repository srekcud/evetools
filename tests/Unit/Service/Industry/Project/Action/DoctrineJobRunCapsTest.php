<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project\Action;

use App\Entity\CachedCharacterSkill;
use App\Entity\Character;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryUserSettings;
use App\Entity\User;
use App\Industry\Application\PlannedJobTimeModifier;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\OutputPerRun;
use App\Industry\Domain\Recipe;
use App\Industry\Domain\Runs;
use App\Repository\CachedCharacterSkillRepository;
use App\Repository\CachedIndustryJobRepository;
use App\Repository\CharacterRepository;
use App\Repository\IndustryProjectBomLineRepository;
use App\Repository\IndustryUserSettingsRepository;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Repository\Sde\IndustryActivitySkillRepository;
use App\Service\Industry\Project\Action\DoctrineJobRunCaps;
use App\Service\Industry\Project\Action\FreeJobSlotsByCharacter;
use App\Service\Industry\Project\ProjectPlanningInputLoader;
use App\Tests\Unit\Industry\Application\Double\InMemoryResearchBaseTimes;
use App\Tests\Unit\Industry\Application\Double\InMemoryRigCategories;
use App\Tests\Unit\Industry\Application\Double\InMemoryUserProductionStructures;
use App\Tests\Unit\Industry\Domain\Double\InMemoryBlueprintCatalog;
use App\Tests\Unit\State\Provider\Industry\Project\BuildsWorkshopProjects;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

#[CoversClass(DoctrineJobRunCaps::class)]
#[AllowMockObjectsWithoutExpectations]
#[Group('issue-1905')]
final class DoctrineJobRunCapsTest extends TestCase
{
    use BuildsWorkshopProjects;

    private const int ALLOY = 16_670;
    private const int ONE_HOUR = 3600;
    private const int BLUEPRINT_MAX_RUNS = 200;
    private const string OWNER_ID = '01890a5d-ac96-774b-bcce-b302099a8057';

    /** @var list<Character> */
    private array $characters = [];

    /** @var array<string, array<int, CachedCharacterSkill>> */
    private array $skillsByCharacterName = [];

    public function testAUserWithoutSettingsIsCappedAtTwoDays(): void
    {
        $this->characterWithReactionsLevel('Alpha', 0);

        self::assertSame(48, $this->capOf(null, ['Alpha' => 1]));
    }

    public function testTheStoredDurationDrivesTheCap(): void
    {
        $this->characterWithReactionsLevel('Alpha', 0);

        self::assertSame(12, $this->capOf(0.5, ['Alpha' => 1]));
    }

    public function testTheCapFollowsTheSkillsOfTheCharacter(): void
    {
        $this->characterWithReactionsLevel('Alpha', 5);

        self::assertSame(60, $this->capOf(2.0, ['Alpha' => 1]));
    }

    public function testTheSlowestCharacterWithAFreeSlotSetsTheCap(): void
    {
        $this->characterWithReactionsLevel('Alpha', 5);
        $this->characterWithReactionsLevel('Bravo', 0);
        $this->characterWithReactionsLevel('Charlie', 5);

        self::assertSame(48, $this->capOf(2.0, ['Alpha' => 1, 'Bravo' => 1, 'Charlie' => 0]));
    }

    public function testACharacterWithoutFreeSlotDoesNotSetTheCapWhenOthersHaveOne(): void
    {
        $this->characterWithReactionsLevel('Alpha', 5);
        $this->characterWithReactionsLevel('Bravo', 0);

        self::assertSame(60, $this->capOf(2.0, ['Alpha' => 1, 'Bravo' => 0]));
    }

    public function testWithoutAnyFreeSlotTheSlowestKnownCharacterSetsTheCap(): void
    {
        $this->characterWithReactionsLevel('Alpha', 5);
        $this->characterWithReactionsLevel('Bravo', 0);

        self::assertSame(48, $this->capOf(2.0, ['Alpha' => 0, 'Bravo' => 0]));
    }

    public function testARunLongerThanTheDurationIsAJobOfOneRun(): void
    {
        $this->characterWithReactionsLevel('Alpha', 0);

        self::assertSame(1, $this->capOf(2.0, ['Alpha' => 1], 3 * 24 * self::ONE_HOUR));
    }

    public function testALineWithoutBaseTimeHasNoCap(): void
    {
        $this->characterWithReactionsLevel('Alpha', 0);

        self::assertNull($this->capOf(2.0, ['Alpha' => 1], null));
    }

    public function testWithoutAnyCharacterWithSkillsThereIsNoCap(): void
    {
        self::assertNull($this->capOf(2.0, []));
    }

    public function testALinePlannedInAnUnknownStructureHasNoCap(): void
    {
        $this->characterWithReactionsLevel('Alpha', 0);

        self::assertNull($this->capOf(2.0, ['Alpha' => 1], self::ONE_HOUR, 'gone-structure'));
    }

    #[Group('issue-2183')]
    public function testTheDurationOfTheProjectOverridesTheSettingOfTheViewer(): void
    {
        $this->characterWithReactionsLevel('Alpha', 0);

        self::assertSame(12, $this->capOf(2.0, ['Alpha' => 1], projectDurationDays: 0.5));
    }

    private function characterWithReactionsLevel(string $name, int $level): void
    {
        $this->characters[] = (new Character())->setName($name);
        $this->skillsByCharacterName[$name] = [
            CachedCharacterSkill::SKILL_REACTIONS => (new CachedCharacterSkill())->setSkillId(CachedCharacterSkill::SKILL_REACTIONS)->setLevel($level),
        ];
    }

    /**
     * @param array<string, int> $freeReactionSlots
     */
    private function capOf(?float $maxJobDurationDays, array $freeReactionSlots, ?int $baseTimeSeconds = self::ONE_HOUR, ?string $plannedStructureId = null, ?float $projectDurationDays = null): ?int
    {
        $owner = $this->createStub(User::class);
        $owner->method('getId')->willReturn(Uuid::fromString(self::OWNER_ID));
        $project = new IndustryProject($owner);
        $project->changeProductionSettings($project->getProductionSettings()->withMaxJobDurationDays($projectDurationDays));
        $line = (new IndustryProjectBomLine())
            ->setProject($project)
            ->setTypeId(self::ALLOY)
            ->setTypeName('Crystallite Alloy')
            ->setRequiredQuantity(100)
            ->setIsJob(true)
            ->setJobGroup('component')
            ->setActivityType('reaction')
            ->setRuns(100)
            ->setTeLevel(0)
            ->setPlannedStructureId($plannedStructureId);
        $lineId = $line->getId()->toRfc4122();

        $recipes = null === $baseTimeSeconds ? [] : [new Recipe(self::ALLOY, ActivityKind::Reaction, new OutputPerRun(1), [], new Runs(self::BLUEPRINT_MAX_RUNS), $baseTimeSeconds)];
        $loader = new ProjectPlanningInputLoader(
            $this->createStub(IndustryProjectBomLineRepository::class),
            $this->createStub(CachedIndustryJobRepository::class),
            $this->createStub(CharacterRepository::class),
            $this->createStub(CachedCharacterSkillRepository::class),
            new InMemoryBlueprintCatalog(...$recipes),
            $this->createStub(IndustryActivityProductRepository::class),
            $this->createStub(IndustryActivitySkillRepository::class),
            new InMemoryUserProductionStructures([self::OWNER_ID => []]),
            new PlannedJobTimeModifier(new InMemoryRigCategories()),
            new InMemoryResearchBaseTimes([]),
        );

        $settingsRepository = $this->createStub(IndustryUserSettingsRepository::class);
        $settingsRepository->method('findOneBy')->willReturn(
            null === $maxJobDurationDays ? null : (new IndustryUserSettings())->setMaxJobDurationDays($maxJobDurationDays),
        );
        $characterRepository = $this->createStub(CharacterRepository::class);
        $characterRepository->method('findByUser')->willReturn($this->characters);
        $skillRepository = $this->createStub(CachedCharacterSkillRepository::class);
        $skillRepository->method('findAllSkillsForCharacter')->willReturnCallback(
            fn (Character $character): array => $this->skillsByCharacterName[$character->getName()],
        );

        $caps = (new DoctrineJobRunCaps($settingsRepository, $characterRepository, $skillRepository, $loader))
            ->capsOf($project, $owner, [$line], [$lineId => self::BLUEPRINT_MAX_RUNS], new FreeJobSlotsByCharacter([], $freeReactionSlots));

        return isset($caps[$lineId]) ? $caps[$lineId]->value : null;
    }
}
