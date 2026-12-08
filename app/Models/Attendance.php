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
    'odp_skip_reason', 'odp_skip_at',
])]
class Attendance extends Model
{
    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'target_visit' => 'integer',
            'target_closing_hc' => 'integer',
            'aktual_wo' => 'integer',
            'aktual_hc' => 'integer',
            'pending_wo' => 'integer',
            'odp_skip_at' => 'datetime',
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

    /**
     * Syarat clock-out soal ODP sudah terpenuhi: tidak ada rencana ODP, minimal 1 ODP ber-evidence,
     * atau sales mengisi alasan tidak mengunjungi ODP.
     */
    public function odpSettled(): bool
    {
        return $this->odpVisits->isEmpty() || $this->odpDone()->isNotEmpty() || filled($this->odp_skip_reason);
    }

    /** @return Collection<int, AttendanceOdp> nilai aktual: kunjungan yang evidence-nya sudah terkirim. */
    public function odpDone(): Collection
    {
        return $this->odpActive()->filter(fn (AttendanceOdp $v) => $v->hasEvidence())->values();
    }
}
