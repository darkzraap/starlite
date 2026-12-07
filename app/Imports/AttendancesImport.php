<?php

namespace App\Imports;

use App\Imports\Concerns\LinksUsers;
use App\Models\Attendance;
use Illuminate\Database\Eloquent\Model;

class AttendancesImport extends ImportTarget
{
    use LinksUsers;

    public function key(): string
    {
        return 'attendances';
    }

    public function label(): string
    {
        return 'Absensi';
    }

    public function sheetName(): string
    {
        return 'ABSENSI';
    }

    public function description(): string
    {
        return 'Riwayat clock-in dan clock-out. Link foto Google Drive disimpan apa adanya.';
    }

    public function dependencyNote(): ?string
    {
        return 'Impor Akun lebih dulu supaya setiap baris tertaut ke akun sales-nya.';
    }

    public function boot(): void
    {
        $this->loadUserIds();
    }

    public function columns(): array
    {
        return [
            new Column('ID_Absen', required: true, note: 'Kunci pencocokan.'),
            new Column('Tanggal', required: true),
            new Column('Username', required: true),
            new Column('Nama_Sales'),
            new Column('Status_Sales'),
            new Column('Provinsi'),
            new Column('Stasiun'),
            new Column('Jam_In'),
            new Column('Status_In'),
            new Column('Koordinat_In'),
            new Column('Maps_In'),
            new Column('Foto_In'),
            new Column('Jam_Out'),
            new Column('Status_Out'),
            new Column('Koordinat_Out'),
            new Column('Maps_Out'),
            new Column('Foto_Out'),
            new Column('Stasiun_In'),
            new Column('Target_Visit'),
            new Column('Visit_Kemana_In'),
            new Column('Target_Closing_HC'),
            new Column('Stasiun_Out'),
            new Column('Visit_Kemana_Out'),
            new Column('Aktual_WO'),
            new Column('Aktual_HC'),
            new Column('Pending_WO'),
            new Column('CID_List'),
        ];
    }

    public function previewColumns(): array
    {
        return ['ID_Absen', 'Tanggal', 'Username', 'Nama_Sales', 'Jam_In', 'Status_In', 'Jam_Out'];
    }

    public function parse(RowContext $row): ?array
    {
        $attributes = [
            'legacy_id' => $row->text('ID_Absen', required: true, max: 40),
            'tanggal' => $row->date('Tanggal', required: true),
            'username' => $row->text('Username', required: true, max: 60),
            'nama_sales' => $row->text('Nama_Sales'),
            'status_sales' => $row->text('Status_Sales', max: 40),
            'provinsi' => $row->text('Provinsi', max: 100),
            'stasiun' => $row->text('Stasiun'),
            'jam_in' => $row->time('Jam_In'),
            'status_in' => $row->text('Status_In', max: 30),
            'koordinat_in' => $row->text('Koordinat_In', max: 80),
            'maps_in' => $row->longText('Maps_In'),
            'foto_in' => $row->longText('Foto_In'),
            'jam_out' => $row->time('Jam_Out'),
            'status_out' => $row->text('Status_Out', max: 30),
            'koordinat_out' => $row->text('Koordinat_Out', max: 80),
            'maps_out' => $row->longText('Maps_Out'),
            'foto_out' => $row->longText('Foto_Out'),
            'stasiun_in' => $row->longText('Stasiun_In'),
            'target_visit' => $row->count('Target_Visit'),
            'visit_kemana_in' => $row->longText('Visit_Kemana_In'),
            'target_closing_hc' => $row->count('Target_Closing_HC'),
            'stasiun_out' => $row->longText('Stasiun_Out'),
            'visit_kemana_out' => $row->longText('Visit_Kemana_Out'),
            'aktual_wo' => $row->count('Aktual_WO'),
            'aktual_hc' => $row->count('Aktual_HC'),
            'pending_wo' => $row->count('Pending_WO'),
            'cid_list' => $row->longText('CID_List'),
        ];

        if ($row->failed()) {
            return null;
        }

        $attributes['user_id'] = $this->userIdFor($attributes['username']);
        if ($attributes['user_id'] === null) {
            $row->warnings[] = "Akun \"{$attributes['username']}\" belum ada, baris disimpan tanpa tautan akun";
        }
        if ($attributes['jam_in'] === null) {
            $row->warnings[] = 'Jam_In kosong';
        }

        return $attributes;
    }

    public function rowKey(array $attributes): string
    {
        return $attributes['legacy_id'];
    }

    public function findExisting(array $attributes): ?Model
    {
        return Attendance::query()->where('legacy_id', $attributes['legacy_id'])->first();
    }

    public function save(array $attributes, ?Model $existing): void
    {
        ($existing ?? new Attendance)->fill($attributes)->save();
    }
}
