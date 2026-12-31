<?php

namespace App\Models;

use App\EventVisibility;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\SoftDeletes;

class Event extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'branch_id',
        'campus_id',
        'category_id',
        'created_by',
        'title',
        'slug',
        'description',
        'venue',
        'start_datetime',
        'end_datetime',
        'registration_deadline',
        'capacity',
        'visibility',
        'status',
        'approval_status',
        'approved_by',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'start_datetime' => 'datetime',
            'end_datetime' => 'datetime',
            'registration_deadline' => 'datetime',
            'approved_at' => 'datetime',
            'capacity' => 'integer',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(IprmsaBranch::class, 'branch_id');
    }

    /**
     * Obtain the State directly through the IPRMSA Branch relationship.
     */
    public function state(): HasOneThrough
    {
        return $this->hasOneThrough(
            State::class,
            IprmsaBranch::class,
            'id',        // Foreign key on iprmsa_branches table
            'id',        // Foreign key on states table
            'branch_id', // Local key on events table
            'state_id'   // Local key on iprmsa_branches table
        );
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(EventCategory::class, 'category_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function images(): HasMany
    {
        return $this->hasMany(EventImage::class)->orderBy('sort_order');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(EventApproval::class);
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(Feedback::class);
    }

    public function bookmarks(): HasMany
    {
        return $this->hasMany(Bookmark::class);
    }

    public function calendarSyncs(): HasMany
    {
        return $this->hasMany(CalendarEventSync::class);
    }

    /**
     * Accessor: $event->state_color
     * Retrieves exact state hex color via branch -> state relationship.
     */
    public function getStateColorAttribute(): string
    {
        return $this->branch?->state?->hex_color ?? '#202124';
    }

    public function getVisibilityLabelAttribute(): string
    {
        return EventVisibility::tryFrom($this->visibility)?->label() ?? 'Public';
    }
}
