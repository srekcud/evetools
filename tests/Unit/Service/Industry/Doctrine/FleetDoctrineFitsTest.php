<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Doctrine;

use App\Entity\Sde\InvCategory;
use App\Entity\Sde\InvGroup;
use App\Entity\Sde\InvType;
use App\Repository\Sde\InvTypeRepository;
use App\Service\Industry\Doctrine\FleetDoctrineFits;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

#[CoversClass(FleetDoctrineFits::class)]
#[Group('issue-2219')]
final class FleetDoctrineFitsTest extends TestCase
{
    private const int SHIP_CATEGORY = 6;
    private const int MODULE_CATEGORY = 7;
    private const int CHARGE_CATEGORY = 8;
    private const int DRONE_CATEGORY = 18;
    private const int FIGHTER_CATEGORY = 87;

    private const int RIFTER = 587;
    private const int MERLIN = 603;
    private const int AUTOCANNON = 484;
    private const int EMP_S = 185;
    private const int DAMAGE_CONTROL = 2048;
    private const int WARRIOR_I = 2486;
    private const int TEMPLAR_II = 40556;
    private const int NANITE_REPAIR_PASTE = 28668;
    private const int RETIRED_MODULE = 9901;

    public function testFitResolvesTheHullTheModulesTheChargeAndTheDroneAndIgnoresTheCargoLine(): void
    {
        $eft = "[Rifter, Fit A]\n200mm AutoCannon I, EMP S\nWarrior I x5\nNanite Repair Paste x100";

        $fits = $this->fits()->fromEft($eft);

        self::assertCount(1, $fits);
        self::assertSame([self::RIFTER, 'Rifter', 'Fit A', $eft], [$fits[0]->getHullTypeId(), $fits[0]->getHullName(), $fits[0]->getName(), $fits[0]->getEft()]);
        self::assertSame(
            [
                ['typeId' => self::AUTOCANNON, 'typeName' => '200mm AutoCannon I', 'kind' => 'module'],
                ['typeId' => self::EMP_S, 'typeName' => 'EMP S', 'kind' => 'charge'],
                ['typeId' => self::WARRIOR_I, 'typeName' => 'Warrior I', 'kind' => 'drone'],
            ],
            $fits[0]->getEntries(),
        );
        self::assertSame([], $fits[0]->getUnresolvedNames());
    }

    public function testFighterLineIsReadAsADroneEntry(): void
    {
        $fits = $this->fits()->fromEft("[Rifter, Fit A]\nTemplar II x9");

        self::assertSame([['typeId' => self::TEMPLAR_II, 'typeName' => 'Templar II', 'kind' => 'drone']], $fits[0]->getEntries());
    }

    public function testNamesNotFoundOrNotPublishedAreKeptAsUnresolvedAndTheFitStaysReadable(): void
    {
        $fits = $this->fits()->fromEft("[Rifter, Fit A]\nDamage Control II\nImaginary Module I\n200mm AutoCannon I, Imaginary Charge\nRetired Module I\nGhost Drone x3");

        self::assertSame(
            [['typeId' => self::DAMAGE_CONTROL, 'typeName' => 'Damage Control II', 'kind' => 'module'], ['typeId' => self::AUTOCANNON, 'typeName' => '200mm AutoCannon I', 'kind' => 'module']],
            $fits[0]->getEntries(),
        );
        self::assertSame(['Imaginary Module I', 'Imaginary Charge', 'Retired Module I', 'Ghost Drone'], $fits[0]->getUnresolvedNames());
    }

    public function testSpacesOfANameAreNormalisedBeforeItIsResolved(): void
    {
        $fits = $this->fits()->fromEft("[Rifter, Fit A]\n200mm   AutoCannon   I");

        self::assertSame([['typeId' => self::AUTOCANNON, 'typeName' => '200mm AutoCannon I', 'kind' => 'module']], $fits[0]->getEntries());
    }

