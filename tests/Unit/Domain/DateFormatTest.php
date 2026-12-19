<?php

namespace Tests\Unit\Domain;

use App\Domain\DateFormat;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DateFormatTest extends TestCase
{
    /**
     * @return array<string, array{DateFormat, string, string|null}>
     */
    public static function inputs(): array
    {
        $dmy = DateFormat::DayMonthYear;
        $ymd = DateFormat::YearMonthDay;
        $mdy = DateFormat::MonthDayYear;

        return [
            'dd/mm/yyyy' => [$dmy, '19/12/2026', '2026-12-19'],
            'dd/mm/yyyy, one-digit day and month' => [$dmy, '1/2/2026', '2026-02-01'],
            'dd/mm/yyyy, points' => [$dmy, '19.12.2026', '2026-12-19'],
            'dd/mm/yyyy, dashes' => [$dmy, '19-12-2026', '2026-12-19'],
            'dd/mm/yyyy, no separators' => [$dmy, '19122026', '2026-12-19'],
            'dd/mm/yyyy, spaces around' => [$dmy, ' 19/12/2026 ', '2026-12-19'],
            'dd/mm/yyyy, an ISO date' => [$dmy, '2026-12-19', '2026-12-19'],
            'dd/mm/yyyy, read as mm/dd' => [$dmy, '12/19/2026', null],
            'dd/mm/yyyy, 31 February' => [$dmy, '31/02/2026', null],
            'dd/mm/yyyy, 29 February in a leap year' => [$dmy, '29/02/2028', '2028-02-29'],
            'dd/mm/yyyy, 29 February otherwise' => [$dmy, '29/02/2026', null],
            'dd/mm/yyyy, two-digit year' => [$dmy, '19/12/26', null],
            'dd/mm/yyyy, year 0' => [$dmy, '01/01/0000', null],
            'dd/mm/yyyy, unfinished' => [$dmy, '19/12/', null],
            'yyyy-mm-dd' => [$ymd, '2026-12-19', '2026-12-19'],
            'yyyy-mm-dd, slashes' => [$ymd, '2026/12/19', '2026-12-19'],
            'yyyy-mm-dd, one-digit month and day' => [$ymd, '2026-2-1', '2026-02-01'],
            'yyyy-mm-dd, no separators' => [$ymd, '20261219', '2026-12-19'],
            'yyyy-mm-dd, day first' => [$ymd, '19/12/2026', null],
            'yyyy-mm-dd, unfinished without separators' => [$ymd, '202612', null],
            'yyyy-mm-dd, seven digits' => [$ymd, '2026121', null],
            'yyyy-mm-dd, 31 April' => [$ymd, '2026-04-31', null],
            'mm/dd/yyyy' => [$mdy, '12/19/2026', '2026-12-19'],
            'mm/dd/yyyy, no separators' => [$mdy, '12192026', '2026-12-19'],
            'mm/dd/yyyy, an ISO date' => [$mdy, '2026-12-19', '2026-12-19'],
            'mm/dd/yyyy, read as dd/mm' => [$mdy, '19/12/2026', null],
            'mm/dd/yyyy, 31 February' => [$mdy, '02/31/2026', null],
            'empty' => [$dmy, '', null],
            'letters' => [$dmy, 'tomorrow', null],
        ];
    }

    #[DataProvider('inputs')]
    public function test_it_parses_a_typed_date_in_its_format(DateFormat $format, string $input, ?string $expected): void
    {
        $this->assertSame($expected, $format->parse($input));
    }

    public function test_it_formats_a_date(): void
    {
        $date = new DateTimeImmutable('2026-02-01 23:30:00');

        $this->assertSame('01/02/2026', DateFormat::DayMonthYear->format($date));
        $this->assertSame('2026-02-01', DateFormat::YearMonthDay->format($date));
        $this->assertSame('02/01/2026', DateFormat::MonthDayYear->format($date));
    }

    public function test_it_rewrites_a_typed_date_in_its_format_and_leaves_anything_else_trimmed(): void
    {
        $this->assertSame('01/02/2026', DateFormat::DayMonthYear->normalize('1.2.2026'));
        $this->assertSame('02/01/2026', DateFormat::MonthDayYear->normalize('2026-02-01'));
        $this->assertSame('31/02/2026', DateFormat::DayMonthYear->normalize(' 31/02/2026 '));
    }

    public function test_to_iso_refuses_what_isnt_a_date(): void
    {
        $this->assertSame('2026-12-19', DateFormat::DayMonthYear->toIso('19/12/2026'));

        $this->expectException(InvalidArgumentException::class);

        DateFormat::DayMonthYear->toIso('31/02/2026');
    }
}
