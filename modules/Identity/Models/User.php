<?php

namespace Modules\Identity\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Modules\Identity\Contracts\SessionAccount;
use Modules\Identity\Database\Factories\UserFactory;
use Modules\Identity\Enums\UserStatus;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;
use Spatie\OneTimePasswords\Models\Concerns\HasOneTimePasswords;

/**
 * @property UserStatus $status
 * @property string $email
 * @property string|null $mobile
 * @property string|null $google_sub
 * @property string $locale
 * @property int|null $area_id
 * @property Carbon|null $activated_at
 * @property Carbon|null $pending_expires_at
 * @property Carbon|null $tokens_valid_after
 */
#[UseFactory(UserFactory::class)]
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements JWTSubject, SessionAccount
{
    use HasFactory, HasOneTimePasswords, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'status' => UserStatus::class,
            'activated_at' => 'datetime',
            'pending_expires_at' => 'datetime',
            'tokens_valid_after' => 'datetime',
        ];
    }

    /**
     * A Google sign-up has no mobile number yet; ads need one (D24).
     */
    public function hasMobile(): bool
    {
        return $this->mobile !== null && $this->mobile !== '';
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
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
