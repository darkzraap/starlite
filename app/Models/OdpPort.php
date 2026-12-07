<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['odp_id', 'port', 'status', 'id_pelanggan', 'sn_ont', 'remark'])]
class OdpPort extends Model
{
    public const STATUSES = ['Terisi', 'Kosong', 'Isolir', 'Dismantle'];

    protected function casts(): array
    {
        return ['port' => 'integer'];
    }

    public function odp(): BelongsTo
    {
        return $this->belongsTo(Odp::class);
    }
}
