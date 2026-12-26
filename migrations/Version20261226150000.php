<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the inventor of the plan to industry_projects';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE industry_projects ADD invention_inventor_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE industry_projects ADD CONSTRAINT FK_7CCBA921D2D8D15C FOREIGN KEY (invention_inventor_id) REFERENCES characters (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_7CCBA921D2D8D15C ON industry_projects (invention_inventor_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE industry_projects DROP CONSTRAINT FK_7CCBA921D2D8D15C');
        $this->addSql('DROP INDEX IDX_7CCBA921D2D8D15C');
        $this->addSql('ALTER TABLE industry_projects DROP invention_inventor_id');
    }
}
