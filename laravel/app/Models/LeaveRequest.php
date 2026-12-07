<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'legacy_id', 'user_id', 'diajukan_pada', 'username', 'nama_sales', 'pic', 'stasiun', 'provinsi',
    'tanggal_izin', 'jumlah_hari', 'jenis', 'keterangan', 'status',
    'diproses_oleh', 'diproses_pada', 'catatan', 'riwayat',
])]
class LeaveRequest extends Model
{
    public const STATUSES = ['Pending', 'Approved', 'Rejected', 'Cancelled'];

    public const JENIS = ['Izin Pribadi', 'Sakit', 'Cuti', 'Keperluan Keluarga', 'Lainnya'];

    protected function casts(): array
    {
        return [
            'diajukan_pada' => 'datetime',
            'diproses_pada' => 'datetime',
            'tanggal_izin' => 'array',
            'jumlah_hari' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
