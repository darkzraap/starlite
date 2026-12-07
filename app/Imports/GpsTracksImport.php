<?php

namespace App\Imports;

use App\Models\GpsTrack;
use Illuminate\Database\Eloquent\Model;

class GpsTracksImport extends ImportTarget
{
    public function key(): string
    {
        return 'gps-tracks';
    }

    public function label(): string
    {
        return 'Jejak GPS';
    }

    public function sheetName(): string
    {
        return 'GPS_TRACKS';
    }

    public function description(): string
    {
        return 'Rute perjalanan sales per absen. Kolom Waypoints_JSON harus berisi daftar titik JSON.';
    }

    public function dependencyNote(): ?string
    {
        return 'Sebaiknya impor Absensi lebih dulu supaya setiap rute punya data absennya.';
    }

    public function columns(): array
    {
        return [
            new Column('ID_Absen', required: true, note: 'Bersama Username menjadi kunci pencocokan.'),
            new Column('Tanggal'),
            new Column('Username', required: true),
            new Column('Nama_Sales'),
            new Column('Status_Koneksi'),
            new Column('Last_Sync'),
            new Column('Total_Titik', note: 'Kalau kosong, dihitung dari Waypoints_JSON.'),
            new Column('Total_Jarak_KM'),
            new Column('Waypoints_JSON'),
        ];
    }

    public function previewColumns(): array
    {
        return ['ID_Absen', 'Tanggal', 'Username', 'Status_Koneksi', 'Total_Titik', 'Total_Jarak_KM'];
    }

    public function parse(RowContext $row): ?array
    {
        $attributes = [
            'attendance_legacy_id' => $row->text('ID_Absen', required: true, max: 40),
            'tanggal' => $row->date('Tanggal'),
            'username' => $row->text('Username', required: true, max: 60),
            'nama_sales' => $row->text('Nama_Sales'),
            'status_koneksi' => $row->text('Status_Koneksi', max: 30),
            'last_sync' => $row->dateTime('Last_Sync'),
            'total_titik' => $row->count('Total_Titik'),
            'total_jarak_km' => $row->number('Total_Jarak_KM') ?? 0,
            'waypoints' => [],
        ];

        $json = trim($row->raw('Waypoints_JSON'));
        if ($json !== '') {
            $points = json_decode($json, true);
            if (! is_array($points) || ! array_is_list($points)) {
                $row->errors[] = 'Waypoints_JSON bukan daftar JSON yang valid';
            } else {
                $attributes['waypoints'] = $points;
            }
        }

        if ($row->failed()) {
            return null;
        }

        $attributes['total_titik'] ??= count($attributes['waypoints']);

        return $attributes;
    }

    public function rowKey(array $attributes): string
    {
        return $attributes['attendance_legacy_id'].'|'.strtolower($attributes['username']);
    }

    public function findExisting(array $attributes): ?Model
    {
        return GpsTrack::query()
            ->where('attendance_legacy_id', $attributes['attendance_legacy_id'])
            ->whereRaw('LOWER(username) = ?', [strtolower($attributes['username'])])
            ->first();
    }

    public function save(array $attributes, ?Model $existing): void
    {
        ($existing ?? new GpsTrack)->fill($attributes)->save();
    }
}
