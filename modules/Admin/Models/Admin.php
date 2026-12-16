<?php

namespace Modules\Admin\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Modules\Admin\Database\Factories\AdminFactory;
use Modules\Admin\Enums\AdminStatus;
use Modules\Identity\Contracts\SessionAccount;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;
use Spatie\OneTimePasswords\Models\Concerns\HasOneTimePasswords;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property AdminStatus $status
 * @property bool $must_change_password
 * @property Carbon|null $tokens_valid_after
 */
#[UseFactory(AdminFactory::class)]
#[Fillable(['name', 'email', 'password', 'status', 'must_change_password', 'invited_by'])]
#[Hidden(['password'])]
class Admin extends Authenticatable implements JWTSubject, SessionAccount
{
    use HasFactory, HasOneTimePasswords, HasRoles, Notifiable;

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'status' => AdminStatus::class,
            'must_change_password' => 'boolean',
            'tokens_valid_after' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === AdminStatus::Active;
    }

    public function getJWTIdentifier(): mixed
    {
        return $this->getKey();
    }

    /**
     * @return array<string, mixed>
     */
    public function getJWTCustomClaims(): array
    {
        return [];
    }
}
