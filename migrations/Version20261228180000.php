<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the max job duration (days) to the industry user settings';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE industry_user_settings ADD max_job_duration_days DOUBLE PRECISION DEFAULT 2 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE industry_user_settings DROP max_job_duration_days');
    }
}
