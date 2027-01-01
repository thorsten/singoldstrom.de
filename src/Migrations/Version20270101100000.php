<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Bridge until the next import applies app.mastr.excluded_operators: units of operators whose company name contains
 * names of persons lose operator type and name right away. The rows are found by the SHA-256 of the stored name, so
 * no name is written down here either.
 */
final class Version20270101100000 extends AbstractMigration
{
    private const array TABLES = ['pv_unit', 'storage_unit', 'hydro_unit', 'generation_unit'];

    private const array NAME_HASHES = [
        '0a9390cfb24ce177e651a15ca9a7ddbf4249a5d883a6547eb60f4c56f1aacd4a',
        '803180f632eb1bf37992d7394ffce115a1fa2ec9f939f3a6c70e5c14ba4ed658',
        '92e7a1415b108a19bd42bdd9a5b9e4ae4836ccc852258ef798ee3cb98b2b271e',
        'ef6516e280553ab84d2c3e8d002bcac19272a41c04d5dd1010d44fc582718fb4',
    ];

    public function getDescription(): string
    {
        return 'Drop the stored operator name of excluded operators (company names that contain names of persons)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migrations are written for MariaDB.');
        $hashes = implode(', ', array_map(static fn(string $hash): string => "'" . $hash . "'", self::NAME_HASHES));
        foreach (self::TABLES as $table) {
            $this->addSql(sprintf(
                'UPDATE %s SET operator_organisation = 0, operator_name = NULL WHERE SHA2(operator_name, 256) IN (%s)',
                $table,
                $hashes,
            ));
        }
    }

    public function down(Schema $schema): void
    {
        // The names are gone on purpose; the next import restores whatever the config allows
    }
}
