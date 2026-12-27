<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';
    public const ROLE_MANAGER = 'manager';
    public const ROLE_WAREHOUSE = 'warehouse';
    public const ROLE_SALES = 'sales';
    public const ROLE_CRM = 'crm';

    /**
     * Legacy alias so existing tests/code using the former wholesale constant
     * continue to resolve to the new sales role.
     */
    public const ROLE_WHOLESALE = self::ROLE_SALES;

    public const ROLE_LABELS = [
        self::ROLE_ADMIN => 'Admin',
        self::ROLE_MANAGER => 'Manager',
        self::ROLE_WAREHOUSE => 'Lager',
        self::ROLE_SALES => 'Verkauf',
        self::ROLE_CRM => 'CRM / Kundenpflege',
    ];

    public const THEME_DARK = 'dark';
    public const THEME_LIGHT = 'light';
    public const THEMES = [self::THEME_DARK, self::THEME_LIGHT];

    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'role',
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

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            if (blank($user->username)) {
                $user->username = self::generateUsername(
                    (string) ($user->email ?: $user->name)
                );
            }
        });
    }

    public static function generateUsername(string $source): string
    {
        $base = Str::lower(Str::ascii(
            Str::before($source, '@')
        ));

        $base = preg_replace('/[^a-z0-9._-]+/', '-', $base);
        $base = substr(trim($base, '._-'), 0, 40);

        if (strlen($base) < 2) {
            $base = 'user';
        }

        $candidate = $base;
        $counter = 2;

        while (self::query()->where('username', $candidate)->exists()) {
            $suffix = '-'.$counter++;
            $candidate = substr($base, 0, 40 - strlen($suffix)).$suffix;
        }

        return $candidate;
    }

    public static function findForLogin(string $identifier): ?self
    {
        $identifier = Str::lower(trim($identifier));

        if ($identifier === '' || strlen($identifier) > 255) {
            return null;
        }

        if (str_contains($identifier, '@')) {
            return self::query()
                ->whereRaw('LOWER(email) = ?', [$identifier])
                ->first();
        }

        return self::query()
            ->where('username', $identifier)
            ->first();
    }

    /**
     * Persistent authentication is disabled.
     * Keep the database column for compatibility.
     */
    public function getRememberToken(): ?string
    {
        return null;
    }

    public function hasRole(string|array $roles): bool
    {
        $roles = is_array($roles) ? $roles : [$roles];

        if ($this->isAdmin()) {
            return true;
        }

        return in_array($this->role, $roles, true);
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    /**
     * Manager privileges include Admin so legacy manager-only UI checks
     * automatically keep working for the new superuser role.
     */
    public function isManager(): bool
    {
        return $this->isAdmin() || $this->role === self::ROLE_MANAGER;
    }

    public function isSales(): bool
    {
        return $this->role === self::ROLE_SALES;
    }

    public function isWholesale(): bool
    {
        return $this->isSales();
    }

    public function isWarehouse(): bool
    {
        return $this->role === self::ROLE_WAREHOUSE;
    }

    public function isCrm(): bool
    {
        return $this->role === self::ROLE_CRM;
    }

    public function canAccessMenu(array $roles): bool
    {
        return $this->is_active && $this->hasRole($roles);
    }

    /** Dunkel ist Standard, hell nur nach eigener Auswahl. */
    public function designTheme(): string
    {
        return ($this->attributes['theme'] ?? null) === self::THEME_LIGHT ? self::THEME_LIGHT : self::THEME_DARK;
    }

    public function roleLabel(): string
    {
        return self::ROLE_LABELS[$this->role] ?? $this->role;
    }

    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->filter()
            ->take(2)
            ->map(fn (string $name) => Str::of($name)->substr(0, 1))
            ->implode('');
    }
}
