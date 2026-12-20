<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220400000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Generation units: main fuel and municipal operator';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migrations are written for MariaDB.');

        $this->addSql('ALTER TABLE generation_unit ADD fuel VARCHAR(64) DEFAULT NULL, ADD municipal TINYINT(1) DEFAULT 0 NOT NULL, ADD municipal_name VARCHAR(120) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE generation_unit DROP fuel, DROP municipal, DROP municipal_name');
    }
}
