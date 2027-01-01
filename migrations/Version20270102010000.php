<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102010000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the corporation structure timer board (reinforcement exits read from notifications or entered by hand)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE structure_timers (id UUID NOT NULL, corporation_id BIGINT NOT NULL, structure_id BIGINT DEFAULT NULL, structure_type_id INT DEFAULT NULL, solar_system_id INT DEFAULT NULL, structure_name VARCHAR(120) DEFAULT NULL, kind VARCHAR(16) NOT NULL, source VARCHAR(16) NOT NULL, exit_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, notification_id BIGINT DEFAULT NULL, note VARCHAR(255) DEFAULT NULL, reminder_sent_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, created_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_FFBF0185B03A8386 ON structure_timers (created_by_id)');
        $this->addSql('CREATE INDEX idx_structure_timer_corporation_exit ON structure_timers (corporation_id, exit_at)');
        $this->addSql('ALTER TABLE structure_timers ADD CONSTRAINT FK_FFBF0185B03A8386 FOREIGN KEY (created_by_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE structure_timers');
    }
}
