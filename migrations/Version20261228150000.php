<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the launchpad refill settings of the PI Supply tab to users';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users ADD planetary_supply_days DOUBLE PRECISION DEFAULT 4 NOT NULL');
        $this->addSql('ALTER TABLE users ADD planetary_supply_rounding_step SMALLINT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE users ADD planetary_supply_optimized BOOLEAN DEFAULT false NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users DROP planetary_supply_days');
        $this->addSql('ALTER TABLE users DROP planetary_supply_rounding_step');
        $this->addSql('ALTER TABLE users DROP planetary_supply_optimized');
    }
}
