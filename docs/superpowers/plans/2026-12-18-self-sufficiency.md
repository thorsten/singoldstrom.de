# Eigenversorgungsquote – Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Estimate the city's electricity consumption per quarter hour from the annual figures of the
Energienutzungsplan and the BDEW 2025 load profiles, and show the share covered by the PV estimate in the hero,
in a KPI tile and on `/ueber`.

**Architecture:** A one-off console command converts the BDEW Excel file into a checked-in JSON file
(`config/load-profiles/bdew-2025.json`). A pure `ConsumptionEstimator` (namespace `App\Consumption`) turns
(timestamp → kW) using that JSON, a Bavarian holiday calendar and the sector figures from the config.
`ConsumptionProvider` (namespace `App\Api`) combines it with the stored PV estimates for `/api/summary`;
`MetaProvider` exposes source and assumptions. The React hero, KPI row, `/ueber` and footer render the result.

**Tech Stack:** PHP 8.5, Symfony 8 (console attributes, `#[Autowire]`), PHPUnit 13, Mago; React 19, TypeScript
strict, Vitest, Testing Library.

**Spec:** `docs/superpowers/specs/2026-12-18-self-sufficiency-design.md`

## Global Constraints

- UI and docs German; code, identifiers and commits English (Conventional Commits, scopes from `CLAUDE.md`, e.g.
  `feat(estimation)`, `feat(ui)`, `feat(api)`).
- No new Composer or npm dependency. Excel is read with `ZipArchive` + `SimpleXML` (dev-time command only).
- Profile values: kWh per quarter hour, normalised to 1,000,000 kWh/a. H25 with dynamisation, G25 without.
- Dynamisation: `x = x0 * (-3.92e-10 t^4 + 3.20e-7 t^3 - 7.02e-5 t^2 + 2.10e-3 t + 1.24)`, `t` = day of year (1 … 365/366).
- Sector figures (MWh/a): households 17,300; commercial 56,800; municipal 2,400; `commercial_band_share` 0.5.
- Day types: `SA` = Saturday, and 24.12./31.12. unless Sunday; `FT` = Sunday and Bavarian public holidays
  (incl. Mariä Himmelfahrt); `WT` = everything else.
- Time convention: an estimate at UTC timestamp `T` covers `(T−15 min, T]`; the profile slot is taken from the
  local time (Europe/Berlin) of `T − 15 min`.
- Normalise each profile per calendar year so that the year sums to the configured annual consumption.
- Shares are not capped at 100 %.
- Backend coverage ≥ 80 %, frontend coverage ≥ 80 %; before each commit: `vendor/bin/mago lint`,
  `vendor/bin/mago format`, `vendor/bin/mago analyze`; frontend `npx tsc --noEmit`, no `any`.
- The Excel file stays in `var/slp/` (git-ignored) and is never committed.

## Review Focus

1. **DST days** (29.03.2026, 25.10.2026): `kw()` must return a value for every quarter hour, slot index always
   0–95, no exception on the repeated hour → test in Task 3.
2. **Year boundary:** the estimate at 01.01. 00:00 local covers 31.12. 23:45–24:00 of the previous year and must
   use that year's normalisation and day type → test in Task 3.
3. **Night / no PV:** `shareNow` is `0.0` (not `null`) when PV is 0; the hero then shows the day share instead →
   tests in Task 4 and Task 5.
4. **Fresh install without estimates:** `/api/summary` must still answer 200 with `shareNow`/`shareToday` `null`;
   the hero hides the line → tests in Task 4 and Task 5.
5. **Broken or missing profile JSON:** the committed file must contain 12 months × 3 day types × 96 values for
   H25 and G25, otherwise the summary endpoint would fail in production → test in Task 3.

---

### Task 1: Day types and Bavarian holidays

**Files:**
- Create: `src/Consumption/DayType.php`
- Create: `src/Consumption/DayTypeResolver.php`
- Test: `tests/Unit/Consumption/DayTypeResolverTest.php`

**Interfaces:**
- Produces: `enum DayType: string { case Saturday = 'SA'; case Holiday = 'FT'; case Workday = 'WT'; }`
- Produces: `DayTypeResolver::resolve(DateTimeImmutable $localDate): DayType` (only Y-m-d of the argument counts),
  `DayTypeResolver::easterSunday(int $year): DateTimeImmutable`

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Consumption;

