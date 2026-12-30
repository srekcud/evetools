<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230173000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Remember the plan stations of a project already notified as holding no project container';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE industry_project_container_alerts (id UUID NOT NULL, location_id BIGINT NOT NULL, notified_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, project_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_F40BA1E0166D1F9C ON industry_project_container_alerts (project_id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_F40BA1E0166D1F9C64D218E ON industry_project_container_alerts (project_id, location_id)');
        $this->addSql('ALTER TABLE industry_project_container_alerts ADD CONSTRAINT FK_F40BA1E0166D1F9C FOREIGN KEY (project_id) REFERENCES industry_projects (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE industry_project_container_alerts');
    }
}
