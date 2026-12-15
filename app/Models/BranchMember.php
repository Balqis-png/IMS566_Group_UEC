<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BranchMember extends Model
{
    protected $fillable = [
        'branch_id',
        'user_id',
        'position',
        'is_lead',
        'joined_at',
    ];

    protected function casts(): array
    {
        return [
            'is_lead' => 'boolean',
            'joined_at' => 'date',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(IprmsaBranch::class, 'branch_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}