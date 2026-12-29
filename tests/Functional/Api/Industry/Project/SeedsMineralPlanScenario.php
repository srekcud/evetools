<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry\Project;

use App\Constant\EveConstants;
use App\Entity\IndustryProjectProduct;
use App\Entity\IndustryUserSettings;
use App\Entity\ReprocessingProfile;
use App\Entity\Sde\InvCategory;
use App\Entity\Sde\InvGroup;
use App\Entity\Sde\InvType;
use App\Entity\Sde\MapConstellation;
use App\Entity\Sde\MapRegion;
use App\Entity\Sde\MapSolarSystem;
use App\Entity\User;
use App\Enum\ReprocessingFailure;
use App\Enum\ReprocessingLocation;
use App\Tests\Functional\Api\Industry\SeedsCompressedOres;
use App\Tests\Functional\Api\Industry\SeedsJitaOrderBooksAndCostIndices;
use Doctrine\DBAL\Connection;

trait SeedsMineralPlanScenario
{
    use SeedsCompressedOres;
    use SeedsJitaOrderBooksAndCostIndices;

    private const int ACTIVITY_MANUFACTURING = 1;
    private const int ISHTAR_BLUEPRINT_TYPE_ID = 999_804_001;
    private const int RAM_BLUEPRINT_TYPE_ID = 999_804_002;
    private const int SYNTHETIC_CATEGORY_ID = 999_804_003;
    private const int SYNTHETIC_GROUP_ID = 999_804_004;
    private const int REGION_ID = 999_804_005;
    private const int CONSTELLATION_ID = 999_804_006;

    private const int SIMPLE_ORE_PROCESSING = 60_377;
    private const int COHERENT_ORE_PROCESSING = 60_378;
    private const int ICE_PROCESSING = 18_025;

    private const int COMPRESSED_VELDSPAR = 991_804_001;
    private const int COMPRESSED_PLAGIOCLASE = 991_804_002;
    private const int COMPRESSED_BLUE_ICE = 991_804_003;
    private const int COMPRESSED_BITUMENS = 991_804_004;
    private const int COMPRESSED_PYROXERES = 991_804_005;
    private const int HEAVY_WATER = 991_804_103;
    private const int HYDROCARBONS = 991_804_104;

    private const float TRITANIUM_JITA_PRICE = 5.0;
    private const float TRITANIUM_JITA_BUY_PRICE = 4.0;
    private const float NOCXIUM_JITA_PRICE = 800.0;
    private const float MORPHITE_JITA_PRICE = 18_000.0;
    private const float COMPRESSED_VELDSPAR_JITA_PRICE = 8.0;
    private const float CHEAP_ORE_JITA_PRICE = 0.5;
    private const float TRITANIUM_ADJUSTED_PRICE = 6.0;

    private const int TRITANIUM_REQUIRED = 12_000;
    private const int NOCXIUM_REQUIRED = 600;
    private const int VELDSPAR_LOTS = 55;
    private const int VELDSPAR_LOT_SIZE = 100;
    private const float COMPRESSED_VELDSPAR_VOLUME = 0.05;

    private const float MINERALS_DELIVERED_COST = 540_000.0;
    private const float MINERALS_VOLUME = 132.0;
    private const float ORE_MIX_DELIVERED_COST = 524_000.0;
    private const float ORE_MIX_VOLUME = 287.0;

    private function setUpMineralPlanScenario(): void
    {
        $this->setUpIshtarGroupProject();
        $this->seedMineralsAndOreProcessingSkills();
        $this->seedIshtarBlueprintsAndTheProjectProduct();
        $this->seedJitaAsWorkshop();
        $this->seedCompressedOre(
            self::COMPRESSED_VELDSPAR,
            'Compressed Veldspar',
            self::VELDSPAR_LOT_SIZE,
            self::COMPRESSED_VELDSPAR_VOLUME,
            self::SIMPLE_ORE_PROCESSING,
            [self::TRITANIUM_TYPE_ID => 400],
        );
        $this->em->flush();

        $this->recordEsiRequestsInsteadOfSendingThem();
        $this->seedJitaSellPrices([]);
        $this->seedJitaBuyOrderBooks([
            self::TRITANIUM_TYPE_ID => [['price' => self::TRITANIUM_JITA_BUY_PRICE, 'volume' => 10_000_000]],
        ]);
        $this->seedAdjustedPrices([self::TRITANIUM_TYPE_ID => self::TRITANIUM_ADJUSTED_PRICE]);
    }

    private function seedJitaSellPrices(array $additionalUnitPricesByTypeId): void
    {
        $unitPricesByTypeId = [
            self::TRITANIUM_TYPE_ID => self::TRITANIUM_JITA_PRICE,
            self::NOCXIUM_TYPE_ID => self::NOCXIUM_JITA_PRICE,
            self::MORPHITE_TYPE_ID => self::MORPHITE_JITA_PRICE,
            self::COMPRESSED_VELDSPAR => self::COMPRESSED_VELDSPAR_JITA_PRICE,
        ] + $additionalUnitPricesByTypeId;
        $this->seedJitaSellOrderBooks(array_map(
            static fn (float $unitPrice): array => [['price' => $unitPrice, 'volume' => 10_000_000]],
            $unitPricesByTypeId,
        ));
    }

    private function persistReprocessingProfile(User $user, array $oreProcessingLevels): ReprocessingProfile
    {
        $profile = (new ReprocessingProfile())
            ->setUser($user)
            ->setCharacter($user->getMainCharacter())
            ->setOreProcessingSkillTypeId(self::SIMPLE_ORE_PROCESSING)
            ->setLocation(ReprocessingLocation::NpcStation)
            ->setReprocessingLevel(0)
            ->setReprocessingEfficiencyLevel(0)
            ->setOreProcessingLevel(5)
            ->setOreProcessingLevels($oreProcessingLevels)
            ->setReprocessYield(0.55)
            ->setComputedAt(new \DateTimeImmutable('2026-12-20 10:00:00'));
        $this->em->persist($profile);
        $this->em->flush();

        return $profile;
    }

