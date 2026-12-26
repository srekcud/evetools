<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the typed efficiencies ignored to industry_project_products';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE industry_project_products ADD ignored_me_level INT DEFAULT NULL');
        $this->addSql('ALTER TABLE industry_project_products ADD ignored_te_level INT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE industry_project_products DROP ignored_me_level');
        $this->addSql('ALTER TABLE industry_project_products DROP ignored_te_level');
    }
}
