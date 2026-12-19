<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261219800000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Plant map: operator type and name, storage coordinates, hydropower units';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migrations are written for MariaDB.');

        $this->addSql('ALTER TABLE pv_unit ADD operator_organisation TINYINT(1) DEFAULT 0 NOT NULL, ADD operator_name VARCHAR(200) DEFAULT NULL');
        $this->addSql('ALTER TABLE storage_unit ADD latitude DOUBLE PRECISION DEFAULT NULL, ADD longitude DOUBLE PRECISION DEFAULT NULL, ADD operator_organisation TINYINT(1) DEFAULT 0 NOT NULL, ADD operator_name VARCHAR(200) DEFAULT NULL');
        $this->addSql('CREATE TABLE hydro_unit (id INT AUTO_INCREMENT NOT NULL, mastr_number VARCHAR(20) NOT NULL, gross_kw DOUBLE PRECISION NOT NULL, net_kw DOUBLE PRECISION NOT NULL, commissioned_at DATE DEFAULT NULL, decommissioned_at DATE DEFAULT NULL, status VARCHAR(32) NOT NULL, postal_code VARCHAR(10) NOT NULL, city VARCHAR(100) NOT NULL, latitude DOUBLE PRECISION DEFAULT NULL, longitude DOUBLE PRECISION DEFAULT NULL, operator_organisation TINYINT(1) DEFAULT 0 NOT NULL, operator_name VARCHAR(200) DEFAULT NULL, imported_at DATETIME NOT NULL, UNIQUE INDEX uniq_hydro_unit_mastr_number (mastr_number), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE hydro_unit');
        $this->addSql('ALTER TABLE storage_unit DROP latitude, DROP longitude, DROP operator_organisation, DROP operator_name');
        $this->addSql('ALTER TABLE pv_unit DROP operator_organisation, DROP operator_name');
    }
}
