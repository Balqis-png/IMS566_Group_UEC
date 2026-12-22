<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IprmsaBranch extends Model
{
    protected $table = 'iprmsa_branches';

    protected $fillable = [
        'state_id',
        'name',
        'code',
        'description',
        'logo_path',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'branch_members', 'branch_id', 'user_id')
            ->withPivot(['position', 'is_lead', 'joined_at'])
            ->withTimestamps();
    }

    public function branchMembers(): HasMany
    {
        return $this->hasMany(BranchMember::class, 'branch_id');
    }

    public function emailAddresses(): HasMany
    {
        return $this->hasMany(BranchEmailAddress::class, 'branch_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class, 'branch_id');
    }

    public function announcements(): HasMany
    {
        return $this->hasMany(Announcement::class, 'branch_id');
    }

    public function getStateColorAttribute(): ?string
    {
        return $this->state?->hex_color;
    }
}