use App\Consumption\DayType;
use App\Consumption\DayTypeResolver;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DayTypeResolverTest extends TestCase
{
    public function testEasterSunday(): void
    {
        static::assertSame('2026-04-05', DayTypeResolver::easterSunday(2026)->format('Y-m-d'));
        static::assertSame('2027-03-28', DayTypeResolver::easterSunday(2027)->format('Y-m-d'));
        static::assertSame('2025-04-20', DayTypeResolver::easterSunday(2025)->format('Y-m-d'));
    }

    /**
     * @return iterable<string, array{string, DayType}>
     */
    public static function days(): iterable
    {
        yield 'normal workday' => ['2026-12-17', DayType::Workday];
        yield 'normal saturday' => ['2026-12-19', DayType::Saturday];
        yield 'sunday' => ['2026-12-20', DayType::Holiday];
        yield 'new year' => ['2026-01-01', DayType::Holiday];
        yield 'epiphany' => ['2026-01-06', DayType::Holiday];
        yield 'good friday' => ['2026-04-03', DayType::Holiday];
        yield 'easter monday' => ['2026-04-06', DayType::Holiday];
        yield 'labour day' => ['2026-05-01', DayType::Holiday];
        yield 'ascension' => ['2026-05-14', DayType::Holiday];
        yield 'whit monday' => ['2026-05-25', DayType::Holiday];
        yield 'corpus christi' => ['2026-06-04', DayType::Holiday];
        yield 'assumption' => ['2026-08-15', DayType::Holiday];
        yield 'german unity' => ['2026-10-03', DayType::Holiday];
        yield 'all saints' => ['2026-11-01', DayType::Holiday];
        yield 'christmas' => ['2026-12-25', DayType::Holiday];
        yield 'boxing day' => ['2026-12-26', DayType::Holiday];
        yield 'christmas eve on a thursday' => ['2026-12-24', DayType::Saturday];
        yield 'new years eve on a thursday' => ['2026-12-31', DayType::Saturday];
        yield 'christmas eve on a sunday' => ['2023-12-24', DayType::Holiday];
        yield 'corpus christi 2027' => ['2027-05-27', DayType::Holiday];
    }

    #[DataProvider('days')]
    public function testResolve(string $date, DayType $expected): void
    {
        static::assertSame($expected, new DayTypeResolver()->resolve(new DateTimeImmutable($date . ' 13:00')));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `DATABASE_URL="sqlite:///%kernel.project_dir%/var/test.db" vendor/bin/phpunit tests/Unit/Consumption/DayTypeResolverTest.php`
Expected: FAIL with `Class "App\Consumption\DayTypeResolver" not found`

- [ ] **Step 3: Write minimal implementation**

`src/Consumption/DayType.php`:

```php
<?php

declare(strict_types=1);

namespace App\Consumption;

/**
 * Day types of the BDEW standard load profiles (column labels in the Excel file).
 */
enum DayType: string
{
    case Saturday = 'SA';
    case Holiday = 'FT';
    case Workday = 'WT';
}
```

`src/Consumption/DayTypeResolver.php`:

```php
<?php

declare(strict_types=1);

namespace App\Consumption;

use DateTimeImmutable;

/**
 * Maps a local calendar day to the BDEW day type. Sundays and public holidays in Bavaria (Schwabmünchen, so
 * including Mariä Himmelfahrt) count as FT; Saturdays and 24.12./31.12. (unless Sunday) as SA.
 */
final class DayTypeResolver
{
    /** @var array<int, array<string, true>> year => set of Y-m-d */
    private array $holidays = [];

    public function resolve(DateTimeImmutable $localDate): DayType
    {
        $day = $localDate->format('Y-m-d');
        if ('7' === $localDate->format('N') || isset($this->holidaysOf((int) $localDate->format('Y'))[$day])) {
            return DayType::Holiday;
        }
        if ('6' === $localDate->format('N') || in_array($localDate->format('m-d'), ['12-24', '12-31'], true)) {
            return DayType::Saturday;
        }

        return DayType::Workday;
    }

    /** Gregorian Easter Sunday (anonymous Gregorian algorithm, no ext-calendar needed). */
    public static function easterSunday(int $year): DateTimeImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv(($b - $f) + 1, 3);
        $h = ((19 * $a) + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + (2 * $e) + (2 * $i) - $h - $k) % 7;
        $m = intdiv($a + (11 * $h) + (22 * $l), 451);
        $month = intdiv(($h + $l) - (7 * $m) + 114, 31);
        $day = ((($h + $l) - (7 * $m) + 114) % 31) + 1;

        return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day));
    }

    /**
     * @return array<string, true>
     */
    private function holidaysOf(int $year): array
    {
        if (isset($this->holidays[$year])) {
            return $this->holidays[$year];
        }

        $easter = self::easterSunday($year);
        $days = [
            sprintf('%04d-01-01', $year),
            sprintf('%04d-01-06', $year),
            $easter->modify('-2 days')->format('Y-m-d'),
            $easter->modify('+1 day')->format('Y-m-d'),
            sprintf('%04d-05-01', $year),
            $easter->modify('+39 days')->format('Y-m-d'),
            $easter->modify('+50 days')->format('Y-m-d'),
            $easter->modify('+60 days')->format('Y-m-d'),
            sprintf('%04d-08-15', $year),
            sprintf('%04d-10-03', $year),
            sprintf('%04d-11-01', $year),
            sprintf('%04d-12-25', $year),
            sprintf('%04d-12-26', $year),
        ];

        return $this->holidays[$year] = array_fill_keys($days, true);
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `DATABASE_URL="sqlite:///%kernel.project_dir%/var/test.db" vendor/bin/phpunit tests/Unit/Consumption/DayTypeResolverTest.php`
Expected: PASS (24 tests)

- [ ] **Step 5: Lint and commit**

```bash
vendor/bin/mago format && vendor/bin/mago lint && vendor/bin/mago analyze
git add src/Consumption/DayType.php src/Consumption/DayTypeResolver.php tests/Unit/Consumption/DayTypeResolverTest.php
git commit -m "feat(estimation): add bdew day types with bavarian holidays"
```

---

### Task 2: Convert the BDEW Excel file to JSON

**Files:**
- Create: `src/Consumption/LoadProfileConverter.php`
- Create: `src/Command/LoadProfilesConvertCommand.php`
- Create: `tests/Support/XlsxBuilder.php` (builds a minimal workbook for tests)
- Test: `tests/Unit/Consumption/LoadProfileConverterTest.php`
- Test: `tests/Functional/Command/LoadProfilesConvertCommandTest.php`
- Create (generated): `config/load-profiles/bdew-2025.json`
- Modify: `docs/superpowers/specs/2026-12-18-self-sufficiency-design.md` (XMLReader → SimpleXML)

**Interfaces:**
- Consumes: `DayType` (Task 1)
- Produces: `LoadProfileConverter::convert(string $xlsxPath): array<string, array<int, array<string, list<float>>>>`
  — profile (`H25`, `G25`) → month 1–12 → day type value (`SA`/`FT`/`WT`) → 96 values
- Produces: JSON file layout
  `{"meta": {"source": string, "unit": "kWh per quarter hour", "normalizedTo": 1000000}, "profiles": {"H25": {"1": {"SA": [96], "FT": [96], "WT": [96]}, …}, "G25": …}}`

Sheet layout (verified on the real file): sheet names `H25`, `G25`; row 4 holds the day type labels starting in
column C in the order `SA`, `FT`, `WT` per month (12 × 3 = 36 columns, C … AL); rows 5–100 hold the 96 quarter
hours. Cells are numbers (no type attribute) or shared strings (`t="s"`).

- [ ] **Step 1: Write the test helper**

`tests/Support/XlsxBuilder.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Support;

use ZipArchive;

/**
 * Writes a minimal .xlsx with the layout of the BDEW profile file: per sheet, row 4 has the day type labels
 * (inline strings) from column C, rows 5–100 the 96 values. value(month, dayTypeIndex, slot) fills the cells.
 */
final class XlsxBuilder
{
    /**
     * @param array<string, callable(int, int, int): float> $sheets sheet name => value(month 1–12, day type 0–2, slot 0–95)
     */
    public static function write(string $path, array $sheets): void
    {
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $sheetEntries = '';
        $relEntries = '';
        $index = 1;
        foreach ($sheets as $name => $value) {
            $sheetEntries .= sprintf('<sheet name="%s" sheetId="%d" r:id="rId%d"/>', $name, $index, $index);
            $relEntries .= sprintf(
                '<Relationship Id="rId%d" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet%d.xml"/>',
                $index,
                $index,
            );
            $zip->addFromString(sprintf('xl/worksheets/sheet%d.xml', $index), self::sheet($value));
            ++$index;
        }

        $zip->addFromString(
            'xl/workbook.xml',
            '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'
            . $sheetEntries
            . '</sheets></workbook>',
        );
        $zip->addFromString(
            'xl/_rels/workbook.xml.rels',
            '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $relEntries
            . '</Relationships>',
        );
        $zip->close();
    }

    /**
     * @param callable(int, int, int): float $value
     */
    private static function sheet(callable $value): string
    {
        $labels = ['SA', 'FT', 'WT'];
        $rows = '<row r="4"><c r="B4" t="inlineStr"><is><t>[kWh]</t></is></c>';
        for ($column = 0; $column < 36; ++$column) {
            $rows .= sprintf(
                '<c r="%s4" t="inlineStr"><is><t>%s</t></is></c>',
                self::letter($column + 2),
                $labels[$column % 3],
            );
        }
        $rows .= '</row>';

        for ($slot = 0; $slot < 96; ++$slot) {
            $row = $slot + 5;
            $rows .= sprintf('<row r="%d">', $row);
            for ($column = 0; $column < 36; ++$column) {
                $rows .= sprintf(
                    '<c r="%s%d"><v>%s</v></c>',
                    self::letter($column + 2),
                    $row,
                    $value(intdiv($column, 3) + 1, $column % 3, $slot),
                );
            }
            $rows .= '</row>';
        }

        return '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            . $rows
            . '</sheetData></worksheet>';
    }

    /** 0 = A, 25 = Z, 26 = AA */
    private static function letter(int $index): string
    {
        $letters = '';
        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $letters = chr(65 + (($n - 1) % 26)) . $letters;
        }

        return $letters;
    }
}
```

Check that `composer.json` has `"App\\Tests\\": "tests/"` under `autoload-dev` (it does, the tests already use
that namespace); `tests/Support` is covered by it.

- [ ] **Step 2: Write the failing converter test**

`tests/Unit/Consumption/LoadProfileConverterTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Consumption;

use App\Consumption\LoadProfileConverter;
use App\Tests\Support\XlsxBuilder;
use Override;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

final class LoadProfileConverterTest extends TestCase
{
    private string $file;

    #[Override]
    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/slp-' . uniqid() . '.xlsx';
    }

    #[Override]
    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    public function testReadsMonthsDayTypesAndSlots(): void
    {
        $value = static fn(int $month, int $type, int $slot): float => ($month * 1000) + ($type * 100) + ($slot / 10);
        XlsxBuilder::write($this->file, ['H25' => $value, 'G25' => $value, 'L25' => $value]);

        $profiles = new LoadProfileConverter()->convert($this->file);

        static::assertSame(['H25', 'G25'], array_keys($profiles));
        static::assertCount(12, $profiles['H25']);
        static::assertSame(['SA', 'FT', 'WT'], array_keys($profiles['H25'][1]));
        static::assertCount(96, $profiles['G25'][12]['WT']);
        // March, FT (index 1), slot 10
        static::assertSame(3101.0, $profiles['H25'][3]['FT'][10]);
        static::assertSame(12295.5, $profiles['G25'][12]['WT'][95]);
    }

    public function testMissingSheetFails(): void
    {
        XlsxBuilder::write($this->file, ['H25' => static fn(): float => 1.0]);

        $this->expectException(RuntimeException::class);
        new LoadProfileConverter()->convert($this->file);
    }

    public function testUnexpectedDayTypeOrderFails(): void
    {
        // Only the label row is checked against SA/FT/WT; a file without it must not be read silently
        $zip = new ZipArchive();
        XlsxBuilder::write($this->file, ['H25' => static fn(): float => 1.0, 'G25' => static fn(): float => 1.0]);
        $zip->open($this->file);
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->addFromString('xl/worksheets/sheet1.xml', str_replace('<t>SA</t>', '<t>WT</t>', $sheet));
        $zip->close();

        $this->expectException(RuntimeException::class);
        new LoadProfileConverter()->convert($this->file);
    }

    public function testMissingFileFails(): void
    {
        $this->expectException(RuntimeException::class);
        new LoadProfileConverter()->convert($this->file . '.missing');
    }
}
```

- [ ] **Step 3: Run test to verify it fails**

Run: `DATABASE_URL="sqlite:///%kernel.project_dir%/var/test.db" vendor/bin/phpunit tests/Unit/Consumption/LoadProfileConverterTest.php`
Expected: FAIL with `Class "App\Consumption\LoadProfileConverter" not found`

- [ ] **Step 4: Implement the converter**

`src/Consumption/LoadProfileConverter.php`:

```php
<?php

