<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102030000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store the per-user opt-in to share the flying verdicts of the characters with the corporation';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users ADD share_skills_with_corporation BOOLEAN DEFAULT false NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users DROP share_skills_with_corporation');
    }
}
