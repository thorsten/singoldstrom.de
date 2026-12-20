<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'German power mix from Energy-Charts';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migrations are written for MariaDB.');

        $this->addSql('CREATE TABLE grid_mix (id INT AUTO_INCREMENT NOT NULL, mix JSON NOT NULL, load_mw DOUBLE PRECISION DEFAULT NULL, timestamp DATETIME NOT NULL, fetched_at DATETIME NOT NULL, UNIQUE INDEX uniq_grid_mix_timestamp (timestamp), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE grid_mix');
    }
}