declare(strict_types=1);

namespace App\Consumption;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Reads H25 and G25 from the BDEW Excel file „Repräsentative Profile BDEW H25 G25 L25 P25 S25“ (published
 * 18.03.2025). Dev-time only: the result is written to config/load-profiles/bdew-2025.json.
 */
final class LoadProfileConverter
{
    public const array PROFILES = ['H25', 'G25'];
    private const string MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const string RELATIONSHIPS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const int FIRST_ROW = 5;
    private const int LABEL_ROW = 4;
    private const int FIRST_COLUMN = 2; // C

    /**
     * @return array<string, array<int, array<string, list<float>>>> profile => month => day type => 96 values
     */
    public function convert(string $xlsxPath): array
    {
        $zip = new ZipArchive();
        if (!is_file($xlsxPath) || true !== $zip->open($xlsxPath)) {
            throw new RuntimeException('Cannot open ' . $xlsxPath);
        }

        try {
            $strings = $this->sharedStrings($zip);
            $paths = $this->sheetPaths($zip);
            $profiles = [];
            foreach (self::PROFILES as $profile) {
                if (!isset($paths[$profile])) {
                    throw new RuntimeException(sprintf('Sheet %s not found in %s', $profile, $xlsxPath));
                }
                $profiles[$profile] = $this->sheet($this->xml($zip, $paths[$profile]), $strings, $profile);
            }

            return $profiles;
        } finally {
            $zip->close();
        }
    }

    /**
     * @param list<string> $strings
     *
     * @return array<int, array<string, list<float>>>
     */
    private function sheet(SimpleXMLElement $sheet, array $strings, string $profile): array
    {
        $cells = [];
        foreach ($sheet->children(self::MAIN)->sheetData->row as $row) {
            foreach ($row->children(self::MAIN)->c as $cell) {
                $reference = (string) $cell->attributes()['r'];
                $cells[$reference] = $this->cellValue($cell, $strings);
            }
        }

        $types = array_map(static fn(DayType $type): string => $type->value, [DayType::Saturday, DayType::Holiday, DayType::Workday]);
        $result = [];
        for ($column = 0; $column < 36; ++$column) {
            $letter = self::letter($column + self::FIRST_COLUMN);
            $type = $types[$column % 3];
            if (($cells[$letter . self::LABEL_ROW] ?? null) !== $type) {
                throw new RuntimeException(sprintf('%s: expected day type %s in %s%d', $profile, $type, $letter, self::LABEL_ROW));
            }
            $month = intdiv($column, 3) + 1;
            for ($slot = 0; $slot < 96; ++$slot) {
                $raw = $cells[$letter . (self::FIRST_ROW + $slot)] ?? null;
                if (!is_numeric($raw)) {
                    throw new RuntimeException(sprintf('%s: no number in %s%d', $profile, $letter, self::FIRST_ROW + $slot));
                }
                $result[$month][$type][] = round((float) $raw, 4);
            }
        }

        return $result;
    }

    /**
     * @param list<string> $strings
     */
    private function cellValue(SimpleXMLElement $cell, array $strings): ?string
    {
        $type = (string) $cell->attributes()['t'];
        $main = $cell->children(self::MAIN);
        if ('inlineStr' === $type) {
            return trim((string) $main->is->t);
        }
        if (!isset($main->v)) {
            return null;
        }
        $value = (string) $main->v;

        return 's' === $type ? ($strings[(int) $value] ?? null) : $value;
    }

    /**
     * @return list<string>
     */
    private function sharedStrings(ZipArchive $zip): array
    {
        if (false === $zip->locateName('xl/sharedStrings.xml')) {
            return [];
        }
        $strings = [];
        foreach ($this->xml($zip, 'xl/sharedStrings.xml')->children(self::MAIN)->si as $item) {
            $strings[] = trim(implode('', array_map('strval', $item->xpath('.//*[local-name()="t"]') ?: [])));
        }

        return $strings;
    }

    /**
     * @return array<string, string> sheet name => path inside the zip
     */
    private function sheetPaths(ZipArchive $zip): array
    {
        $targets = [];
        foreach ($this->xml($zip, 'xl/_rels/workbook.xml.rels')->children() as $relationship) {
            $attributes = $relationship->attributes();
            $targets[(string) $attributes['Id']] = 'xl/' . ltrim((string) $attributes['Target'], '/');
        }

        $paths = [];
        foreach ($this->xml($zip, 'xl/workbook.xml')->children(self::MAIN)->sheets->sheet as $sheet) {
            $id = (string) $sheet->attributes(self::RELATIONSHIPS)['id'];
            if (isset($targets[$id])) {
                $paths[(string) $sheet->attributes()['name']] = str_replace('xl/xl/', 'xl/', $targets[$id]);
            }
        }

        return $paths;
    }

    private function xml(ZipArchive $zip, string $name): SimpleXMLElement
    {
        $content = $zip->getFromName($name);
        $xml = false === $content ? false : simplexml_load_string($content);
        if (false === $xml) {
            throw new RuntimeException('Cannot read ' . $name);
        }

        return $xml;
    }

    /** 0 = A, 2 = C, 26 = AA */
    private static function letter(int $index): string
    {
        $letters = '';
        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $letters = chr(65 + (($n - 1) % 26)) . $letters;
        }

        return $letters;
    }
}
```

- [ ] **Step 5: Run the converter test**

Run: `DATABASE_URL="sqlite:///%kernel.project_dir%/var/test.db" vendor/bin/phpunit tests/Unit/Consumption/LoadProfileConverterTest.php`
Expected: PASS (4 tests)

- [ ] **Step 6: Write the failing command test**

`tests/Functional/Command/LoadProfilesConvertCommandTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Functional\Command;

use App\Tests\Support\XlsxBuilder;
use Override;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

final class LoadProfilesConvertCommandTest extends KernelTestCase
{
    private string $dir;

    #[Override]
    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/slp-cmd-' . uniqid();
        mkdir($this->dir);
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->dir);
        parent::tearDown();
    }

    private function tester(): CommandTester
    {
        return new CommandTester(new Application(static::bootKernel())->find('app:load-profiles:convert'));
    }

    public function testWritesTheJsonFile(): void
    {
        $one = static fn(): float => 1.5;
        XlsxBuilder::write($this->dir . '/slp.xlsx', ['H25' => $one, 'G25' => $one]);

        $tester = $this->tester();
        $tester->execute(['source' => $this->dir . '/slp.xlsx', '--output' => $this->dir . '/out.json']);

        static::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $data = json_decode((string) file_get_contents($this->dir . '/out.json'), true, flags: JSON_THROW_ON_ERROR);
        static::assertSame(1_000_000, $data['meta']['normalizedTo']);
        static::assertSame(1.5, $data['profiles']['G25']['7']['SA'][0]);
    }

    public function testFailsForBrokenFile(): void
    {
        file_put_contents($this->dir . '/broken.xlsx', 'no zip');

        $tester = $this->tester();
        $tester->execute(['source' => $this->dir . '/broken.xlsx', '--output' => $this->dir . '/out.json']);

        static::assertSame(1, $tester->getStatusCode());
        static::assertFileDoesNotExist($this->dir . '/out.json');
    }
}
```

- [ ] **Step 7: Run it to verify it fails**

Run: `DATABASE_URL="sqlite:///%kernel.project_dir%/var/test.db" vendor/bin/phpunit tests/Functional/Command/LoadProfilesConvertCommandTest.php`
Expected: FAIL with `The command "app:load-profiles:convert" does not exist.`

- [ ] **Step 8: Implement the command**

`src/Command/LoadProfilesConvertCommand.php` (same attribute style as `MastrExtractCommand`):

```php
<?php

declare(strict_types=1);

namespace App\Command;

