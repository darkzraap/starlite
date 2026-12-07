<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['key', 'value'])]
class Setting extends Model
{
    public const MAX_CLOCK_IN = 'MAX_CLOCK_IN';

    public const MIN_CLOCK_OUT = 'MIN_CLOCK_OUT';

    /** Jarak maksimal (meter) posisi sales dari titik ODP saat mengirim evidence. */
    public const ODP_RADIUS = 'ODP_RADIUS';

    /** Nilai bawaan aplikasi lama bila sheet SETTINGS kosong. */
    public const DEFAULTS = [
        self::MAX_CLOCK_IN => '09:00',
        self::MIN_CLOCK_OUT => '18:00',
        self::ODP_RADIUS => '100',
    ];

    public static function value(string $key): ?string
    {
        return static::query()->where('key', $key)->value('value') ?? (self::DEFAULTS[$key] ?? null);
    }

    public static function put(string $key, ?string $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
