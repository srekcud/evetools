<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102020000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store the schematic 2D position of each solar system for the Intel map';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sde_map_solar_systems ADD x2d DOUBLE PRECISION DEFAULT NULL');
        $this->addSql('ALTER TABLE sde_map_solar_systems ADD y2d DOUBLE PRECISION DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sde_map_solar_systems DROP x2d');
        $this->addSql('ALTER TABLE sde_map_solar_systems DROP y2d');
    }
}
