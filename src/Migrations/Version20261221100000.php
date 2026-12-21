<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261221100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Live status of public charge points (MobiData BW) and its history';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migrations are written for MariaDB.');
        $this->addSql('CREATE TABLE charge_point_live (id INT AUTO_INCREMENT NOT NULL, source VARCHAR(64) NOT NULL, location_id VARCHAR(64) NOT NULL, operator VARCHAR(255) NOT NULL, street VARCHAR(255) NOT NULL, latitude DOUBLE PRECISION NOT NULL, longitude DOUBLE PRECISION NOT NULL, max_power_kw DOUBLE PRECISION DEFAULT NULL, status VARCHAR(16) NOT NULL, status_since DATETIME DEFAULT NULL, station_external_id VARCHAR(64) DEFAULT NULL, evse_id VARCHAR(64) NOT NULL, fetched_at DATETIME NOT NULL, UNIQUE INDEX uniq_charge_point_live_evse (evse_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE charge_point_status_change (id INT AUTO_INCREMENT NOT NULL, evse_id VARCHAR(64) NOT NULL, status VARCHAR(16) NOT NULL, changed_at DATETIME NOT NULL, INDEX idx_charge_point_status_change_evse (evse_id, changed_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE charge_point_status_change');
        $this->addSql('DROP TABLE charge_point_live');
    }
}
