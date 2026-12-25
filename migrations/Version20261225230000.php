<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add a functional index on the normalised item name of cached_assets';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("CREATE INDEX idx_cached_assets_corporation_item_name_key ON cached_assets ((LOWER(BTRIM(item_name, E' \\t\\n\\r\\x0B'))))");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_cached_assets_corporation_item_name_key');
    }
}
