<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102040000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store the raw material safety margin: account default, project override and the margin quantity of each raw material line';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE industry_user_settings ADD raw_material_safety_margin_percent INT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE industry_projects ADD raw_material_safety_margin_percent INT DEFAULT NULL');
        $this->addSql('ALTER TABLE industry_project_bom_lines ADD safety_margin_quantity INT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE industry_user_settings DROP raw_material_safety_margin_percent');
        $this->addSql('ALTER TABLE industry_projects DROP raw_material_safety_margin_percent');
        $this->addSql('ALTER TABLE industry_project_bom_lines DROP safety_margin_quantity');
    }
}