use App\Consumption\LoadProfileConverter;
use RuntimeException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:load-profiles:convert',
    description: 'Converts the BDEW 2025 load profile Excel file (H25, G25) into config/load-profiles/bdew-2025.json',
)]
final readonly class LoadProfilesConvertCommand
{
    public function __construct(
        private LoadProfileConverter $converter,
    ) {}

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'BDEW Excel file (keep it in var/slp/, never commit it)')]
        string $source,
        #[Option(description: 'Output file')]
        string $output = 'config/load-profiles/bdew-2025.json',
    ): int {
        try {
            $profiles = $this->converter->convert($source);
        } catch (RuntimeException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        if (!is_dir(dirname($output))) {
            mkdir(dirname($output), 0o775, true);
        }
        file_put_contents($output, json_encode([
            'meta' => [
                'source' => 'BDEW Standardlastprofile Strom 2025 (H25, G25), veröffentlicht am 18.03.2025',
                'unit' => 'kWh per quarter hour',
                'normalizedTo' => 1_000_000,
            ],
            'profiles' => $profiles,
        ], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION) . "\n");

        $io->success(sprintf('Wrote %s', $output));

        return Command::SUCCESS;
    }
}
```

- [ ] **Step 9: Run the command tests**

Run: `DATABASE_URL="sqlite:///%kernel.project_dir%/var/test.db" vendor/bin/phpunit tests/Functional/Command/LoadProfilesConvertCommandTest.php`
Expected: PASS (2 tests)

- [ ] **Step 10: Generate the real JSON**

Run: `php bin/console app:load-profiles:convert "var/slp/$(ls var/slp | head -1)"`
Expected: `[OK] Wrote config/load-profiles/bdew-2025.json`. Spot check:
`php -r '$d=json_decode(file_get_contents("config/load-profiles/bdew-2025.json"),true); echo $d["profiles"]["H25"]["1"]["SA"][0], " ", count($d["profiles"]["G25"]["12"]["WT"]), "\n";'`
Expected: `22.152 96` (value of cell C5 in sheet H25).

- [ ] **Step 11: Update the spec and commit**

In the spec, section „Berechnung“, replace „mit `ZipArchive` und `XMLReader`“ by „mit `ZipArchive` und `SimpleXML`“.

```bash
vendor/bin/mago format && vendor/bin/mago lint && vendor/bin/mago analyze
git add src/Consumption/LoadProfileConverter.php src/Command/LoadProfilesConvertCommand.php tests/Support/XlsxBuilder.php tests/Unit/Consumption/LoadProfileConverterTest.php tests/Functional/Command/LoadProfilesConvertCommandTest.php config/load-profiles/bdew-2025.json docs/superpowers/specs/2026-12-18-self-sufficiency-design.md
git commit -m "feat(estimation): convert the bdew 2025 load profiles to json"
```

---

### Task 3: Consumption estimator

**Files:**
- Create: `src/Consumption/LoadProfiles.php`
- Create: `src/Consumption/ConsumptionEstimator.php`
- Modify: `config/packages/singoldstrom.yaml` (consumption parameters)
- Test: `tests/Unit/Consumption/LoadProfilesTest.php`
- Test: `tests/Unit/Consumption/ConsumptionEstimatorTest.php`

**Interfaces:**
- Consumes: `DayType`, `DayTypeResolver` (Task 1); `config/load-profiles/bdew-2025.json` (Task 2)
- Produces: `LoadProfiles::__construct(string $path)`, `LoadProfiles::value(string $profile, int $month, DayType $type, int $slot): float`
- Produces: `ConsumptionEstimator::kw(DateTimeImmutable $timestamp): float` (timestamp = end of the quarter hour, any zone),
  `ConsumptionEstimator::annualMwh(): float`
- Produces config parameters (exact names): `app.consumption.households_mwh`, `app.consumption.commercial_mwh`,
  `app.consumption.municipal_mwh`, `app.consumption.commercial_band_share`, `app.consumption.source_title`,
  `app.consumption.source_url`, `app.consumption.data_year`, `app.consumption.report_renewable_share`,
  `app.consumption.profile_file`

- [ ] **Step 1: Add the configuration**

Append to `config/packages/singoldstrom.yaml` (inside `parameters:`):

```yaml
    # Eigenversorgungsquote: Jahresstromverbrauch der Stadt (MWh, Datenstand 2022) aus dem Energienutzungsplan,
    # verteilt über die BDEW-Standardlastprofile 2025 (Haushalte H25 mit Dynamisierung, Gewerbe und Kommune G25)
    app.consumption.households_mwh: 17300
    app.consumption.commercial_mwh: 56800
    app.consumption.municipal_mwh: 2400
    # Anteil von Gewerbe/Industrie, der als Bandlast (rund um die Uhr konstant) statt nach G25 verteilt wird
    app.consumption.commercial_band_share: 0.5
    app.consumption.source_title: 'Interkommunaler Energienutzungsplan und kommunale Wärmeplanung LAG Begegnungsland Lech-Wertach / ILE Zwischen Lech und Wertach, bifa Umweltinstitut, 2025'
    app.consumption.source_url: 'https://schwabmuenchen.de/wp-content/uploads/2025/06/550629_bifa_iENP_KWP_LechWertach_Gem-einden_Gemeindeteil-Schwabmuenchen.pdf'
    app.consumption.data_year: 2022
    # Einordnung auf /ueber: Anteil erneuerbarer Erzeugung (alle Quellen, nicht nur PV) am Verbrauch laut Bericht
    app.consumption.report_renewable_share: 0.44
    app.consumption.profile_file: '%kernel.project_dir%/config/load-profiles/bdew-2025.json'
```

- [ ] **Step 2: Write the failing tests**

`tests/Unit/Consumption/LoadProfilesTest.php` (guards the committed file, Review Focus 5):

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Consumption;

use App\Consumption\DayType;
use App\Consumption\LoadProfiles;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class LoadProfilesTest extends TestCase
{
    private const string FILE = __DIR__ . '/../../../config/load-profiles/bdew-2025.json';

    public function testCommittedFileIsComplete(): void
    {
        $profiles = new LoadProfiles(self::FILE);

        foreach (['H25', 'G25'] as $profile) {
            for ($month = 1; $month <= 12; ++$month) {
                foreach (DayType::cases() as $type) {
                    for ($slot = 0; $slot < 96; ++$slot) {
                        static::assertGreaterThan(0.0, $profiles->value($profile, $month, $type, $slot));
                    }
                }
            }
        }
        static::assertSame(22.152, $profiles->value('H25', 1, DayType::Saturday, 0));
    }

    public function testUnknownProfileFails(): void
    {
        $this->expectException(RuntimeException::class);
        new LoadProfiles(self::FILE)->value('L25', 1, DayType::Workday, 0);
    }

    public function testMissingFileFails(): void
    {
        $this->expectException(RuntimeException::class);
        new LoadProfiles(self::FILE . '.missing');
    }
}
```

