<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220700000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Forecast of solar generation and load of Germany (Energy-Charts) for the day curve';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migrations are written for MariaDB.');

        $this->addSql('CREATE TABLE grid_forecast (id INT AUTO_INCREMENT NOT NULL, timestamp DATETIME NOT NULL, fetched_at DATETIME NOT NULL, solar_mw DOUBLE PRECISION DEFAULT NULL, load_mw DOUBLE PRECISION DEFAULT NULL, UNIQUE INDEX uniq_grid_forecast_timestamp (timestamp), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE grid_forecast');
    }
}
