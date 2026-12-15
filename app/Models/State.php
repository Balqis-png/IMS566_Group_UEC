<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;

class State extends Model
{
    protected $fillable = [
        'name',
        'code',
        'hex_color',
    ];

    public function branch(): HasOne
    {
        return $this->hasOne(IprmsaBranch::class, 'state_id');
    }

    public function campuses(): HasMany
    {
        return $this->hasMany(Campus::class, 'state_id');
    }

    public function events(): HasManyThrough
    {
        return $this->hasManyThrough(
            Event::class,
            IprmsaBranch::class,
            'state_id',
            'branch_id',
            'id',
            'id'
        );
    }
}