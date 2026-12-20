<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

#[Fillable(['name', 'email', 'password', 'google_id', 'phone', 'avatar', 'role', 'status', 'suspension_reason', 'last_login_at'])]
#[Hidden(['password', 'remember_token', 'google_id'])]
class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, Notifiable, SoftDeletes;

    private ?array $permissionKeys = null;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'status' => UserStatus::class,
        ];
    }

    public function isCustomer(): bool
    {
        return $this->role === UserRole::Customer;
    }

    public function isOwner(): bool
    {
        return $this->role === UserRole::Owner;
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === UserRole::SuperAdmin;
    }

    public function isAdmin(): bool
    {
        return $this->role->isAdmin();
    }

    public function isSuspended(): bool
    {
        return $this->status === UserStatus::Suspended;
    }

    public function venues(): HasMany
    {
        return $this->hasMany(Venue::class, 'owner_id');
    }

    public function ownerProfile(): HasOne
    {
        return $this->hasOne(OwnerProfile::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function wishlist(): BelongsToMany
    {
        return $this->belongsToMany(Venue::class, 'wishlists')->withPivot('created_at');
    }

    public function preset(): HasOne
    {
        return $this->hasOne(CustomerPreset::class);
    }

    public function payoutAccount(): HasOne
    {
        return $this->hasOne(PayoutAccount::class);
    }

    /** What an owner owes us. */
    public function commissions(): HasMany
    {
        return $this->hasMany(Commission::class, 'owner_id');
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class, 'owner_id');
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class)->withPivot('granted_by')->withTimestamps();
    }

    public function hasPermission(string $key): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if ($this->role !== UserRole::Moderator) {
            return false;
        }

        $this->permissionKeys ??= $this->permissions()->pluck('key')->all();

        return in_array($key, $this->permissionKeys, true);
    }

    /** Replaces a moderator's permissions. Only super admins may call this. */
    public function grant(array $keys, User $by): void
    {
        DB::transaction(function () use ($keys, $by) {
            static::whereKey($this->id)->lockForUpdate()->first();
            $before = $this->permissions()->orderBy('key')->pluck('key')->all();
            $granted = Permission::whereIn('key', $keys)->orderBy('key')->get();
            $changes = $this->permissions()->syncWithPivotValues($granted, ['granted_by' => $by->id]);
            $this->permissionKeys = null;

            if ($changes['attached'] || $changes['detached']) {
                ActivityLog::record('user.permissions_changed', $this, ['from' => $before, 'to' => $granted->pluck('key')->all()]);
            }
        });
    }

    /** Nobody suspends themselves or a super admin, and only a super admin suspends a moderator. */
    public function canBeModeratedBy(User $admin): bool
    {
        return $this->id !== $admin->id
            && ! $this->isSuperAdmin()
            && $admin->hasPermission('users.manage')
            && (! $this->isAdmin() || $admin->isSuperAdmin());
    }

    /** They are logged out at their next click, and an owner's venues disappear from the site. Bookings stay as they are. */
    public function suspend(string $reason): bool
    {
        return $this->changeStatus(UserStatus::Suspended, $reason);
    }

    public function reactivate(): bool
    {
        return $this->changeStatus(UserStatus::Active, null);
    }

    private function changeStatus(UserStatus $to, ?string $reason): bool
    {
        return DB::transaction(function () use ($to, $reason): bool {
            $locked = static::whereKey($this->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === $to) {
                return false;
            }
            $locked->forceFill(['status' => $to, 'suspension_reason' => $reason])->save();
            $this->setRawAttributes($locked->getAttributes(), true);
            ActivityLog::record($to === UserStatus::Suspended ? 'user.suspended' : 'user.reactivated', $this, array_filter(['reason' => $reason]));

            return true;
        });
    }

    public function suspensionMessage(): string
    {
        return 'Your account is suspended'.($this->suspension_reason ? ': '.rtrim($this->suspension_reason, '.') : '').'. Contact support if you think this is a mistake.';
    }

    /** A moderator who was invited and hasn't chosen a password yet. */
    public function neverLoggedIn(): bool
    {
        return $this->role === UserRole::Moderator && $this->last_login_at === null && $this->password === null && $this->google_id === null;
    }

    /** What admins did with this account. */
    public function activityLogs(): MorphMany
    {
        return $this->morphMany(ActivityLog::class, 'subject')->latest('id');
    }

    public function homeUrl(): string
    {
        return match (true) {
            $this->isOwner() => route('owner.dashboard'),
            $this->isAdmin() => route('admin.dashboard'),
            default => route('home'),
        };
    }

    protected function initials(): Attribute
    {
        return Attribute::get(fn () => mb_strtoupper(mb_substr(trim($this->name), 0, 1)));
    }
}
