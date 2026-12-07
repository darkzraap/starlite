<?php

namespace App\Imports;

use App\Models\Setting;
use Illuminate\Database\Eloquent\Model;

class SettingsImport extends ImportTarget
{
    public function key(): string
    {
        return 'settings';
    }

    public function label(): string
    {
        return 'Jam Kerja';
    }

    public function sheetName(): string
    {
        return 'SETTINGS';
    }

    public function description(): string
    {
        return 'Batas jam clock-in (MAX_CLOCK_IN) dan jam minimal clock-out (MIN_CLOCK_OUT).';
    }

    public function columns(): array
    {
        return [
            new Column('Key', required: true, note: 'MAX_CLOCK_IN atau MIN_CLOCK_OUT'),
            new Column('Value', required: true, note: 'Format jam, mis. 09:00'),
            new Column('Updated_At', note: 'Diabaikan.'),
        ];
    }

    public function previewColumns(): array
    {
        return ['Key', 'Value'];
    }

    public function parse(RowContext $row): ?array
    {
        $key = $row->text('Key', required: true);
        if ($key !== null) {
            $key = strtoupper($key);
            if (! array_key_exists($key, Setting::DEFAULTS)) {
                $row->errors[] = "Key \"{$key}\" tidak dipakai aplikasi";
            }
        }

        $parsed = $row->time('Value', required: true);

        return $row->failed() ? null : ['key' => $key, 'value' => substr($parsed, 0, 5)];
    }

    public function rowKey(array $attributes): string
    {
        return $attributes['key'];
    }

    public function findExisting(array $attributes): ?Model
    {
        return Setting::query()->where('key', $attributes['key'])->first();
    }

    public function save(array $attributes, ?Model $existing): void
    {
        ($existing ?? new Setting)->fill($attributes)->save();
    }
}
