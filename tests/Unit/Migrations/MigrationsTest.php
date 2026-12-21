<?php

declare(strict_types=1);

namespace App\Tests\Unit\Migrations;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The test database is built from the mapping, so a lost migration would go unnoticed there.
 * Each schema change that already shipped must stay in exactly one migration.
 */
final class MigrationsTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function statements(): iterable
    {
        yield 'traffic light' => ['ALTER TABLE grid_signal ADD traffic_light'];
        yield 'unit changes' => ['ALTER TABLE import_run ADD changes JSON DEFAULT NULL'];
        yield 'municipal units' => ['ALTER TABLE pv_unit ADD municipal'];
        yield 'ev share' => ['CREATE TABLE ev_share'];
        yield 'daily generation' => ['CREATE TABLE daily_generation'];
        yield 'weather hour' => ['CREATE TABLE weather_hour'];
        yield 'hydro unit' => ['CREATE TABLE hydro_unit'];
        yield 'operator type' => ['ALTER TABLE pv_unit ADD operator_organisation'];
        yield 'storage coordinates' => ['ALTER TABLE storage_unit ADD latitude'];
        yield 'grid mix' => ['CREATE TABLE grid_mix'];
        yield 'generation unit' => ['CREATE TABLE generation_unit'];
        yield 'river flow' => ['CREATE TABLE river_flow'];
        yield 'generation unit fuel' => ['ALTER TABLE generation_unit ADD fuel'];
        yield 'grid forecast' => ['CREATE TABLE grid_forecast'];
        yield 'comparison capacity' => ['CREATE TABLE comparison_capacity'];
        yield 'charge point live' => ['CREATE TABLE charge_point_live'];
        yield 'charge point status change' => ['CREATE TABLE charge_point_status_change'];
        yield 'charging usage hour' => ['CREATE TABLE charging_usage_hour'];
        yield 'charge point tariff' => ['CREATE TABLE charge_point_tariff'];
        yield 'model value of an estimate' => ['ALTER TABLE generation_estimate ADD model_kw'];
        yield 'model energy of a day' => ['ALTER TABLE daily_generation ADD model_energy_kwh'];
    }

    #[DataProvider('statements')]
    public function testStatementLivesInExactlyOneMigration(string $statement): void
    {
        $files = glob(__DIR__ . '/../../../src/Migrations/Version*.php');
        static::assertIsArray($files);
        $matches = array_filter($files, static fn(string $file): bool => str_contains(
            (string) file_get_contents($file),
            $statement,
        ));

        static::assertCount(1, $matches, $statement);
    }
}
