<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'legacy_id', 'user_id', 'tanggal', 'username', 'nama_sales', 'status_sales', 'provinsi', 'stasiun',
    'jam_in', 'status_in', 'koordinat_in', 'maps_in', 'foto_in',
    'jam_out', 'status_out', 'koordinat_out', 'maps_out', 'foto_out',
    'stasiun_in', 'target_visit', 'visit_kemana_in', 'target_closing_hc',
    'stasiun_out', 'visit_kemana_out', 'aktual_wo', 'aktual_hc', 'pending_wo', 'cid_list',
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
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
