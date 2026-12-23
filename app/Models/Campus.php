<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Campus extends Model
{
    protected $fillable = [
        'state_id',
        'name',
        'code',
        'address',
        'city',
        'is_main_campus',
    ];

    protected function casts(): array
    {
        return [
            'is_main_campus' => 'boolean',
        ];
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class, 'campus_id');
    }
}