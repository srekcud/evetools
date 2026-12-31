<?php

declare(strict_types=1);

namespace App\Service\Demo;

use App\Entity\CorpAssetVisibility;
use App\Entity\IndustryStructureConfig;
use App\Entity\IndustryUserSettings;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DemoCorporationSettings
{
    private const string ASSEMBLY_STRUCTURE_NAME = 'Perimeter - Lantern Deepworks Assembly Complex';
    private const string ASSEMBLY_STRUCTURE_TYPE = 'azbel';
    private const string ASSEMBLY_SECURITY_TYPE = 'highsec';
    private const array ASSEMBLY_RIGS = [
        'Standup L-Set Advanced Medium Ship Manufacturing Efficiency I',
        'Standup L-Set Drone and Fighter Manufacturing Efficiency I',
        'Standup L-Set Advanced Component Manufacturing Efficiency I',
    ];
    private const string REACTION_STRUCTURE_NAME = 'Tama - Lantern Deepworks Reaction Farm';
    private const string REACTION_STRUCTURE_TYPE = 'athanor';
    private const string REACTION_SECURITY_TYPE = 'lowsec';
    private const array REACTION_RIGS = [
        'Standup M-Set Composite Reactor Material Efficiency I',
        'Standup M-Set Hybrid Reactor Material Efficiency I',
    ];
    private const float FACILITY_TAX_PERCENT = 1.0;
    private const array VISIBLE_HANGAR_DIVISIONS = [1, 2, 3];

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function seed(DemoWorld $world): void
    {
        $this->entityManager->persist($this->structure($world)
            ->setName(self::ASSEMBLY_STRUCTURE_NAME)
            ->setStructureType(self::ASSEMBLY_STRUCTURE_TYPE)
            ->setSecurityType(self::ASSEMBLY_SECURITY_TYPE)
            ->setRigs(self::ASSEMBLY_RIGS)
            ->setLocationId(DemoCast::ASSEMBLY_STRUCTURE_ID)
            ->setSolarSystemId(DemoCast::SOLAR_SYSTEM_ID)
            ->setIsDefault(true));
        $this->entityManager->persist($this->structure($world)
            ->setName(self::REACTION_STRUCTURE_NAME)
            ->setStructureType(self::REACTION_STRUCTURE_TYPE)
            ->setSecurityType(self::REACTION_SECURITY_TYPE)
            ->setRigs(self::REACTION_RIGS)
            ->setLocationId(DemoCast::REACTION_STRUCTURE_ID)
            ->setSolarSystemId(DemoCast::REACTION_SOLAR_SYSTEM_ID)
            ->setIsDefault(false));
        $this->entityManager->persist((new IndustryUserSettings())
            ->setUser($world->owner)
            ->setFavoriteManufacturingSystemId(DemoCast::SOLAR_SYSTEM_ID)
            ->setFavoriteReactionSystemId(DemoCast::REACTION_SOLAR_SYSTEM_ID));
        $this->entityManager->persist((new CorpAssetVisibility())
            ->setCorporationId(DemoCast::CORPORATION_ID)
            ->setVisibleDivisions(self::VISIBLE_HANGAR_DIVISIONS)
            ->setConfiguredBy($world->owner));
        $this->entityManager->flush();
    }

    private function structure(DemoWorld $world): IndustryStructureConfig
    {
        return (new IndustryStructureConfig())
            ->setUser($world->owner)
            ->setFacilityTaxPercent(self::FACILITY_TAX_PERCENT)
            ->setCorporationId(DemoCast::CORPORATION_ID)
            ->setIsCorporationStructure(true);
    }
}