    public function testPasteWithTwoHeadersGivesTwoFitsEachWithItsOwnHull(): void
    {
        $fits = $this->fits()->fromEft("[Rifter, Fit A]\nDamage Control II\n\n[Merlin, Fit B]\nWarrior I x2");

        self::assertSame(
            [self::RIFTER, 'Fit A', self::MERLIN, 'Fit B'],
            [$fits[0]->getHullTypeId(), $fits[0]->getName(), $fits[1]->getHullTypeId(), $fits[1]->getName()],
        );
        self::assertSame([['typeId' => self::DAMAGE_CONTROL, 'typeName' => 'Damage Control II', 'kind' => 'module']], $fits[0]->getEntries());
        self::assertSame([['typeId' => self::WARRIOR_I, 'typeName' => 'Warrior I', 'kind' => 'drone']], $fits[1]->getEntries());
        self::assertSame("[Merlin, Fit B]\nWarrior I x2", $fits[1]->getEft());
    }

    public function testUnknownHullIsRefusedAsUnprocessable(): void
    {
        $this->expectException(UnprocessableEntityHttpException::class);

        $this->fits()->fromEft("[Rifter, Fit A]\nDamage Control II\n\n[Nonexistent Hull, Fit B]\nDamage Control II");
    }

    public function testHullThatIsNotAShipIsRefusedAsUnprocessable(): void
    {
        $this->expectException(UnprocessableEntityHttpException::class);

        $this->fits()->fromEft("[Damage Control II, Fit A]\nDamage Control II");
    }

    public function testUnpublishedHullIsRefusedAsUnprocessable(): void
    {
        $this->expectException(UnprocessableEntityHttpException::class);

        $this->fits()->fromEft("[Retired Module I, Fit A]\nDamage Control II");
    }

    public function testTextWithoutAFitHeaderIsRefusedAsUnprocessable(): void
    {
        $this->expectException(UnprocessableEntityHttpException::class);

        $this->fits()->fromEft("Damage Control II\nWarrior I x5");
    }

    private function fits(): FleetDoctrineFits
    {
        $ship = $this->groupOf(25, 'Frigate', self::SHIP_CATEGORY, 'Ship');
        $module = $this->groupOf(60, 'Damage Control', self::MODULE_CATEGORY, 'Module');
        $charge = $this->groupOf(83, 'Projectile Ammo', self::CHARGE_CATEGORY, 'Charge');
        $drone = $this->groupOf(100, 'Combat Drone', self::DRONE_CATEGORY, 'Drone');
        $fighter = $this->groupOf(1652, 'Light Fighter', self::FIGHTER_CATEGORY, 'Fighter');

        $types = [];
        foreach ([
            [self::RIFTER, 'Rifter', $ship, true],
            [self::MERLIN, 'Merlin', $ship, true],
            [self::AUTOCANNON, '200mm AutoCannon I', $module, true],
            [self::DAMAGE_CONTROL, 'Damage Control II', $module, true],
            [self::EMP_S, 'EMP S', $charge, true],
            [self::NANITE_REPAIR_PASTE, 'Nanite Repair Paste', $charge, true],
            [self::WARRIOR_I, 'Warrior I', $drone, true],
            [self::TEMPLAR_II, 'Templar II', $fighter, true],
            [self::RETIRED_MODULE, 'Retired Module I', $module, false],
        ] as [$typeId, $typeName, $group, $published]) {
            $types[$typeId] = (new InvType())->setTypeId($typeId)->setTypeName($typeName)->setGroup($group)->setPublished($published);
        }

        $repository = $this->createStub(InvTypeRepository::class);
        $repository->method('findByNames')->willReturnCallback(
            static function (array $names) use ($types): array {
                $resolved = [];
                foreach ($names as $name) {
                    foreach ($types as $type) {
                        if (0 === strcasecmp($type->getTypeName(), $name)) {
                            $resolved[$name] = $type;
                        }
                    }
                }

                return $resolved;
            },
        );
        $repository->method('findByTypeIds')->willReturnCallback(
            static fn (array $typeIds): array => array_intersect_key($types, array_flip($typeIds)),
        );

        return new FleetDoctrineFits($repository);
    }

    private function groupOf(int $groupId, string $groupName, int $categoryId, string $categoryName): InvGroup
    {
        $category = (new InvCategory())->setCategoryId($categoryId)->setCategoryName($categoryName);

        return (new InvGroup())->setGroupId($groupId)->setGroupName($groupName)->setCategory($category);
    }
}
