<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

#[Fillable(['name', 'email', 'google_id', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the user's uppercase initials for avatar badges.
     */
    public function initials(): string
    {
        $words = preg_split('/\s+/', trim($this->name)) ?: [];

        $initials = collect($words)
            ->filter()
            ->take(2)
            ->map(fn (string $word): string => Str::upper(Str::substr($word, 0, 1)))
            ->implode('');

        return $initials !== '' ? $initials : 'U';
    }

    /**
     * Get the user's first name for friendly greetings.
     */
    public function firstName(): string
    {
        $first = Str::before(trim($this->name), ' ');

        return $first !== '' ? $first : $this->name;
    }

    /**
     * Automatically provision default categories for newly created users.
     */
    protected static function booted(): void
    {
        static::created(function (User $user): void {
            CategoryTransaction::seedDefaultsFor($user);
        });
    }

    /**
     * Wallets owned by this user.
     */
    public function wallets(): HasMany
    {
        return $this->hasMany(Wallet::class);
    }

    /**
     * Transaction categories owned by this user.
     */
    public function categories(): HasMany
    {
        return $this->hasMany(CategoryTransaction::class);
    }

    /**
     * Transactions recorded by this user.
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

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
            'hide_wallet_balance' => 'boolean',
        ];
    }
}
