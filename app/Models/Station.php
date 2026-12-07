<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['legacy_id', 'kota', 'nama'])]
class Station extends Model
{
    public function odps(): HasMany
    {
        return $this->hasMany(Odp::class);
    }
}
