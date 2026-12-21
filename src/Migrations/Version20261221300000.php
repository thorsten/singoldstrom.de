<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261221300000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep the weather model value next to the satellite correction, per quarter hour and per day (forecast accuracy)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migrations are written for MariaDB.');
        $this->addSql('ALTER TABLE generation_estimate ADD model_kw DOUBLE PRECISION DEFAULT NULL');
        $this->addSql('ALTER TABLE daily_generation ADD model_energy_kwh DOUBLE PRECISION DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE daily_generation DROP model_energy_kwh');
        $this->addSql('ALTER TABLE generation_estimate DROP model_kw');
    }
}