    private function persistFailedReprocessingProfile(User $user): ReprocessingProfile
    {
        $profile = (new ReprocessingProfile())
            ->setUser($user)
            ->setCharacter($user->getMainCharacter())
            ->setOreProcessingSkillTypeId(self::SIMPLE_ORE_PROCESSING)
            ->setLocation(ReprocessingLocation::NpcStation)
            ->setFailure(ReprocessingFailure::EsiError)
            ->setComputedAt(new \DateTimeImmutable('2026-12-20 10:00:00'));
        $this->em->persist($profile);
        $this->em->flush();

        return $profile;
    }

    private function seedMineralsAndOreProcessingSkills(): void
    {
        $this->seedMineral(self::TRITANIUM_TYPE_ID, 'Tritanium', 0.01);
        $this->seedMineral(self::NOCXIUM_TYPE_ID, 'Nocxium', 0.02);
        $this->seedNonMineralOutput(self::HEAVY_WATER, 'Heavy Water');
        $this->seedNonMineralOutput(self::HYDROCARBONS, 'Hydrocarbons');
        $this->seedOreProcessingSkill(self::SIMPLE_ORE_PROCESSING, 'Simple Ore Processing');
        $this->seedOreProcessingSkill(self::COHERENT_ORE_PROCESSING, 'Coherent Ore Processing');
        $this->seedOreProcessingSkill(self::ICE_PROCESSING, 'Ice Processing');
    }

    private function seedJitaAsWorkshop(): void
    {
        $region = (new MapRegion())->setRegionId(self::REGION_ID)->setRegionName('The Forge');
        $constellation = (new MapConstellation())->setConstellationId(self::CONSTELLATION_ID)->setConstellationName('Kimotoro')->setRegion($region);
        $this->em->persist($region);
        $this->em->persist($constellation);
        $this->em->persist((new MapSolarSystem())->setSolarSystemId(EveConstants::JITA_SOLAR_SYSTEM_ID)->setSolarSystemName('Jita')->setConstellation($constellation)->setRegionId(self::REGION_ID));
        $this->em->persist((new IndustryUserSettings())->setUser($this->owner)->setFavoriteManufacturingSystemId(EveConstants::JITA_SOLAR_SYSTEM_ID));
    }

    private function seedIshtarBlueprintsAndTheProjectProduct(): void
    {
        $category = (new InvCategory())->setCategoryId(self::SYNTHETIC_CATEGORY_ID)->setCategoryName('Ship');
        $group = (new InvGroup())->setGroupId(self::SYNTHETIC_GROUP_ID)->setGroupName('Heavy Assault Cruiser')->setCategory($category);
        $this->em->persist($category);
        $this->em->persist($group);
        foreach ([
            self::ISHTAR_TYPE_ID => ['Ishtar', null],
            self::RAM_STARSHIP_TECH_TYPE_ID => ['R.A.M.- Starship Tech', null],
            self::MORPHITE_TYPE_ID => ['Morphite', 0.1],
        ] as $typeId => [$typeName, $volume]) {
            $this->em->persist((new InvType())->setTypeId($typeId)->setTypeName($typeName)->setGroup($group)->setVolume($volume));
        }
        $this->ishtarBatch->addProduct((new IndustryProjectProduct())
            ->setTypeId(self::ISHTAR_TYPE_ID)
            ->setTypeName('Ishtar')
            ->setMeLevel(4)
            ->setTeLevel(8)
            ->setRuns(self::ISHTAR_RUNS)
            ->setSortOrder(0));
        $this->em->flush();

        $connection = self::getContainer()->get(Connection::class);
        $blueprints = [
            self::ISHTAR_BLUEPRINT_TYPE_ID => [self::ISHTAR_TYPE_ID, 1, [self::RAM_STARSHIP_TECH_TYPE_ID => 155, self::TRITANIUM_TYPE_ID => 5_000]],
            self::RAM_BLUEPRINT_TYPE_ID => [self::RAM_STARSHIP_TECH_TYPE_ID, self::RAM_UNITS_PER_RUN, [self::TRITANIUM_TYPE_ID => 400]],
        ];
        foreach ($blueprints as $blueprintTypeId => [$productTypeId, $unitsPerRun, $materials]) {
            $connection->insert('sde_industry_blueprints', ['type_id' => $blueprintTypeId, 'max_production_limit' => 200]);
            $connection->insert('sde_industry_activities', ['type_id' => $blueprintTypeId, 'activity_id' => self::ACTIVITY_MANUFACTURING, 'time' => 900]);
            $connection->insert('sde_industry_activity_products', [
                'type_id' => $blueprintTypeId,
                'activity_id' => self::ACTIVITY_MANUFACTURING,
                'product_type_id' => $productTypeId,
                'quantity' => $unitsPerRun,
            ]);
            foreach ($materials as $materialTypeId => $baseQuantityPerRun) {
                $connection->insert('sde_industry_activity_materials', [
                    'type_id' => $blueprintTypeId,
                    'activity_id' => self::ACTIVITY_MANUFACTURING,
                    'material_type_id' => $materialTypeId,
                    'quantity' => $baseQuantityPerRun,
                ]);
            }
        }
    }

    private function mineralPlanUri(?string $projectId = null): string
    {
        return '/api/industry/projects/'.($projectId ?? $this->ishtarBatch->getId()->toRfc4122()).'/mineral-plan';
    }
}
