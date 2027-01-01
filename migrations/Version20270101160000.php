<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store fleet doctrines and their EFT fits, and mark the characters whose every trained skill was synchronised';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE fleet_doctrines (id UUID NOT NULL, name VARCHAR(80) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, owner_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_C0AC2B6B7E3C61F9 ON fleet_doctrines (owner_id)');
        $this->addSql('CREATE TABLE fleet_doctrine_fits (id UUID NOT NULL, name TEXT NOT NULL, eft TEXT NOT NULL, hull_type_id INT NOT NULL, hull_name VARCHAR(255) NOT NULL, entries JSON NOT NULL, unresolved_names JSON NOT NULL, doctrine_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_BF88314B164640F ON fleet_doctrine_fits (doctrine_id)');
        $this->addSql('ALTER TABLE fleet_doctrines ADD CONSTRAINT FK_C0AC2B6B7E3C61F9 FOREIGN KEY (owner_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE fleet_doctrine_fits ADD CONSTRAINT FK_BF88314B164640F FOREIGN KEY (doctrine_id) REFERENCES fleet_doctrines (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE characters ADD all_skills_synced_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE characters DROP all_skills_synced_at');
        $this->addSql('DROP TABLE fleet_doctrine_fits');
        $this->addSql('DROP TABLE fleet_doctrines');
    }
}
