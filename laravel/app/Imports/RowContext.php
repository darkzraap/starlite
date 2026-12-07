<?php

namespace App\Imports;

use App\Support\InvalidValue;
use App\Support\SheetValue;

/**
 * Akses sel satu baris CSV berdasarkan nama kolom, sambil mengumpulkan semua kesalahan
 * baris tersebut (bukan berhenti di kesalahan pertama), supaya admin bisa memperbaiki sekaligus.
 */
final class RowContext
{
    /** @var list<string> */
    public array $errors = [];

    /** @var list<string> */
    public array $warnings = [];

    /** @param array<string, string> $cells kolom resmi => isi sel mentah */
    public function __construct(public readonly int $line, private readonly array $cells) {}

    public function raw(string $column): string
    {
        return (string) ($this->cells[$column] ?? '');
    }

    public function text(string $column, bool $required = false, int $max = 255): ?string
    {
        $value = $this->read($column, SheetValue::text(...), $required);
        if ($value !== null && mb_strlen($value) > $max) {
            $this->errors[] = "{$column}: maksimal {$max} karakter";

            return null;
        }

        return $value;
    }

    public function longText(string $column): ?string
    {
        return $this->read($column, SheetValue::text(...), false);
    }

    public function date(string $column, bool $required = false): ?string
    {
        return $this->read($column, SheetValue::date(...), $required);
    }

    public function time(string $column, bool $required = false): ?string
    {
        return $this->read($column, SheetValue::time(...), $required);
    }

    public function dateTime(string $column, bool $required = false): ?string
    {
        return $this->read($column, SheetValue::dateTime(...), $required);
    }

    public function number(string $column, bool $required = false): ?float
    {
        return $this->read($column, SheetValue::number(...), $required);
    }

    public function count(string $column, bool $required = false): ?int
    {
        return $this->read($column, SheetValue::count(...), $required);
    }

    /** @return list<string> */
    public function dateList(string $column, bool $required = false): array
    {
        return $this->read($column, SheetValue::dateList(...), $required) ?? [];
    }

    public function failed(): bool
    {
        return $this->errors !== [];
    }

    private function read(string $column, callable $parser, bool $required): mixed
    {
        try {
            $value = $parser($this->raw($column));
        } catch (InvalidValue $e) {
            $this->errors[] = "{$column}: {$e->getMessage()}";

            return null;
        }

        if ($required && ($value === null || $value === [])) {
            $this->errors[] = "{$column} wajib diisi";
        }

        return $value === [] ? null : $value;
    }
}
