<?php

namespace App\Imports;

use App\Imports\Concerns\LinksUsers;
use App\Models\LeaveRequest;
use Illuminate\Database\Eloquent\Model;

class LeaveRequestsImport extends ImportTarget
{
    use LinksUsers;

    public function key(): string
    {
        return 'leave-requests';
    }

    public function label(): string
    {
        return 'Izin';
    }

    public function sheetName(): string
    {
        return 'IZIN';
    }

    public function description(): string
    {
        return 'Pengajuan izin dan cuti sales beserta status persetujuan PIC.';
    }

    public function dependencyNote(): ?string
    {
        return 'Impor Akun lebih dulu supaya setiap pengajuan tertaut ke akun sales-nya.';
    }

    public function boot(): void
    {
        $this->loadUserIds();
    }

    public function columns(): array
    {
        return [
            new Column('ID_Izin', required: true, note: 'Kunci pencocokan.'),
            new Column('Diajukan_Pada'),
            new Column('Username', required: true),
            new Column('Nama_Sales'),
            new Column('PIC'),
            new Column('Stasiun'),
            new Column('Provinsi'),
            new Column('Tanggal_Izin', required: true, note: 'Beberapa tanggal dipisah koma.'),
            new Column('Jumlah_Hari', note: 'Dihitung ulang dari Tanggal_Izin.'),
            new Column('Jenis_Izin'),
            new Column('Keterangan'),
            new Column('Status', note: implode(', ', LeaveRequest::STATUSES).'. Kosong dianggap Pending.'),
            new Column('Diproses_Oleh'),
            new Column('Diproses_Pada'),
            new Column('Catatan'),
            new Column('Riwayat'),
        ];
    }

    public function previewColumns(): array
    {
        return ['ID_Izin', 'Username', 'Tanggal_Izin', 'Jenis_Izin', 'Status'];
    }

    public function parse(RowContext $row): ?array
    {
        $attributes = [
            'legacy_id' => $row->text('ID_Izin', required: true, max: 40),
            'diajukan_pada' => $row->dateTime('Diajukan_Pada'),
            'username' => $row->text('Username', required: true, max: 60),
            'nama_sales' => $row->text('Nama_Sales'),
            'pic' => $row->text('PIC'),
            'stasiun' => $row->text('Stasiun'),
            'provinsi' => $row->text('Provinsi', max: 100),
            'tanggal_izin' => $row->dateList('Tanggal_Izin', required: true),
            'jenis' => $row->text('Jenis_Izin', max: 60) ?? 'Izin Pribadi',
            'keterangan' => $row->longText('Keterangan'),
            'status' => null,
            'diproses_oleh' => $row->text('Diproses_Oleh'),
            'diproses_pada' => $row->dateTime('Diproses_Pada'),
            'catatan' => $row->longText('Catatan'),
            'riwayat' => $row->longText('Riwayat'),
        ];

        $status = $row->text('Status') ?? 'Pending';
        $attributes['status'] = collect(LeaveRequest::STATUSES)->first(fn ($s) => strcasecmp($s, $status) === 0);
        if ($attributes['status'] === null) {
            $row->errors[] = "Status \"{$status}\" tidak dikenal (pilihan: ".implode(', ', LeaveRequest::STATUSES).')';
        }

        $declared = $row->count('Jumlah_Hari');

        if ($row->failed()) {
            return null;
        }

        $attributes['jumlah_hari'] = count($attributes['tanggal_izin']);
        if ($declared !== null && $declared !== $attributes['jumlah_hari']) {
            $row->warnings[] = "Jumlah_Hari tertulis {$declared}, dihitung {$attributes['jumlah_hari']} dari Tanggal_Izin";
        }

        $attributes['user_id'] = $this->userIdFor($attributes['username']);
        if ($attributes['user_id'] === null) {
            $row->warnings[] = "Akun \"{$attributes['username']}\" belum ada, baris disimpan tanpa tautan akun";
        }

        return $attributes;
    }

    public function rowKey(array $attributes): string
    {
        return $attributes['legacy_id'];
    }

    public function findExisting(array $attributes): ?Model
    {
        return LeaveRequest::query()->where('legacy_id', $attributes['legacy_id'])->first();
    }

    public function save(array $attributes, ?Model $existing): void
    {
        ($existing ?? new LeaveRequest)->fill($attributes)->save();
    }
}
