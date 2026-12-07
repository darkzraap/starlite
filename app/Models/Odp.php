<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['station_id', 'kode', 'odc', 'status', 'kota', 'kecamatan', 'kelurahan', 'latitude', 'longitude', 'keterangan', 'link_maps'])]
class Odp extends Model
{
    /** Satu ODC menghasilkan paling banyak 4 ODP. */
    public const MAX_PER_ODC = 4;

    /** Satu ODP punya 1 sampai 8 port. */
    public const MAX_PORTS = 8;

    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float'];
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class);
    }

    public function ports(): HasMany
    {
        return $this->hasMany(OdpPort::class);
    }

    /** Link dari file, atau dibentuk dari koordinat bila link kosong. */
    public function mapsUrl(): ?string
    {
        if ($this->link_maps) {
            return $this->link_maps;
        }

        return $this->latitude !== null && $this->longitude !== null
            ? "https://www.google.com/maps?q={$this->latitude},{$this->longitude}"
            : null;
    }
}
