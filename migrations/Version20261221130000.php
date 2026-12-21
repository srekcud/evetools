<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261221130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the app-opening data refresh policy and the moment of its last run to the users';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE users ADD startup_refresh_policy VARCHAR(16) DEFAULT 'never' NOT NULL");
        $this->addSql('ALTER TABLE users ADD startup_refresh_last_run_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users DROP startup_refresh_policy');
        $this->addSql('ALTER TABLE users DROP startup_refresh_last_run_at');
    }
}
