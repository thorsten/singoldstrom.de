<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261219500000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Share of electric cars per municipality (KBA)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migrations are written for MariaDB.');

        $this->addSql('CREATE TABLE ev_share (id INT AUTO_INCREMENT NOT NULL, ags VARCHAR(8) NOT NULL, period DATE NOT NULL, municipality VARCHAR(100) NOT NULL, share_percent DOUBLE PRECISION NOT NULL, fetched_at DATETIME NOT NULL, UNIQUE INDEX uniq_ev_share_ags_period (ags, period), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE ev_share');
    }
}
