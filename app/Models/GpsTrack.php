<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'attendance_legacy_id', 'tanggal', 'username', 'nama_sales', 'status_koneksi',
    'last_sync', 'total_titik', 'total_jarak_km', 'waypoints',
])]
class GpsTrack extends Model
{
    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'last_sync' => 'datetime',
            'total_titik' => 'integer',
            'total_jarak_km' => 'decimal:3',
            'waypoints' => 'array',
        ];
    }
}
