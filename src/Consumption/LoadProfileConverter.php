<?php

declare(strict_types=1);

namespace App\Consumption;

use RuntimeException;

/**
 * Reads H25 and G25 from the BDEW Excel file „Repräsentative Profile BDEW H25 G25 L25 P25 S25“ (published
 * 18.03.2025). Dev-time only: the result is written to config/load-profiles/bdew-2025.json.
 */
final class LoadProfileConverter
{
    public const array PROFILES = ['H25', 'G25'];
    private const int FIRST_ROW = 5;
    private const int LABEL_ROW = 4;
    private const int FIRST_COLUMN = 2; // C

    public function __construct(
        private readonly XlsxReader $reader = new XlsxReader(),
    ) {}

    /**
     * @return array<string, array<int, array<string, list<float>>>> profile => month => day type => 96 values
     */
    public function convert(string $xlsxPath): array
    {
        $profiles = [];
        foreach ($this->reader->read($xlsxPath, self::PROFILES) as $profile => $cells) {
            $profiles[$profile] = $this->sheet($cells, $profile);
        }

        return $profiles;
    }

    /**
     * @param array<string, ?string> $cells
     *
     * @return array<int, array<string, list<float>>>
     */
    private function sheet(array $cells, string $profile): array
    {
        $types = array_map(
            static fn(DayType $type): string => $type->value,
            [DayType::Saturday, DayType::Holiday, DayType::Workday],
        );
        $result = [];
        for ($column = 0; $column < 36; ++$column) {
            $letter = self::letter($column + self::FIRST_COLUMN);
            $type = $types[$column % 3];
            if (($cells[$letter . self::LABEL_ROW] ?? null) !== $type) {
                throw new RuntimeException(sprintf(
                    '%s: expected day type %s in %s%d',
                    $profile,
                    $type,
                    $letter,
                    self::LABEL_ROW,
                ));
            }
            $month = intdiv($column, 3) + 1;
            for ($slot = 0; $slot < 96; ++$slot) {
                $raw = $cells[$letter . (self::FIRST_ROW + $slot)] ?? null;
                if (!is_numeric($raw)) {
                    throw new RuntimeException(sprintf(
                        '%s: no number in %s%d',
                        $profile,
                        $letter,
                        self::FIRST_ROW + $slot,
                    ));
                }
                $result[$month][$type][] = round((float) $raw, 4);
            }
        }

        return $result;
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
