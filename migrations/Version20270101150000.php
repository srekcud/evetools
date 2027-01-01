<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep a daily history of the cost indices of the systems of the production structures';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE system_cost_index_readings (id UUID NOT NULL, solar_system_id INT NOT NULL, activity VARCHAR(40) NOT NULL, read_on DATE NOT NULL, cost_index DOUBLE PRECISION NOT NULL, alerted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_2001D361813BEC86 ON system_cost_index_readings (read_on)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_2001D361E5C8C6D3AC74095A813BEC86 ON system_cost_index_readings (solar_system_id, activity, read_on)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE system_cost_index_readings');
    }
}
