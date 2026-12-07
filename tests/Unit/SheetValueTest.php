<?php

namespace Tests\Unit;

use App\Support\InvalidValue;
use App\Support\SheetValue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SheetValueTest extends TestCase
{
    public static function dates(): array
    {
        return [
            'iso' => ['2026-11-03', '2026-11-03'],
            'apostrof sheet' => ["'2026-11-03", '2026-11-03'],
            'iso dengan jam' => ['2026-11-03T00:00:00.000Z', '2026-11-03'],
            'd/m/Y' => ['03/11/2026', '2026-11-03'],
            'm/d/Y saat hari > 12' => ['11/23/2026', '2026-11-23'],
            'Y/m/d' => ['2026/1/5', '2026-01-05'],
        ];
    }

    #[DataProvider('dates')]
    public function test_dates(string $input, string $expected): void
    {
        $this->assertSame($expected, SheetValue::date($input));
    }

    public function test_invalid_date_throws(): void
    {
        $this->expectException(InvalidValue::class);
        SheetValue::date('31/02/2026');
    }

    public function test_times(): void
    {
        $this->assertSame('08:05:00', SheetValue::time('8:05'));
        $this->assertSame('08:05:12', SheetValue::time("'08:05:12"));
        $this->assertSame('17:30:00', SheetValue::time('17.30'));
        $this->assertSame('08:05:00', SheetValue::time('1899-12-30 08:05:00'));
        $this->assertSame('09:00', SheetValue::hourMinute('9:00'));
        $this->assertNull(SheetValue::time(''));
    }

    public function test_numbers_accept_indonesian_format(): void
    {
        $this->assertSame(1.25, SheetValue::number('1,25'));
        $this->assertSame(1234.5, SheetValue::number('1.234,5'));
        $this->assertSame(1234.5, SheetValue::number('1,234.5'));
        $this->assertSame(3, SheetValue::count('3'));
        $this->assertNull(SheetValue::count(' '));
    }

    public function test_count_rejects_fraction(): void
    {
        $this->expectException(InvalidValue::class);
        SheetValue::count('2,5');
    }

    public function test_date_list_is_sorted_and_unique(): void
    {
        $this->assertSame(['2026-11-03', '2026-11-04'], SheetValue::dateList('2026-11-04, 03/11/2026, 2026-11-04'));
    }

    public function test_date_time(): void
    {
        $this->assertSame('2026-11-03 08:01:02', SheetValue::dateTime("'2026-11-03 08:01:02"));
        $this->assertSame('2026-11-03 00:00:00', SheetValue::dateTime('2026-11-03'));
    }
}
