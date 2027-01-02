<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Mapper\Industry;

use App\Entity\FleetDoctrine;
use App\Entity\FleetDoctrineFit;
use App\Entity\User;
use App\Service\Industry\Doctrine\CorporationBoard;
use App\Service\Industry\Doctrine\FitReport;
use App\State\Mapper\Industry\FleetDoctrineResourceMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(FleetDoctrineResourceMapper::class)]
#[Group('issue-2249')]
final class FleetDoctrineCorporationMapperTest extends TestCase
{
    public function testAPilotWithKnownAndUnknownGapsOnlyGivesTheKnownMissingSkillsWithoutTheHeldLevel(): void
    {
        $fit = (new FleetDoctrineFit())->setName('Fit A')->setHullTypeId(587)->setHullName('Rifter')->setEft('[Rifter, Fit A]')->setEntries([])->setUnresolvedNames([]);
        $doctrine = (new FleetDoctrine())->setOwner(new User())->setName('Wing')->addFit($fit);
        $report = new FitReport($fit, [], [[
            'characterId' => 42,
            'characterName' => 'Mixed Pilot',
            'verdict' => 'cannot_fly',
            'gaps' => [
                ['skillId' => 3300, 'skillName' => 'Gunnery', 'requiredLevel' => 3, 'heldLevel' => 1],
                ['skillId' => 3436, 'skillName' => null, 'requiredLevel' => 2, 'heldLevel' => null],
                ['skillId' => 3303, 'skillName' => 'Small Projectile Turret', 'requiredLevel' => 1, 'heldLevel' => 0],
            ],
        ]], ['can_fly' => 0, 'unknown' => 0, 'cannot_fly' => 1]);

        $resource = (new FleetDoctrineResourceMapper())->corporationResourceOf($doctrine, true, [new CorporationBoard(98_000_001, 'Corp', [$report])]);

        self::assertTrue($resource->sharingEnabled);
        self::assertSame(
            [
                ['skillId' => 3300, 'skillName' => 'Gunnery', 'requiredLevel' => 3],
                ['skillId' => 3303, 'skillName' => 'Small Projectile Turret', 'requiredLevel' => 1],
            ],
            $resource->corporations[0]['fits'][0]['pilots'][0]['missingSkills'],
        );
        self::assertSame(['corporationId' => 98_000_001, 'corporationName' => 'Corp'], [
            'corporationId' => $resource->corporations[0]['corporationId'],
            'corporationName' => $resource->corporations[0]['corporationName'],
        ]);
    }
}
