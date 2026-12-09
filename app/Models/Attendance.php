<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

#[Fillable([
    'legacy_id', 'user_id', 'tanggal', 'username', 'nama_sales', 'status_sales', 'provinsi', 'stasiun',
    'jam_in', 'status_in', 'koordinat_in', 'maps_in', 'foto_in',
    'jam_out', 'status_out', 'koordinat_out', 'maps_out', 'foto_out',
    'stasiun_in', 'target_visit', 'visit_kemana_in', 'target_closing_hc',
    'stasiun_out', 'visit_kemana_out', 'aktual_wo', 'aktual_hc', 'pending_wo', 'cid_list',
    'odp_skip_reason', 'odp_skip_at', 'aktual_ditolak', 'late_out_reason', 'late_out_at',
])]
class Attendance extends Model
{
    /** status_out untuk clock-out yang baru dikirim di hari berikutnya. */
    public const OUT_LATE = 'Susulan';

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'target_visit' => 'integer',
            'target_closing_hc' => 'integer',
            'aktual_wo' => 'integer',
            'aktual_hc' => 'integer',
            'pending_wo' => 'integer',
            'aktual_ditolak' => 'integer',
            'odp_skip_at' => 'datetime',
            'late_out_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function odpVisits(): HasMany
    {
        return $this->hasMany(AttendanceOdp::class)->orderBy('id');
    }

    /** @return Collection<int, AttendanceOdp> ODP yang dipilih saat clock-in, termasuk yang kemudian dihapus. */
    public function odpPlan(): Collection
    {
        return $this->odpVisits->where('planned', true)->values();
    }

    /** @return Collection<int, AttendanceOdp> daftar kunjungan saat ini: plan yang tidak dihapus ditambah ODP tambahan. */
    public function odpActive(): Collection
    {
        return $this->odpVisits->filter(fn (AttendanceOdp $v) => $v->isActive())->values();
    }

    /** @return Collection<int, AttendanceOdp> nilai aktual: kunjungan yang evidence-nya sudah terkirim. */
    public function odpDone(): Collection
    {
        return $this->odpActive()->filter(fn (AttendanceOdp $v) => $v->hasEvidence())->values();
    }

    /** @return Collection<int, OdpHouse> rumah yang dicatat di ODP dalam daftar kunjungan. */
    public function odpHouses(): Collection
    {
        return $this->odpActive()->flatMap(fn (AttendanceOdp $v) => $v->houses)->values();
    }

    /**
     * Jumlah rumah per hasil. Sumber angka aktual WO, HC, dan ditolak sejak clock-out tidak lagi diketik.
     *
     * @return array{rumah: int, wo: int, hc: int, ditolak: int, tidak_berminat: int, prospek: int}
     */
    public function houseCounts(): array
    {
        $houses = $this->odpHouses();

        return [
            'rumah' => $houses->count(),
            'wo' => $houses->where('hasil', OdpHouse::WO)->count(),
            'hc' => $houses->where('hasil', OdpHouse::HC)->count(),
            'ditolak' => $houses->where('hasil', OdpHouse::DITOLAK)->count(),
            'tidak_berminat' => $houses->where('tolak', OdpHouse::TIDAK_BERMINAT)->count(),
            'prospek' => $houses->where('tolak', OdpHouse::PROSPEK)->count(),
        ];
    }

    /** Clock-out dikirim di hari berikutnya karena sales lupa clock-out. */
    public function isLateOut(): bool
    {
        return $this->status_out === self::OUT_LATE;
    }
}
