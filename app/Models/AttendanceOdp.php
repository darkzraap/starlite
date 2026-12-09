<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu ODP dalam kunjungan sales pada satu absensi.
 * planned: dipilih saat clock-in. removed_at: dihapus sales dari daftar kunjungan.
 * evidence_at: foto dan lokasi di dekat ODP sudah terkirim (atau dicatat Admin lewat absen manual).
 * ports: salinan status tiap port ODP saat evidence dikirim.
 * houses: rumah yang dikunjungi di sekitar ODP ini, dicatat setelah evidence terkirim.
 */
#[Fillable([
    'attendance_id', 'odp_id', 'kode', 'stasiun', 'odp_lat', 'odp_lng', 'planned', 'removed_at',
    'foto', 'lat', 'lng', 'jarak_m', 'evidence_at', 'manual', 'ports',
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
            'ports' => 'array',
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

    public function houses(): HasMany
    {
        return $this->hasMany(OdpHouse::class)->orderBy('id');
    }

    public function isActive(): bool
    {
        return $this->removed_at === null;
    }

    public function hasEvidence(): bool
    {
        return $this->evidence_at !== null;
    }

    /**
     * Jumlah port per status dari salinan saat evidence, urut sesuai daftar status ODP.
     *
     * @return array<string, int>
     */
    public function portCounts(): array
    {
        $counts = collect($this->ports ?? [])->countBy('status');

        return collect(OdpPort::STATUSES)->merge($counts->keys())->unique()
            ->mapWithKeys(fn (string $s) => [$s => (int) ($counts[$s] ?? 0)])
            ->filter()->all();
    }

    /** Ringkasan satu baris, mis. "P1 Terisi, P2 Kosong". */
    public function portSummary(): ?string
    {
        return $this->ports
            ? collect($this->ports)->map(fn (array $p) => 'P'.$p['port'].' '.$p['status'])->implode(', ')
            : null;
    }

    /** Status untuk ditampilkan. $closed: absensinya sudah clock-out, jadi yang tanpa evidence berarti tidak dikunjungi. */
    public function statusLabel(bool $closed): string
    {
        return match (true) {
            ! $this->isActive() => 'Dihapus dari kunjungan',
            $this->hasEvidence() => 'Dikunjungi',
            $closed => 'Tidak dikunjungi',
            default => 'Belum ada evidence',
        };
    }
}
