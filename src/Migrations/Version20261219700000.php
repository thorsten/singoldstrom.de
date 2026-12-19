<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261219700000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Hourly air temperature for the heat pump weather';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migrations are written for MariaDB.');

        $this->addSql('CREATE TABLE weather_hour (id INT AUTO_INCREMENT NOT NULL, hour DATETIME NOT NULL, temperature_c DOUBLE PRECISION NOT NULL, source VARCHAR(8) NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX uniq_weather_hour_hour (hour), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE weather_hour');
    }
}
