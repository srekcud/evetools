<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry;

use App\Entity\Character;
use App\Entity\FleetDoctrine;
use App\Entity\FleetDoctrineFit;
use App\Entity\IndustryStockpileTarget;
use App\Entity\User;
use App\Tests\Functional\Api\MiningOperation\SeedsBoostShipSde;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-2220')]
final class StockpileItemsImportApiTest extends WebTestCase
{
    use SeedsBoostShipSde;
    use SeedsJitaOrderBooksAndCostIndices;

    private const string IMPORT_URI = '/api/industry/stockpile-targets/items/import';
    private const string PREVIEW_URI = '/api/industry/stockpile-targets/items/preview';

    private const int RIFTER = 587;
    private const int AUTOCANNON = 484;
    private const int EMP_S = 185;
    private const int DAMAGE_CONTROL = 2048;
    private const int WARRIOR_I = 2486;
    private const int NANITE_REPAIR_PASTE = 28668;
    private const int TRITANIUM = 34;

    private const string FIT = "[Rifter, Fit A]\n200mm AutoCannon I, EMP S\n200mm AutoCannon I, EMP S\nDamage Control II\nWarrior I x5\nNanite Repair Paste x100";

    private static int $nextEveCharacterId = 2_220_000_001;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private User $alice;
    private User $bob;
    private ?User $actingUser = null;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        self::getContainer()->set('logger', new NullLogger());
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->recordEsiRequestsInsteadOfSendingThem();

