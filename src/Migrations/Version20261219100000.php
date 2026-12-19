<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261219100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Market value of the solar power per day';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migrations are written for MariaDB.');

        $this->addSql('CREATE TABLE market_day (id INT AUTO_INCREMENT NOT NULL, energy_kwh DOUBLE PRECISION NOT NULL, value_eur DOUBLE PRECISION NOT NULL, negative_quarter_hours INT NOT NULL, negative_energy_kwh DOUBLE PRECISION NOT NULL, priced_share DOUBLE PRECISION NOT NULL, date DATE NOT NULL, computed_at DATETIME NOT NULL, UNIQUE INDEX uniq_market_day_date (date), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE market_day');
    }
}
