<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store the structures of a corporation with their fuel expiry and the structure fuel alerts already sent';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE corporation_structures (id UUID NOT NULL, corporation_id BIGINT NOT NULL, structure_id BIGINT NOT NULL, name VARCHAR(255) DEFAULT NULL, type_id INT DEFAULT NULL, system_id INT DEFAULT NULL, state VARCHAR(64) DEFAULT NULL, fuel_expires_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, offline_service_names JSON NOT NULL, synced_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_A25213AE2534008B ON corporation_structures (structure_id)');
        $this->addSql('CREATE INDEX idx_corporation_structures_corporation ON corporation_structures (corporation_id)');
        $this->addSql('CREATE TABLE structure_fuel_alerts (id UUID NOT NULL, structure_id BIGINT NOT NULL, stage VARCHAR(16) NOT NULL, fuel_expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, sent_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, user_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_50450861A76ED395 ON structure_fuel_alerts (user_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_structure_fuel_alert_user_structure_stage ON structure_fuel_alerts (user_id, structure_id, stage)');
        $this->addSql('ALTER TABLE structure_fuel_alerts ADD CONSTRAINT FK_50450861A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE structure_fuel_alerts DROP CONSTRAINT FK_50450861A76ED395');
        $this->addSql('DROP TABLE structure_fuel_alerts');
        $this->addSql('DROP TABLE corporation_structures');
    }
}
