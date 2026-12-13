<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'organization_id',
        'name',
        'email',
        'password',
        'role',
        'is_active',
    ];

    protected $attributes = [
        'role' => 'marketer',
        'is_active' => true,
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
            'onboarding' => 'array',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return list<string> */
    public function permissions(): array
    {
        $perms = config("rbac.roles.{$this->role}.permissions", []);

        return in_array('*', $perms, true) ? array_keys(config('rbac.permissions')) : $perms;
    }

    public function hasPermission(string $permission): bool
    {
        return $this->is_active && in_array($permission, $this->permissions(), true);
    }

    public function roleLabel(): string
    {
        return config("rbac.roles.{$this->role}.label", $this->role);
    }

    /** Người dùng cùng tổ chức (dùng cho dropdown phân công). */
    public static function inOrganization(int $organizationId)
    {
        return static::where('organization_id', $organizationId)->where('is_active', true)->orderBy('name');
    }
}