        $this->seedFitSde();
        $this->alice = $this->persistUser('Aria Solberg');
        $this->bob = $this->persistUser('Bob Lenoir');
        $this->em->flush();
    }

    public function testEftFitTimesFiveCreatesOneFinalProductTargetPerTypeAtFiveTimesItsQuantityHullIncluded(): void
    {
        $this->actAs($this->alice);

        $this->request(self::IMPORT_URI, ['source' => 'eft', 'text' => self::FIT, 'multiplier' => 5]);

        self::assertResponseStatusCodeSame(201);
        self::assertSame(
            [
                self::EMP_S => 10,
                self::AUTOCANNON => 10,
                self::RIFTER => 5,
                self::DAMAGE_CONTROL => 5,
                self::WARRIOR_I => 25,
                self::NANITE_REPAIR_PASTE => 500,
            ],
            $this->targetQuantitiesOf($this->alice),
        );
        self::assertSame(['final_product'], array_values(array_unique(array_map(static fn (IndustryStockpileTarget $target): string => $target->getStage(), $this->targetsOf($this->alice)))));
        self::assertSame([null], array_values(array_unique(array_map(static fn (IndustryStockpileTarget $target): ?int => $target->getSourceProductTypeId(), $this->targetsOf($this->alice)))));
        self::assertSame([6, []], [$this->responseJson()['importedCount'], $this->responseJson()['unresolvedNames']]);
    }

    public function testPasteWithTwoFitsAddsTheHullsAndTheSharedModulesTogether(): void
    {
        $this->actAs($this->alice);

        $this->request(self::IMPORT_URI, ['source' => 'eft', 'text' => "[Rifter, Fit A]\nDamage Control II\n\n[Rifter, Fit B]\nDamage Control II"]);

        self::assertSame([self::RIFTER => 2, self::DAMAGE_CONTROL => 2], $this->targetQuantitiesOf($this->alice));
    }

    public function testMultibuyListTimesThreeCreatesATargetPerLine(): void
    {
        $this->actAs($this->alice);

        $this->request(self::IMPORT_URI, ['source' => 'multibuy', 'text' => "Tritanium x1000\n10 x Rifter\nRifter x2", 'multiplier' => 3]);

        self::assertResponseStatusCodeSame(201);
        self::assertSame([self::TRITANIUM => 3000, self::RIFTER => 36], $this->targetQuantitiesOf($this->alice));
    }

    public function testSavedDoctrineTimesTwoCountsEveryFitAndReadsTheDroneQuantityFromTheStoredText(): void
    {
        $doctrine = $this->persistDoctrineOf($this->alice, [self::FIT, "[Rifter, Fit B]\nDamage Control II"]);
        $this->em->flush();
        $this->actAs($this->alice);

        $this->request(self::IMPORT_URI, ['source' => 'doctrine', 'doctrineId' => (string) $doctrine->getId(), 'multiplier' => 2]);

        self::assertResponseStatusCodeSame(201);
        self::assertSame(
            [
                self::EMP_S => 4,
                self::AUTOCANNON => 4,
                self::RIFTER => 4,
                self::DAMAGE_CONTROL => 4,
                self::WARRIOR_I => 10,
                self::NANITE_REPAIR_PASTE => 200,
            ],
            $this->targetQuantitiesOf($this->alice),
        );
    }

    public function testDoctrineOfAnotherUserAnswersNotFoundAndImportsNothing(): void
    {
        $doctrine = $this->persistDoctrineOf($this->bob, [self::FIT]);
        $this->em->flush();
        $this->actAs($this->alice);

        $this->request(self::IMPORT_URI, ['source' => 'doctrine', 'doctrineId' => (string) $doctrine->getId()]);

        self::assertResponseStatusCodeSame(404);
        self::assertSame([], $this->targetQuantitiesOf($this->alice));
    }

    public function testUnknownDoctrineIdentifierAnswersNotFound(): void
    {
        $this->actAs($this->alice);

        $this->request(self::IMPORT_URI, ['source' => 'doctrine', 'doctrineId' => 'not-a-uuid']);

        self::assertResponseStatusCodeSame(404);
    }

    public function testMergeAddsToAnExistingTargetAndReplaceDropsTheOthers(): void
    {
        $this->actAs($this->alice);
        $this->request(self::IMPORT_URI, ['source' => 'multibuy', 'text' => "Rifter x4\nTritanium x10"]);

        $this->request(self::IMPORT_URI, ['source' => 'eft', 'text' => "[Rifter, Fit A]\nDamage Control II", 'multiplier' => 2, 'mode' => 'merge']);

        self::assertSame([self::TRITANIUM => 10, self::RIFTER => 6, self::DAMAGE_CONTROL => 2], $this->targetQuantitiesOf($this->alice));

        $this->request(self::IMPORT_URI, ['source' => 'eft', 'text' => "[Rifter, Fit A]\nDamage Control II", 'mode' => 'replace']);

        self::assertSame([self::RIFTER => 1, self::DAMAGE_CONTROL => 1], $this->targetQuantitiesOf($this->alice));
    }

    public function testUnresolvedNamesAreReportedNotImportedAndNeverTurnIntoATarget(): void
    {
        $this->actAs($this->alice);

        $this->request(self::IMPORT_URI, ['source' => 'eft', 'text' => "[Rifter, Fit A]\nDamage Control II\nImaginary Module I"]);

        self::assertResponseStatusCodeSame(201);
        self::assertSame(['Imaginary Module I'], $this->responseJson()['unresolvedNames']);
        self::assertSame([self::RIFTER => 1, self::DAMAGE_CONTROL => 1], $this->targetQuantitiesOf($this->alice));
    }

    public function testListWithNothingReadableIsRefusedAndKeepsTheExistingTargetsEvenInReplaceMode(): void
    {
        $this->actAs($this->alice);
        $this->request(self::IMPORT_URI, ['source' => 'multibuy', 'text' => 'Tritanium x10']);

        $this->request(self::IMPORT_URI, ['source' => 'multibuy', 'text' => 'Imaginary Module I', 'mode' => 'replace']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([self::TRITANIUM => 10], $this->targetQuantitiesOf($this->alice));
    }

    public function testQuantityAboveTheTargetLimitOnceMultipliedIsRefused(): void
    {
        $this->actAs($this->alice);

        $this->request(self::IMPORT_URI, ['source' => 'multibuy', 'text' => 'Tritanium x1500000000', 'multiplier' => 2]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->targetQuantitiesOf($this->alice));
    }

    public function testTwoLinesOfTheSameItemSummingBeyondTheIntegerRangeAreRefusedNotAServerError(): void
    {
        $this->actAs($this->alice);

        $this->request(self::IMPORT_URI, ['source' => 'multibuy', 'text' => "Tritanium x99999999999999999999\nTritanium x99999999999999999999"]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->targetQuantitiesOf($this->alice));
    }

    public function testMergeThatWouldPushATargetAboveTheLimitIsRefused(): void
    {
        $this->actAs($this->alice);
        $this->request(self::IMPORT_URI, ['source' => 'multibuy', 'text' => 'Tritanium x1500000000']);

        $this->request(self::IMPORT_URI, ['source' => 'multibuy', 'text' => 'Tritanium x1500000000', 'mode' => 'merge']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([self::TRITANIUM => 1_500_000_000], $this->targetQuantitiesOf($this->alice));
    }

    /**
     */
    #[DataProvider('invalidBodies')]
    public function testInvalidBodyIsRefused(array $body): void
    {
        $this->actAs($this->alice);

        $this->request(self::IMPORT_URI, $body);

        self::assertResponseStatusCodeSame(422);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidBodies(): array
    {
        return [
            'multiplier zero' => [['source' => 'eft', 'text' => '[Rifter, A]', 'multiplier' => 0]],
            'multiplier above the maximum' => [['source' => 'eft', 'text' => '[Rifter, A]', 'multiplier' => 1001]],
            'blank text' => [['source' => 'multibuy', 'text' => '  ']],
            'doctrine without identifier' => [['source' => 'doctrine']],
            'unknown source' => [['source' => 'contract', 'text' => 'Rifter']],
            'missing source' => [['text' => 'Rifter']],
            'text above the limit' => [['source' => 'multibuy', 'text' => str_repeat('a', 20_001)]],
            'unknown mode' => [['source' => 'multibuy', 'text' => 'Rifter', 'mode' => 'wipe']],
            'eft without a header' => [['source' => 'eft', 'text' => 'Damage Control II']],
            'eft line above the quantity limit' => [['source' => 'eft', 'text' => "[Rifter, A]\nWarrior I x1000001"]],
        ];
    }

    public function testPreviewListsTheItemsAsFinalProductsWithTheirMultipliedQuantityAndTheUnresolvedNamesWithoutImporting(): void
    {
        $this->seedNoJitaSellOrderFor(self::RIFTER, self::DAMAGE_CONTROL);
        $this->actAs($this->alice);

        $this->request(self::PREVIEW_URI, ['source' => 'eft', 'text' => "[Rifter, Fit A]\nDamage Control II\nImaginary Module I", 'multiplier' => 5]);

        self::assertResponseStatusCodeSame(201);
        $preview = $this->responseJson();
        self::assertSame(
            [[self::RIFTER, 'Rifter', 5], [self::DAMAGE_CONTROL, 'Damage Control II', 5]],
            array_map(static fn (array $item): array => [$item['typeId'], $item['typeName'], $item['quantity']], $preview['stages']['final_product']),
        );
        self::assertSame([[], [], []], [$preview['stages']['raw_material'], $preview['stages']['intermediate'], $preview['stages']['component']]);
        self::assertSame([2, ['Imaginary Module I']], [$preview['totalItems'], $preview['unresolvedNames']]);
        self::assertSame([self::RIFTER, self::DAMAGE_CONTROL], $preview['missingPriceTypeIds']);
        self::assertNull($preview['estimatedCost']);
        self::assertSame([], $this->targetQuantitiesOf($this->alice));
    }

    public function testAnonymousRequestsAreRefused(): void
    {
        $this->request(self::IMPORT_URI, ['source' => 'multibuy', 'text' => 'Rifter']);
        self::assertResponseStatusCodeSame(401);

        $this->request(self::PREVIEW_URI, ['source' => 'multibuy', 'text' => 'Rifter']);
        self::assertResponseStatusCodeSame(401);
    }

    private function seedFitSde(): void
    {
        $ships = $this->sdeCategory($this->em, 6, 'Ship');
        $modules = $this->sdeCategory($this->em, 7, 'Module');
        $charges = $this->sdeCategory($this->em, 8, 'Charge');
        $drones = $this->sdeCategory($this->em, 18, 'Drone');
        $materials = $this->sdeCategory($this->em, 4, 'Material');
        $frigates = $this->sdeGroup($this->em, 25, 'Frigate', $ships);
        $projectileWeapons = $this->sdeGroup($this->em, 55, 'Projectile Weapon', $modules);
        $damageControls = $this->sdeGroup($this->em, 60, 'Damage Control', $modules);
        $projectileAmmo = $this->sdeGroup($this->em, 83, 'Projectile Ammo', $charges);
        $repairPaste = $this->sdeGroup($this->em, 1010, 'Repair Paste', $charges);
        $combatDrones = $this->sdeGroup($this->em, 100, 'Combat Drone', $drones);
        $minerals = $this->sdeGroup($this->em, 18, 'Mineral', $materials);

        $this->sdeType($this->em, self::RIFTER, 'Rifter', $frigates);
        $this->sdeType($this->em, self::AUTOCANNON, '200mm AutoCannon I', $projectileWeapons);
        $this->sdeType($this->em, self::DAMAGE_CONTROL, 'Damage Control II', $damageControls);
        $this->sdeType($this->em, self::EMP_S, 'EMP S', $projectileAmmo);
        $this->sdeType($this->em, self::NANITE_REPAIR_PASTE, 'Nanite Repair Paste', $repairPaste);
        $this->sdeType($this->em, self::WARRIOR_I, 'Warrior I', $combatDrones);
        $this->sdeType($this->em, self::TRITANIUM, 'Tritanium', $minerals);
    }

    private function persistUser(string $characterName): User
    {
        $user = new User();
        $character = (new Character())
            ->setEveCharacterId(self::$nextEveCharacterId++)
            ->setName($characterName)
            ->setCorporationId(98_220_001)
            ->setCorporationName('Corporation 98220001');
        $user->addCharacter($character);
        $this->em->persist($character);
        $user->setMainCharacter($character);
        $this->em->persist($user);

        return $user;
    }

    /**
     * @param list<string> $eftTexts
     */
    private function persistDoctrineOf(User $owner, array $eftTexts): FleetDoctrine
    {
        $doctrine = (new FleetDoctrine())->setOwner($owner)->setName('Rifter wing');
        foreach ($eftTexts as $index => $eft) {
            $doctrine->addFit(
                (new FleetDoctrineFit())
                    ->setName('Stored fit '.($index + 1))
                    ->setEft($eft)
                    ->setHullTypeId(self::RIFTER)
                    ->setHullName('Rifter')
                    ->setEntries([])
                    ->setUnresolvedNames([]),
            );
        }
        $this->em->persist($doctrine);

        return $doctrine;
    }

    /**
     * @return list<IndustryStockpileTarget>
     */
    private function targetsOf(User $user): array
    {
        $this->em->clear();

        return $this->em->getRepository(IndustryStockpileTarget::class)->findBy(['user' => $user->getId()]);
    }

    /**
     * @return array<int, int>
     */
    private function targetQuantitiesOf(User $user): array
    {
        $quantities = [];
        foreach ($this->targetsOf($user) as $target) {
            $quantities[$target->getTypeId()] = $target->getTargetQuantity();
        }
        ksort($quantities);

        return $quantities;
    }

    private function actAs(User $user): void
    {
        $this->actingUser = $user;
        $this->client->getKernel()->boot();
        $this->client->loginUser($this->em->find(User::class, $user->getId()), 'api');
    }

    private function request(string $uri, array $body): void
    {
        if (null !== $this->actingUser) {
            $this->client->getKernel()->boot();
            $this->client->loginUser($this->em->find(User::class, $this->actingUser->getId()), 'api');
        }
        $this->client->request(
            'POST',
            $uri,
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ],
            content: json_encode($body, JSON_THROW_ON_ERROR),
        );
    }

    private function responseJson(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }
}