`tests/Unit/Consumption/ConsumptionEstimatorTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Consumption;

use App\Consumption\ConsumptionEstimator;
use App\Consumption\DayTypeResolver;
use App\Consumption\LoadProfiles;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class ConsumptionEstimatorTest extends TestCase
{
    private const string FILE = __DIR__ . '/../../../config/load-profiles/bdew-2025.json';

    private static function estimator(float $households = 17_300, float $commercial = 56_800, float $municipal = 2_400, float $band = 0.5): ConsumptionEstimator
    {
        return new ConsumptionEstimator(
            new LoadProfiles(self::FILE),
            new DayTypeResolver(),
            $households,
            $commercial,
            $municipal,
            $band,
            'Europe/Berlin',
        );
    }

    /** Sum of all quarter hours of a year in MWh */
    private static function yearMwh(ConsumptionEstimator $estimator, int $year): float
    {
        $utc = new DateTimeZone('UTC');
        $local = new DateTimeZone('Europe/Berlin');
        $end = new DateTimeImmutable(sprintf('%d-01-01 00:00', $year + 1), $local)->setTimezone($utc);
        $sum = 0.0;
        for ($t = new DateTimeImmutable(sprintf('%d-01-01 00:15', $year), $local)->setTimezone($utc); $t <= $end; $t = $t->modify('+15 minutes')) {
            $sum += $estimator->kw($t) / 4;
        }

        return $sum / 1000;
    }

    public function testYearSumsToTheConfiguredConsumption(): void
    {
        $estimator = self::estimator();

        static::assertSame(76_500.0, $estimator->annualMwh());
        static::assertEqualsWithDelta(76_500.0, self::yearMwh($estimator, 2026), 76.5);
        static::assertEqualsWithDelta(76_500.0, self::yearMwh($estimator, 2028), 76.5); // leap year
    }

    public function testBandLoadIsConstant(): void
    {
        $estimator = self::estimator(0, 1000, 0, 1.0);

        $night = $estimator->kw(new DateTimeImmutable('2026-12-17 03:00 UTC'));
        $noon = $estimator->kw(new DateTimeImmutable('2026-06-14 11:00 UTC'));

        static::assertEqualsWithDelta(1000 * 1000 / 8760, $night, 0.01);
        static::assertEqualsWithDelta($night, $noon, 0.0001);
    }

    public function testCommercialWorkdayNoonExceedsSundayNoon(): void
    {
        $estimator = self::estimator(0, 1000, 0, 0.0);

        $workday = $estimator->kw(new DateTimeImmutable('2026-12-17 12:00', new DateTimeZone('Europe/Berlin')));
        $sunday = $estimator->kw(new DateTimeImmutable('2026-12-20 12:00', new DateTimeZone('Europe/Berlin')));

        static::assertGreaterThan($sunday * 1.5, $workday);
    }

    public function testHouseholdEveningExceedsNight(): void
    {
        $estimator = self::estimator(1000, 0, 0, 0.0);
        $zone = new DateTimeZone('Europe/Berlin');

        static::assertGreaterThan(
            $estimator->kw(new DateTimeImmutable('2026-12-17 04:00', $zone)) * 1.5,
            $estimator->kw(new DateTimeImmutable('2026-12-17 19:00', $zone)),
        );
    }

    public function testDaylightSavingDaysHaveAValueForEveryQuarterHour(): void
    {
        $estimator = self::estimator();
        $utc = new DateTimeZone('UTC');

        foreach (['2026-03-28 23:00', '2026-10-24 22:00'] as $start) {
            $t = new DateTimeImmutable($start, $utc);
            for ($i = 0; $i < 100; ++$i) {
                static::assertGreaterThan(0.0, $estimator->kw($t));
                $t = $t->modify('+15 minutes');
            }
        }
    }

    public function testFirstQuarterHourOfTheYearBelongsToTheOldYear(): void
    {
        // G25 only (no dynamisation): the value depends on month, day type, slot and the year's normalisation
        $estimator = self::estimator(0, 1000, 0, 0.0);
        $zone = new DateTimeZone('Europe/Berlin');

        // 01.01.2027 00:00 covers 31.12.2026 23:45–24:00: December, SA (31.12. on a Thursday), slot 95, year 2026.
        // 25.12.2026 00:00 covers 24.12.2026 23:45–24:00: the same month, day type, slot and year.
        $boundary = $estimator->kw(new DateTimeImmutable('2027-01-01 00:00', $zone));
        $christmasEve = $estimator->kw(new DateTimeImmutable('2026-12-25 00:00', $zone));
        // 01.01.2027 00:15 already belongs to 2027 (holiday, January)
        $newYear = $estimator->kw(new DateTimeImmutable('2027-01-01 00:15', $zone));

        static::assertEqualsWithDelta($christmasEve, $boundary, 1e-9);
        static::assertNotEqualsWithDelta($boundary, $newYear, 1e-9);
    }
}
```

- [ ] **Step 3: Run tests to verify they fail**

Run: `DATABASE_URL="sqlite:///%kernel.project_dir%/var/test.db" vendor/bin/phpunit tests/Unit/Consumption`
Expected: FAIL with `Class "App\Consumption\LoadProfiles" not found`

- [ ] **Step 4: Implement `LoadProfiles`**

```php
<?php

declare(strict_types=1);

namespace App\Consumption;

use JsonException;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * BDEW 2025 load profile values from config/load-profiles/bdew-2025.json (kWh per quarter hour, normalised to
 * 1,000,000 kWh/a). Generated by app:load-profiles:convert.
 */
final readonly class LoadProfiles
{
    /** @var array<string, array<int|string, array<string, list<float>>>> */
    private array $profiles;

    public function __construct(
        #[Autowire('%app.consumption.profile_file%')]
        string $path,
    ) {
        $content = is_file($path) ? file_get_contents($path) : false;
        if (false === $content) {
            throw new RuntimeException('Load profile file not found: ' . $path);
        }
        try {
            $data = json_decode($content, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Load profile file is not valid JSON: ' . $path, previous: $exception);
        }
        if (!is_array($data) || !is_array($data['profiles'] ?? null)) {
            throw new RuntimeException('Load profile file has no profiles: ' . $path);
        }

        /** @var array<string, array<int|string, array<string, list<float>>>> $profiles */
        $profiles = $data['profiles'];
        $this->profiles = $profiles;
    }

    public function value(string $profile, int $month, DayType $type, int $slot): float
    {
        $value = $this->profiles[$profile][$month][$type->value][$slot] ?? null;
        if (null === $value) {
            throw new RuntimeException(sprintf('No load profile value for %s/%d/%s/%d', $profile, $month, $type->value, $slot));
        }

        return (float) $value;
    }
}
```

- [ ] **Step 5: Implement `ConsumptionEstimator`**

```php
<?php

declare(strict_types=1);

namespace App\Consumption;

use DateTimeImmutable;
use DateTimeZone;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Estimated electricity consumption of the city per quarter hour (kW).
 *
 * Households follow H25 with the BDEW dynamisation, municipal consumption and the G25 share of commerce follow
 * G25, the band share of commerce is constant. Each profile is normalised per calendar year, so a year always
 * sums to the configured annual consumption.
 */
final class ConsumptionEstimator
{
    private const float NORMALIZED_TO = 1_000_000.0;

    private readonly DateTimeZone $zone;

    /** @var array<string, float> "profile/year" => factor that turns raw profile kWh into kWh per 1 kWh/a */
    private array $normalisation = [];

    public function __construct(
        private readonly LoadProfiles $profiles,
        private readonly DayTypeResolver $dayTypes,
        #[Autowire('%app.consumption.households_mwh%')]
        private readonly float $householdsMwh,
        #[Autowire('%app.consumption.commercial_mwh%')]
        private readonly float $commercialMwh,
        #[Autowire('%app.consumption.municipal_mwh%')]
        private readonly float $municipalMwh,
        #[Autowire('%app.consumption.commercial_band_share%')]
        private readonly float $commercialBandShare,
        #[Autowire('%app.timezone%')]
        string $timezone,
    ) {
        $this->zone = new DateTimeZone($timezone);
    }

    public function annualMwh(): float
    {
        return $this->householdsMwh + $this->commercialMwh + $this->municipalMwh;
    }

    /**
     * @param DateTimeImmutable $timestamp end of the quarter hour (the value covers the 15 minutes before)
     */
    public function kw(DateTimeImmutable $timestamp): float
    {
        $local = $timestamp->modify('-15 minutes')->setTimezone($this->zone);
        $year = (int) $local->format('Y');
        $slot = ((int) $local->format('G') * 4) + intdiv((int) $local->format('i'), 15);

        $households = $this->share('H25', $local, $slot) * $this->householdsMwh;
        $g25Mwh = $this->municipalMwh + ($this->commercialMwh * (1 - $this->commercialBandShare));
        $commercial = $this->share('G25', $local, $slot) * $g25Mwh;
        $quarterHours = (int) new DateTimeImmutable(sprintf('%d-12-31', $year))->format('z') + 1;
        $band = ($this->commercialMwh * $this->commercialBandShare) / ($quarterHours * 96);

        // MWh per quarter hour → kW
        return ($households + $commercial + $band) * 1000 * 4;
    }

    /** Share of the annual consumption that falls into this quarter hour */
    private function share(string $profile, DateTimeImmutable $local, int $slot): float
    {
        return $this->raw($profile, $local, $slot) * $this->normalisation($profile, (int) $local->format('Y'));
    }

    private function raw(string $profile, DateTimeImmutable $local, int $slot): float
    {
        $value = $this->profiles->value($profile, (int) $local->format('n'), $this->dayTypes->resolve($local), $slot);
        if ('H25' !== $profile) {
            return $value;
        }
        $t = (int) $local->format('z') + 1;

        return $value * ((-3.92e-10 * ($t ** 4)) + (3.2e-7 * ($t ** 3)) - (7.02e-5 * ($t ** 2)) + (2.1e-3 * $t) + 1.24);
    }

    /** 1 / (sum of all raw quarter hour values of the year); computed once per profile and year */
    private function normalisation(string $profile, int $year): float
    {
        $key = $profile . '/' . $year;
        if (isset($this->normalisation[$key])) {
            return $this->normalisation[$key];
        }

        $sum = 0.0;
        $day = new DateTimeImmutable(sprintf('%d-01-01', $year), $this->zone);
        while ((int) $day->format('Y') === $year) {
            for ($slot = 0; $slot < 96; ++$slot) {
                $sum += $this->raw($profile, $day, $slot);
            }
            $day = $day->modify('+1 day');
        }

        return $this->normalisation[$key] = $sum > 0 ? 1 / $sum : 1 / self::NORMALIZED_TO;
    }
}
```

