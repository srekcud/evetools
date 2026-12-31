<?php

declare(strict_types=1);

namespace App\Tests\Integration\Entity;

use App\Entity\IndustryUserSettings;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('issue-2198')]
final class IndustryUserSettingsPersonalStockStationsTest extends IntegrationTestCase
{
    private const int JITA_STATION_ID = 60_003_760;
    private const int STRUCTURE_ID_BEYOND_INT4 = 1_030_000_000_123;

    public function testTheStationsSurviveAReloadInTheirOrderWithIdsBeyondInt4(): void
    {
        $settings = (new IndustryUserSettings())
            ->setUser($this->createUser())
            ->setPersonalStockLocationIds([self::STRUCTURE_ID_BEYOND_INT4, self::JITA_STATION_ID]);
        $this->em->persist($settings);
        $this->flushAndClear();

        $reloaded = $this->em->getRepository(IndustryUserSettings::class)->findOneBy([]);

        self::assertSame([self::STRUCTURE_ID_BEYOND_INT4, self::JITA_STATION_ID], $reloaded->getPersonalStockLocationIds());
    }

    public function testANewSettingsRowHasNoStationAndTheColumnIsNonNullJsonDefaultingToAnEmptyList(): void
    {
        $this->em->persist((new IndustryUserSettings())->setUser($this->createUser()));
        $this->flushAndClear();

        $column = $this->em->getConnection()->fetchAssociative(
            "SELECT data_type, is_nullable, column_default FROM information_schema.columns WHERE table_name = 'industry_user_settings' AND column_name = 'personal_stock_location_ids'",
        );

        self::assertIsArray($column);
        self::assertSame([], $this->em->getRepository(IndustryUserSettings::class)->findOneBy([])->getPersonalStockLocationIds());
        self::assertSame(['json', 'NO', "'[]'::json"], [$column['data_type'], $column['is_nullable'], $column['column_default']]);
    }
}
