<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Record when the industry jobs of each character were last read from ESI';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE characters ADD industry_jobs_synced_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE characters DROP industry_jobs_synced_at');
    }
}
