<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu ODP dalam kunjungan sales pada satu absensi.
 * planned: dipilih saat clock-in. removed_at: dihapus sales dari daftar kunjungan.
 * evidence_at: foto dan lokasi di dekat ODP sudah terkirim (atau dicatat Admin lewat absen manual).
 */
#[Fillable([
    'attendance_id', 'odp_id', 'kode', 'stasiun', 'odp_lat', 'odp_lng', 'planned', 'removed_at',
    'foto', 'lat', 'lng', 'jarak_m', 'evidence_at', 'manual',
])]
class AttendanceOdp extends Model
{
    protected function casts(): array
    {
        return [
            'planned' => 'boolean',
            'manual' => 'boolean',
            'removed_at' => 'datetime',
            'evidence_at' => 'datetime',
            'odp_lat' => 'float',
            'odp_lng' => 'float',
            'lat' => 'float',
            'lng' => 'float',
            'jarak_m' => 'integer',
        ];
    }

    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }

    public function odp(): BelongsTo
    {
        return $this->belongsTo(Odp::class);
    }

    public function isActive(): bool
    {
        return $this->removed_at === null;
    }

    public function hasEvidence(): bool
    {
        return $this->evidence_at !== null;
    }
}
