<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261219600000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Daily PV figures for records, CO2 and downloads';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migrations are written for MariaDB.');

        $this->addSql('CREATE TABLE daily_generation (id INT AUTO_INCREMENT NOT NULL, day DATE NOT NULL, energy_kwh DOUBLE PRECISION NOT NULL, peak_kw DOUBLE PRECISION NOT NULL, peak_at DATETIME DEFAULT NULL, green_minutes INT NOT NULL, green_from DATETIME DEFAULT NULL, green_to DATETIME DEFAULT NULL, corrected TINYINT(1) NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX uniq_daily_generation_day (day), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE daily_generation');
    }
}