Note: `share()` returns the fraction of one year; multiplied by MWh it gives MWh per quarter hour. DST days are
summed with 96 slots each; the resulting error (±4 quarter hours per year) is below 0.02 %.

- [ ] **Step 6: Run tests to verify they pass**

Run: `DATABASE_URL="sqlite:///%kernel.project_dir%/var/test.db" vendor/bin/phpunit tests/Unit/Consumption`
Expected: PASS. If `testYearSumsToTheConfiguredConsumption` is off by more than 0.1 %, check the slot/DST
handling before widening the delta.

- [ ] **Step 7: Lint and commit**

```bash
vendor/bin/mago format && vendor/bin/mago lint && vendor/bin/mago analyze
git add src/Consumption/LoadProfiles.php src/Consumption/ConsumptionEstimator.php config/packages/singoldstrom.yaml tests/Unit/Consumption/LoadProfilesTest.php tests/Unit/Consumption/ConsumptionEstimatorTest.php
git commit -m "feat(estimation): estimate the city's consumption per quarter hour"
```

---

### Task 4: API – summary and meta

**Files:**
- Create: `src/Api/ConsumptionProvider.php`
- Modify: `src/Api/SummaryProvider.php` (add `consumption` key)
- Modify: `src/Api/MetaProvider.php` (sources + `assumptions.consumption`)
- Test: `tests/Unit/Api/ConsumptionProviderTest.php`
- Test: `tests/Functional/Api/DashboardApiTest.php` (extend `testSummary`, `testSummaryWithoutEstimates`, `testMeta`)

**Interfaces:**
- Consumes: `ConsumptionEstimator::kw()`, `annualMwh()` (Task 3); `GenerationEstimateRepository::findBetween(DateTimeImmutable, DateTimeImmutable): list<GenerationEstimate>`,
  `GenerationEstimateRepository::findLatestUntil(DateTimeImmutable): ?GenerationEstimate`, `LocalTime::now()`, `LocalTime::dayRange(DateTimeImmutable): array{DateTimeImmutable, DateTimeImmutable}`
- Produces: `ConsumptionProvider::block(): array{nowKw: float, shareNow: ?float, shareToday: ?float}` and the
  static pure helper `ConsumptionProvider::shares(?float $pvNowKw, float $consumptionNowKw, list<array{pvKw: float, consumptionKw: float}> $today): array{shareNow: ?float, shareToday: ?float}`
- Produces JSON: `summary.consumption = {nowKw, shareNow, shareToday}`; `meta.assumptions.consumption =
  {householdsMwh, commercialMwh, municipalMwh, annualMwh, commercialBandShare, dataYear, reportRenewableShare}`;
  sources with keys `consumption` and `load-profiles`

- [ ] **Step 1: Write the failing unit test for the share rules**

`tests/Unit/Api/ConsumptionProviderTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api;

use App\Api\ConsumptionProvider;
use PHPUnit\Framework\TestCase;

final class ConsumptionProviderTest extends TestCase
{
    public function testSharesAreNotCapped(): void
    {
        $shares = ConsumptionProvider::shares(15_000.0, 10_000.0, [
            ['pvKw' => 2000.0, 'consumptionKw' => 8000.0],
            ['pvKw' => 15_000.0, 'consumptionKw' => 10_000.0],
        ]);

        static::assertSame(1.5, $shares['shareNow']);
        static::assertEqualsWithDelta(17_000 / 18_000, $shares['shareToday'], 0.0001);
    }

    public function testNightGivesZeroNotNull(): void
    {
        $shares = ConsumptionProvider::shares(0.0, 9000.0, [['pvKw' => 0.0, 'consumptionKw' => 9000.0]]);

        static::assertSame(0.0, $shares['shareNow']);
        static::assertSame(0.0, $shares['shareToday']);
    }

    public function testWithoutEstimatesBothAreNull(): void
    {
        static::assertSame(['shareNow' => null, 'shareToday' => null], ConsumptionProvider::shares(null, 9000.0, []));
    }
}
```

- [ ] **Step 2: Extend the functional tests**

In `tests/Functional/Api/DashboardApiTest.php`, append to `testSummary()`:

```php
        $consumption = $data['consumption'];
        // 17.12.2026 12:00, Thursday: roughly 7–14 MW for 76.5 GWh/a
        static::assertGreaterThan(7000.0, $consumption['nowKw']);
        static::assertLessThan(14_000.0, $consumption['nowKw']);
        static::assertEqualsWithDelta($live['currentKw'] / $consumption['nowKw'], $consumption['shareNow'], 0.0001);
        static::assertGreaterThan(0.0, $consumption['shareToday']);
```

Replace `testSummaryWithoutEstimates()` with:

```php
    public function testSummaryWithoutEstimates(): void
    {
        $this->world(false);
        $data = $this->get('/api/summary');
        $live = $data['live'];

        static::assertSame(0.0, $live['currentKw']);
        static::assertNull($live['timestamp']);
        static::assertFalse($live['greenCharging']);
        static::assertNull($data['consumption']['shareNow']);
        static::assertNull($data['consumption']['shareToday']);
        static::assertGreaterThan(0.0, $data['consumption']['nowKw']);
    }
```

In `testMeta()`, replace `static::assertCount(4, $data['sources']);` with:

```php
        static::assertCount(6, $data['sources']);
        static::assertContains('consumption', array_column($data['sources'], 'key'));
        static::assertContains('load-profiles', array_column($data['sources'], 'key'));
        static::assertSame(76_500.0, $data['assumptions']['consumption']['annualMwh']);
        static::assertSame(0.5, $data['assumptions']['consumption']['commercialBandShare']);
        static::assertSame(2022, $data['assumptions']['consumption']['dataYear']);
        static::assertSame(0.44, $data['assumptions']['consumption']['reportRenewableShare']);
```

- [ ] **Step 3: Run tests to verify they fail**

Run: `DATABASE_URL="sqlite:///%kernel.project_dir%/var/test.db" vendor/bin/phpunit tests/Unit/Api/ConsumptionProviderTest.php tests/Functional/Api/DashboardApiTest.php`
Expected: FAIL (`Class "App\Api\ConsumptionProvider" not found`, missing `consumption` key)

- [ ] **Step 4: Implement `ConsumptionProvider`**

```php
<?php

declare(strict_types=1);

namespace App\Api;

use App\Consumption\ConsumptionEstimator;
use App\Repository\GenerationEstimateRepository;

/**
 * Self-sufficiency: PV estimate ÷ estimated consumption, now and for today so far (balance, not capped).
 */
final readonly class ConsumptionProvider
{
    public function __construct(
        private ConsumptionEstimator $estimator,
        private GenerationEstimateRepository $estimates,
        private LocalTime $time,
    ) {}

    /**
     * @return array{nowKw: float, shareNow: ?float, shareToday: ?float}
     */
    public function block(): array
    {
        $now = $this->time->now();
        $latest = $this->estimates->findLatestUntil($now);
        // Without an estimate: consumption of the current quarter hour (rounded up to its end)
        $reference = $latest?->timestamp ?? $now->setTime((int) $now->format('G'), intdiv((int) $now->format('i'), 15) * 15)->modify('+15 minutes');
        $consumptionNow = $this->estimator->kw($reference);

        [$start] = $this->time->dayRange($this->time->today());
        $today = [];
        foreach ($this->estimates->findBetween($start, $now->modify('+1 second')) as $estimate) {
            $today[] = ['pvKw' => $estimate->estimatedKw, 'consumptionKw' => $this->estimator->kw($estimate->timestamp)];
        }

        return ['nowKw' => round($consumptionNow, 1), ...self::shares($latest?->estimatedKw, $consumptionNow, $today)];
    }

    /**
     * @param list<array{pvKw: float, consumptionKw: float}> $today
     *
     * @return array{shareNow: ?float, shareToday: ?float}
     */
    public static function shares(?float $pvNowKw, float $consumptionNowKw, array $today): array
    {
        $consumption = array_sum(array_column($today, 'consumptionKw'));

        return [
            'shareNow' => null === $pvNowKw || $consumptionNowKw <= 0 ? null : round($pvNowKw / $consumptionNowKw, 4),
            'shareToday' => [] === $today || $consumption <= 0
                ? null
                : round(array_sum(array_column($today, 'pvKw')) / $consumption, 4),
        ];
    }
}
```

