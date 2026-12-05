<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    /** رموز API الشخصية للمستخدم (v1.9). */
    public function apiTokens(): HasMany
    {
        return $this->hasMany(ApiToken::class);
    }

    /** إشعارات هذا المستخدم (v1.10) — كل مستخدم يرى إشعاراته فقط. */
    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    public function unreadNotificationsCount(): int
    {
        return $this->notifications()->whereNull('read_at')->count();
    }

    /** هل يملك المستخدم هذا الدور؟ */
    public function hasRole(string $name): bool
    {
        return $this->roles->contains('name', $name);
    }

    /** هل هو مدير نظام (يملك كل الصلاحيات)؟ */
    public function isAdmin(): bool
    {
        return $this->hasRole('admin');
    }

    /** هل يملك المستخدم هذه الصلاحية عبر أيٍّ من أدواره؟ المدير يملك كل شيء. */
    public function hasPermission(string $name): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        return $this->roles->flatMap(fn (Role $role) => $role->permissions)
            ->contains('name', $name);
    }

    /** أسماء أدوار المستخدم بالعربية، مفصولة بفاصلة. */
    public function rolesLabel(): string
    {
        return $this->roles->pluck('label')->join('، ');
    }
}
