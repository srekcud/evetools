<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the mineral plan choice to industry_projects and the ore processing levels to user_reprocessing_profiles';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE industry_projects ADD mineral_plan VARCHAR(20) DEFAULT NULL');
        $this->addSql('ALTER TABLE user_reprocessing_profiles ADD ore_processing_levels JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE industry_projects DROP mineral_plan');
        $this->addSql('ALTER TABLE user_reprocessing_profiles DROP ore_processing_levels');
    }
}