Check before use: `GenerationEstimateRepository::findBetween($from, $to)` — read
`src/Repository/GenerationEstimateRepository.php:27` to confirm whether `$to` is exclusive; the `+1 second`
above makes the current quarter hour inclusive either way. `LocalTime::dayRange()` returns
`[$start, $end]` (used the same way in `GenerationProvider::day()`).

- [ ] **Step 5: Wire it into summary and meta**

`src/Api/SummaryProvider.php`: add constructor argument `private ConsumptionProvider $consumption,` and in
`summary()` add after `'live' => $this->live(),`:

```php
            'consumption' => $this->consumption->block(),
```

`src/Api/MetaProvider.php`: add constructor arguments

```php
        private ConsumptionEstimator $consumption,
        #[Autowire('%app.consumption.households_mwh%')]
        private float $householdsMwh,
        #[Autowire('%app.consumption.commercial_mwh%')]
        private float $commercialMwh,
        #[Autowire('%app.consumption.municipal_mwh%')]
        private float $municipalMwh,
        #[Autowire('%app.consumption.commercial_band_share%')]
        private float $commercialBandShare,
        #[Autowire('%app.consumption.data_year%')]
        private int $consumptionDataYear,
        #[Autowire('%app.consumption.report_renewable_share%')]
        private float $reportRenewableShare,
        #[Autowire('%app.consumption.source_title%')]
        private string $consumptionSourceTitle,
        #[Autowire('%app.consumption.source_url%')]
        private string $consumptionSourceUrl,
```

(with `use App\Consumption\ConsumptionEstimator;`), append to `sources`:

```php
                [
                    'key' => 'consumption',
                    'name' => 'Stromverbrauch (Datenstand ' . $this->consumptionDataYear . ')',
                    'publisher' => $this->consumptionSourceTitle,
                    'url' => $this->consumptionSourceUrl,
                    'license' => 'Veröffentlichung der Stadt Schwabmünchen',
                ],
                [
                    'key' => 'load-profiles',
                    'name' => 'Standardlastprofile Strom 2025 (H25, G25)',
                    'publisher' => 'BDEW',
                    'url' => 'https://www.bdew.de/energie/standardlastprofile-strom/',
                    'license' => 'Nutzung freigegeben',
                ],
```

and to `assumptions`:

```php
                'consumption' => [
                    'householdsMwh' => $this->householdsMwh,
                    'commercialMwh' => $this->commercialMwh,
                    'municipalMwh' => $this->municipalMwh,
                    'annualMwh' => $this->consumption->annualMwh(),
                    'commercialBandShare' => $this->commercialBandShare,
                    'dataYear' => $this->consumptionDataYear,
                    'reportRenewableShare' => $this->reportRenewableShare,
                ],
```

YAML integers (`17300`) arrive as `int`; the `float` constructor parameters accept them. `JsonResponse` in
`DashboardController` uses `JSON_PRESERVE_ZERO_FRACTION`, so `annualMwh` is serialised as `76500.0`.

- [ ] **Step 6: Run tests to verify they pass**

Run: `DATABASE_URL="sqlite:///%kernel.project_dir%/var/test.db" vendor/bin/phpunit`
Expected: PASS (whole suite). If `nowKw` is outside 7–14 MW, print it and compare with
76,500 MWh / 8,760 h ≈ 8.7 MW average before changing the bounds.

- [ ] **Step 7: Lint and commit**

```bash
vendor/bin/mago format && vendor/bin/mago lint && vendor/bin/mago analyze
git add src/Api/ConsumptionProvider.php src/Api/SummaryProvider.php src/Api/MetaProvider.php tests/Unit/Api/ConsumptionProviderTest.php tests/Functional/Api/DashboardApiTest.php
git commit -m "feat(api): expose consumption and self-sufficiency in summary and meta"
```

---

### Task 5: Frontend – hero line, tile, about page, footer

**Files:**
- Modify: `frontend/src/api/types.ts`
- Modify: `frontend/src/test/fixtures.ts`
- Modify: `frontend/src/components/dashboard/LiveTile.tsx` and `LiveTile.test.tsx`
- Modify: `frontend/src/pages/HomePage.tsx:31`
- Modify: `frontend/src/pages/AboutPage.tsx` and `AboutPage.test.tsx`
- Modify: `frontend/src/components/layout/Footer.tsx` and `Footer.test.tsx`

**Interfaces:**
- Consumes: JSON from Task 4
- Produces: `interface Consumption { nowKw: number; shareNow: number | null; shareToday: number | null }`,
  `Summary.consumption: Consumption`, `Meta.assumptions.consumption: ConsumptionAssumptions`,
  `LiveTile` prop `consumption?: Consumption | null`

- [ ] **Step 1: Types and fixtures**

`frontend/src/api/types.ts`: add

```ts
export interface Consumption {
  nowKw: number;
  shareNow: number | null;
  shareToday: number | null;
}

export interface ConsumptionAssumptions {
  householdsMwh: number;
  commercialMwh: number;
  municipalMwh: number;
  annualMwh: number;
  commercialBandShare: number;
  dataYear: number;
  reportRenewableShare: number;
}
```

and the fields `consumption: Consumption;` in `Summary` (after `live`) and
`consumption: ConsumptionAssumptions;` in `Meta['assumptions']`.

`frontend/src/test/fixtures.ts`: in `summary` after `live`:

```ts
  consumption: { nowKw: 10_250, shareNow: 0.8207, shareToday: 0.4123 },
```

in the `meta.assumptions` fixture:

```ts
    consumption: {
      householdsMwh: 17_300,
      commercialMwh: 56_800,
      municipalMwh: 2_400,
      annualMwh: 76_500,
      commercialBandShare: 0.5,
      dataYear: 2022,
      reportRenewableShare: 0.44,
    },
```

and append to `meta.sources`:

```ts
    {
      key: 'consumption',
      name: 'Stromverbrauch (Datenstand 2022)',
      publisher: 'Interkommunaler Energienutzungsplan Lech-Wertach, bifa Umweltinstitut, 2025',
      url: 'https://schwabmuenchen.de/wp-content/uploads/2025/06/550629_bifa_iENP_KWP_LechWertach_Gem-einden_Gemeindeteil-Schwabmuenchen.pdf',
      license: 'Veröffentlichung der Stadt Schwabmünchen',
    },
    {
      key: 'load-profiles',
      name: 'Standardlastprofile Strom 2025 (H25, G25)',
      publisher: 'BDEW',
      url: 'https://www.bdew.de/energie/standardlastprofile-strom/',
      license: 'Nutzung freigegeben',
    },
```

- [ ] **Step 2: Write the failing LiveTile tests**

Append to `frontend/src/components/dashboard/LiveTile.test.tsx` inside `describe`:

```tsx
  it('shows the current self-sufficiency and the day tile', () => {
    render(<LiveTile live={summary.live} consumption={summary.consumption} />);

    expect(screen.getByTestId('self-sufficiency')).toHaveTextContent('Das deckt gerade rund 82 % des Strombedarfs der Stadt (geschätzt)');
    expect(screen.getByText('Eigenversorgung heute')).toBeInTheDocument();
    expect(screen.getByText('41 %')).toBeInTheDocument();
  });

  it('shows the day share at night and more than 100 % at noon', () => {
    const { rerender } = render(
      <LiveTile live={{ ...summary.live, currentKw: 0 }} consumption={{ ...summary.consumption, shareNow: 0 }} />,
    );
    expect(screen.getByTestId('self-sufficiency')).toHaveTextContent('Heute bisher: 41 % des Strombedarfs aus Sonnenstrom');

    rerender(<LiveTile live={summary.live} consumption={{ ...summary.consumption, shareNow: 1.37 }} />);
    expect(screen.getByTestId('self-sufficiency')).toHaveTextContent('rund 137 %');
  });

  it('hides the line without estimates', () => {
    render(<LiveTile live={summary.live} consumption={{ nowKw: 9000, shareNow: null, shareToday: null }} />);

    expect(screen.queryByTestId('self-sufficiency')).not.toBeInTheDocument();
    expect(screen.getByText('Eigenversorgung heute').nextElementSibling).toHaveTextContent('–');
  });
```

