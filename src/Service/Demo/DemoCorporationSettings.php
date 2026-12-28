<?php

declare(strict_types=1);

namespace App\Service\Demo;

use App\Entity\CorpAssetVisibility;
use App\Entity\IndustryStructureConfig;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DemoCorporationSettings
{
    private const string ASSEMBLY_STRUCTURE_NAME = 'Perimeter - Lantern Deepworks Assembly Complex';
    private const string ASSEMBLY_STRUCTURE_TYPE = 'azbel';
    private const string ASSEMBLY_SECURITY_TYPE = 'highsec';
    private const float ASSEMBLY_FACILITY_TAX_PERCENT = 1.0;
    private const array VISIBLE_HANGAR_DIVISIONS = [1, 2, 3];

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function seed(DemoWorld $world): void
    {
        $this->entityManager->persist((new IndustryStructureConfig())
            ->setUser($world->owner)
            ->setName(self::ASSEMBLY_STRUCTURE_NAME)
            ->setStructureType(self::ASSEMBLY_STRUCTURE_TYPE)
            ->setSecurityType(self::ASSEMBLY_SECURITY_TYPE)
            ->setFacilityTaxPercent(self::ASSEMBLY_FACILITY_TAX_PERCENT)
            ->setCorporationId(DemoCast::CORPORATION_ID)
            ->setLocationId(DemoCast::ASSEMBLY_STRUCTURE_ID)
            ->setSolarSystemId(DemoCast::SOLAR_SYSTEM_ID)
            ->setIsCorporationStructure(true)
            ->setIsDefault(true));
        $this->entityManager->persist((new CorpAssetVisibility())
            ->setCorporationId(DemoCast::CORPORATION_ID)
            ->setVisibleDivisions(self::VISIBLE_HANGAR_DIVISIONS)
            ->setConfiguredBy($world->owner));
        $this->entityManager->flush();
    }
}
