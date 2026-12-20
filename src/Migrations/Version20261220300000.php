<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220300000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Discharge of the river gauges for the hydropower estimate';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migrations are written for MariaDB.');

        $this->addSql('CREATE TABLE river_flow (id INT AUTO_INCREMENT NOT NULL, gauge VARCHAR(32) NOT NULL, measured_at DATETIME NOT NULL, flow_m3s DOUBLE PRECISION NOT NULL, UNIQUE INDEX uniq_river_flow_gauge_measured_at (gauge, measured_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE river_flow');
    }
}
