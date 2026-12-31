<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Let a user choose the stations that count as personal stock';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE industry_user_settings ADD personal_stock_location_ids JSON DEFAULT '[]' NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE industry_user_settings DROP personal_stock_location_ids');
    }
}
