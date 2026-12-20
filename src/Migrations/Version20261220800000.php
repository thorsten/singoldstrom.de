<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220800000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Sums of installed PV capacity per area for the comparison "kWp per inhabitant"';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migrations are written for MariaDB.');

        $this->addSql('CREATE TABLE comparison_capacity (id INT AUTO_INCREMENT NOT NULL, area_key VARCHAR(8) NOT NULL, kwp DOUBLE PRECISION NOT NULL, units INT NOT NULL, imported_at DATETIME NOT NULL, UNIQUE INDEX uniq_comparison_capacity_area_key (area_key), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE comparison_capacity');
    }
}
