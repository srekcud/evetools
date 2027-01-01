<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Remember the in-game structure notifications already relayed to each user';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE structure_notification_receipts (id UUID NOT NULL, notification_id BIGINT NOT NULL, received_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, user_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_7C654739A76ED395 ON structure_notification_receipts (user_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_structure_notification_receipt_user_notification ON structure_notification_receipts (user_id, notification_id)');
        $this->addSql('ALTER TABLE structure_notification_receipts ADD CONSTRAINT FK_7C654739A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE structure_notification_receipts');
    }
}
