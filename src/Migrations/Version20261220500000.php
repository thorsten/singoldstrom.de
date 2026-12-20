<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220500000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Remove the discharge values fetched from hnd.bayern.de and the records of those fetches';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migrations are written for MariaDB.');

        // The HND pages may only be used privately (§ 53 UrhG): nothing fetched from them stays in the database
        $this->addSql('DELETE FROM river_flow');
        $this->addSql("DELETE FROM import_run WHERE type = 'hydro'");
    }

    public function down(Schema $schema): void
    {
        // The deleted values cannot be restored and must not be fetched again
    }
}
