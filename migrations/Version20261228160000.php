<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the plan computation state to industry projects';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE industry_projects ADD plan_status VARCHAR(20) DEFAULT \'ready\' NOT NULL');
        $this->addSql('ALTER TABLE industry_projects ADD plan_error TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE industry_projects ADD pending_plan JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE industry_projects DROP plan_status');
        $this->addSql('ALTER TABLE industry_projects DROP plan_error');
        $this->addSql('ALTER TABLE industry_projects DROP pending_plan');
    }
}
