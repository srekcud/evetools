<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228160102 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the indexes of the queries on growing tables and drop the unused or redundant ones';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX IDX_5B674B11126F525E ON cached_assets (item_id)');
        $this->addSql('DROP INDEX idx_cached_structure_id');
        $this->addSql('CREATE INDEX IDX_CD416401136BE759BAD16AEAA9E377A ON cached_wallet_journal_entries (character_id, ref_type, date)');
        $this->addSql('CREATE INDEX IDX_919DA7D31136BE75C54C8C93AA9E377A ON cached_wallet_transactions (character_id, type_id, date)');
        $this->addSql('CREATE INDEX IDX_347FFEDAA0FF8E0 ON corporation_wallet_donations (attributed_character_id)');
        $this->addSql('CREATE INDEX IDX_42BE14D71136BE75AA9E377A ON mining_entries (character_id, date)');
        $this->addSql('DROP INDEX idx_1a61ceb198260155c54c8c93');
        $this->addSql('DROP INDEX idx_1a61ceb1b81c492a');
        $this->addSql('DROP INDEX idx_e514d6002534008bc54c8c93');
        $this->addSql('DROP INDEX idx_859935f2534008bc54c8c93');
        $this->addSql('CREATE INDEX IDX_859935F2534008BAA9E377A ON structure_traded_volumes (structure_id, date)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IDX_5B674B11126F525E');
        $this->addSql('CREATE INDEX idx_cached_structure_id ON cached_structure (structure_id)');
        $this->addSql('DROP INDEX IDX_CD416401136BE759BAD16AEAA9E377A');
        $this->addSql('DROP INDEX IDX_919DA7D31136BE75C54C8C93AA9E377A');
        $this->addSql('DROP INDEX IDX_347FFEDAA0FF8E0');
        $this->addSql('DROP INDEX IDX_42BE14D71136BE75AA9E377A');
        $this->addSql('CREATE INDEX idx_1a61ceb198260155c54c8c93 ON public_contract_listings (region_id, type_id)');
        $this->addSql('CREATE INDEX idx_1a61ceb1b81c492a ON public_contract_listings (last_seen_at)');
        $this->addSql('CREATE INDEX idx_e514d6002534008bc54c8c93 ON structure_market_snapshots (structure_id, type_id)');
        $this->addSql('DROP INDEX IDX_859935F2534008BAA9E377A');
        $this->addSql('CREATE INDEX idx_859935f2534008bc54c8c93 ON structure_traded_volumes (structure_id, type_id)');
    }
}
