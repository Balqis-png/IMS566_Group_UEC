<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'user_type',
        'uitm_id',
        'phone_number',
        'avatar_path',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles')
            ->withPivot('assigned_by')
            ->withTimestamps();
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(IprmsaBranch::class, 'branch_members', 'user_id', 'branch_id')
            ->withPivot(['position', 'is_lead', 'joined_at'])
            ->withTimestamps();
    }

    public function branchMemberships(): HasMany
    {
        return $this->hasMany(BranchMember::class);
    }

    public function createdEvents(): HasMany
    {
        return $this->hasMany(Event::class, 'created_by');
    }

    public function approvedEvents(): HasMany
    {
        return $this->hasMany(Event::class, 'approved_by');
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    public function bookmarks(): HasMany
    {
        return $this->hasMany(Bookmark::class);
    }

    public function bookmarkedEvents(): BelongsToMany
    {
        return $this->belongsToMany(Event::class, 'bookmarks')->withTimestamps();
    }

    public function googleCalendarConnection(): HasOne
    {
        return $this->hasOne(GoogleCalendarConnection::class);
    }

    public function calendarEventSyncs(): HasMany
    {
        return $this->hasMany(CalendarEventSync::class);
    }

    public function systemNotifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    public function announcements(): HasMany
    {
        return $this->hasMany(Announcement::class, 'created_by');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    // Check one or more role slugs against the user's assigned roles
    public function hasRole(string|array $slugs): bool
    {
        $slugs = (array) $slugs;

        return $this->roles()->whereIn('slug', $slugs)->exists();
    }

    // Fetch the user's IPRMSA branch membership record
    public function branchMembership()
    {
        return DB::table('branch_members')
            ->where('user_id', $this->id)
            ->first();
    }

    // Return the assigned IPRMSA branch ID, if any
    public function branchId(): ?int
    {
        return $this->branchMembership()?->branch_id;
    }

    // Check whether the user is marked as Ketua Staff (is_lead) for a branch
    public function isBranchLead(?int $branchId = null): bool
    {
        $query = DB::table('branch_members')
            ->where('user_id', $this->id)
            ->where('is_lead', 1);

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        return $query->exists();
    }

    public function dashboardUrl(): string
    {
        if ($this->hasRole('system_admin') && Route::has('admin.dashboard')) {
            return route('admin.dashboard');
        }

        if ($this->hasRole(['iprmsa_ketua_staff', 'iprmsa_branch_staff']) && Route::has('branch.dashboard')) {
            return route('branch.dashboard');
        }

        return Route::has('dashboard')
            ? route('dashboard')
            : url('/');
    }
}