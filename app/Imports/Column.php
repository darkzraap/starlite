<?php

namespace App\Imports;

/** Satu kolom yang dikenali sebuah target impor. Nama mengikuti header sheet lama. */
final class Column
{
    /** @param list<string> $aliases header lain yang diterima, mis. "Nama" untuk "Nama_Sales" */
    public function __construct(
        public readonly string $name,
        public readonly bool $required = false,
        public readonly string $note = '',
        public readonly array $aliases = [],
    ) {}

    public static function normalize(string $header): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower($header));
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_map(self::normalize(...), [$this->name, ...$this->aliases]);
    }
}
