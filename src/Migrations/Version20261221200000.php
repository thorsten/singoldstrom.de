<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261221200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Hourly usage of the charging stations (condensed from the status history) and ad hoc tariffs per charge point';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migrations are written for MariaDB.');
        $this->addSql('CREATE TABLE charging_usage_hour (id INT AUTO_INCREMENT NOT NULL, station_external_id VARCHAR(64) NOT NULL, usage_date DATE NOT NULL, hour_of_day SMALLINT NOT NULL, available_seconds INT NOT NULL, occupied_seconds INT NOT NULL, out_of_service_seconds INT NOT NULL, INDEX idx_charging_usage_hour_day (usage_date), UNIQUE INDEX uniq_charging_usage_hour (station_external_id, usage_date, hour_of_day), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE charge_point_tariff (id INT AUTO_INCREMENT NOT NULL, evse_id VARCHAR(64) NOT NULL, energy_price DOUBLE PRECISION NOT NULL, vat_percent DOUBLE PRECISION DEFAULT NULL, tax_included TINYINT NOT NULL, time_fee TINYINT NOT NULL, updated_at DATETIME NOT NULL, fetched_at DATETIME NOT NULL, UNIQUE INDEX uniq_charge_point_tariff_evse (evse_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE charge_point_tariff');
        $this->addSql('DROP TABLE charging_usage_hour');
    }
}