- [ ] **Step 3: Run to verify they fail**

Run: `cd frontend && npx vitest run src/components/dashboard/LiveTile.test.tsx`
Expected: FAIL (`Unable to find an element by: [data-testid="self-sufficiency"]`)

- [ ] **Step 4: Implement in `LiveTile.tsx`**

Change the signature and add the line right after the `data-testid="live-kw"` paragraph:

```tsx
import type { Consumption, LiveData } from '../../api/types';
import { clockTime, formatEnergy, formatNumber, formatPercent } from '../../lib/format';

export function LiveTile({
  live,
  consumption = null,
  error = false,
}: {
  live: LiveData | null;
  consumption?: Consumption | null;
  error?: boolean;
}) {
```

```tsx
      {consumption?.shareNow != null && consumption.shareNow > 0 ? (
        <p className="mt-3 text-hero-muted" data-testid="self-sufficiency">
          Das deckt gerade rund <strong className="text-white">{formatPercent(consumption.shareNow)}</strong> des Strombedarfs
          der Stadt (geschätzt)
        </p>
      ) : consumption?.shareToday != null ? (
        <p className="mt-3 text-hero-muted" data-testid="self-sufficiency">
          Heute bisher: <strong className="text-white">{formatPercent(consumption.shareToday)}</strong> des Strombedarfs aus
          Sonnenstrom
        </p>
      ) : null}
```

Replace the tile grid by four tiles:

```tsx
      <dl className="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
        <Tile label="Heute bisher" value={value((data) => formatEnergy(data.todayKwhSoFar))} />
        <Tile
          label="Prognose heute"
          value={value((data) => formatEnergy(data.todayKwhForecast))}
          note={delta === null ? undefined : `${delta >= 0 ? '+' : '−'}${formatNumber(Math.abs(delta) * 100)} % zu gestern`}
        />
        <Tile label="Gestern" value={value((data) => formatEnergy(data.yesterdayKwh))} />
        <Tile
          label="Eigenversorgung heute"
          value={consumption?.shareToday != null ? formatPercent(consumption.shareToday) : '–'}
          note="geschätzt"
        />
      </dl>
```

`frontend/src/pages/HomePage.tsx:31`:

```tsx
          <LiveTile
            live={summary.status === 'ok' ? summary.data.live : null}
            consumption={summary.status === 'ok' ? summary.data.consumption : null}
            error={summary.status === 'error'}
          />
```

`formatPercent(0.8207)` gives `82 %`, `formatPercent(1.37)` gives `137 %` (see `frontend/src/lib/format.ts:23`).

- [ ] **Step 5: About page and footer tests**

Append to the first test in `frontend/src/pages/AboutPage.test.tsx`:

```tsx
    expect(screen.getByRole('heading', { name: 'Eigenversorgung' })).toBeInTheDocument();
    const consumption = screen.getByTestId('consumption-assumptions');
    expect(consumption).toHaveTextContent('76.500 MWh');
    expect(consumption).toHaveTextContent('Datenstand 2022');
    expect(consumption).toHaveTextContent('50 %');
    expect(consumption).toHaveTextContent('44 %');
```

In `frontend/src/components/layout/Footer.test.tsx`, extend the source list:

```tsx
    for (const source of ['Marktstammdatenregister', 'Ladesäulenregister', 'Open-Meteo.com', 'EUMETSAT LSA SAF', 'Energienutzungsplan Lech-Wertach', 'BDEW']) {
```

- [ ] **Step 6: Implement about page section and footer line**

`frontend/src/pages/AboutPage.tsx`: insert before `<h2>Grenzen</h2>`:

```tsx
      <h2>Eigenversorgung</h2>
      <p>
        Die Eigenversorgungsquote vergleicht die geschätzte Erzeugung aller Solaranlagen mit dem geschätzten Stromverbrauch
        der Stadt, Viertelstunde für Viertelstunde. Sie ist bilanziell gemeint: Ob der Strom physikalisch in Schwabmünchen
        verbraucht wird, spielt keine Rolle, und mittags im Sommer sind Werte über 100 % möglich.
      </p>
      {meta.status === 'ok' ? (
        <ul data-testid="consumption-assumptions">
          <li>
            Jahresverbrauch {formatNumber(meta.data.assumptions.consumption.annualMwh)} MWh (Datenstand{' '}
            {meta.data.assumptions.consumption.dataYear}): Haushalte {formatNumber(meta.data.assumptions.consumption.householdsMwh)} MWh,
            Gewerbe und Industrie {formatNumber(meta.data.assumptions.consumption.commercialMwh)} MWh, Kommune{' '}
            {formatNumber(meta.data.assumptions.consumption.municipalMwh)} MWh, laut Energienutzungsplan Lech-Wertach.
          </li>
          <li>
            Verteilt über die Standardlastprofile 2025 des BDEW: Haushalte nach H25, Kommune nach G25. Von Gewerbe und Industrie
            folgen {formatPercent(1 - meta.data.assumptions.consumption.commercialBandShare)} dem Profil G25, der Rest{' '}
            ({formatPercent(meta.data.assumptions.consumption.commercialBandShare)}) gilt als gleichmäßige Grundlast rund um die Uhr.
          </li>
          <li>Sonntage und Feiertage in Bayern rechnen wir wie im Profil vorgesehen, Heiligabend und Silvester wie Samstage.</li>
          <li>
            Wir zählen nur Solarstrom. Laut Energienutzungsplan decken alle erneuerbaren Quellen zusammen, also auch Wasserkraft
            und Biogas, bilanziell {formatPercent(meta.data.assumptions.consumption.reportRenewableShare)} des Verbrauchs.
          </li>
        </ul>
      ) : null}
```

`formatNumber` must render `76500` as `76.500` (it already does for kW values on the dashboard).

The sources loop in `AboutPage.tsx` maps keys to import runs; `consumption` and `load-profiles` have no import
run. Change the lookup so unknown keys yield no date:

```tsx
            const importKey: 'mastr' | 'charging' | 'irradiance' | null =
              source.key === 'open-meteo' || source.key === 'satellite'
                ? 'irradiance'
                : source.key === 'mastr' || source.key === 'charging'
                  ? source.key
                  : null;
            const run = importKey === null ? null : meta.data.imports[importKey];
```

and render the date with `{run?.lastSuccessAt ? ` – Stand ${formatDateTime(run.lastSuccessAt)}` : ''}`.

`frontend/src/components/layout/Footer.tsx`: add a list item after the irradiance line:

```tsx
            <li>
              Stromverbrauch:{' '}
              <a
                className="underline hover:text-white"
                href="https://schwabmuenchen.de/wp-content/uploads/2025/06/550629_bifa_iENP_KWP_LechWertach_Gem-einden_Gemeindeteil-Schwabmuenchen.pdf"
              >
                Energienutzungsplan Lech-Wertach
              </a>{' '}
              (bifa Umweltinstitut, 2025); Lastprofile:{' '}
              <a className="underline hover:text-white" href="https://www.bdew.de/energie/standardlastprofile-strom/">
                BDEW
              </a>
            </li>
```

- [ ] **Step 7: Run all frontend checks**

Run: `cd frontend && npx tsc --noEmit && npx vitest run --coverage`
Expected: PASS, coverage ≥ 80 %. (In the sandbox `tsc` runs via the Linux binary in `/tmp/tsbin`; Vitest only
in CI or the Docker setup.)

- [ ] **Step 8: Commit**

```bash
git add frontend/src
git commit -m "feat(ui): show the self-sufficiency rate in hero, tiles and about page"
```

---

### Task 6: Finish

**Files:**
- Modify: `docs/PLAN.md` (tick „Eigenversorgungsquote“)

- [ ] **Step 1: Full verification**

Run:
```bash
vendor/bin/mago lint && vendor/bin/mago analyze
DATABASE_URL="sqlite:///%kernel.project_dir%/var/test.db" vendor/bin/phpunit --coverage-text | tail -20
git status --short   # the Excel file must not appear; var/ is ignored
```
Expected: all green, backend coverage ≥ 80 %.

- [ ] **Step 2: Tick the plan item and commit**

In `docs/PLAN.md` change `- [ ] **Eigenversorgungsquote:**` to `- [x] **Eigenversorgungsquote:**`.

```bash
git add docs/PLAN.md
git commit -m "docs: mark the self-sufficiency rate as done"
```
