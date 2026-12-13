<?php

namespace App\Models;

use App\Enums\WalletType;
use Database\Factories\WalletFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Wallet extends Model
{
    /** @use HasFactory<WalletFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'type',
        'balance',
        'is_active',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => WalletType::class,
            'balance' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Owner of this wallet.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Transactions recorded against this wallet.
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /**
     * Scope query to active wallets only.
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Format this wallet's balance in IDR.
     */
    public function formattedBalance(): string
    {
        return self::formatRupiah($this->balance ?? 0);
    }

    /**
     * Format a numeric amount in IDR using Indonesian thousand separators.
     */
    public static function formatRupiah(float|int|string $amount): string
    {
        $numeric = (float) $amount;
        $prefix = $numeric < 0 ? '-Rp ' : 'Rp ';
        $abs = abs($numeric);
        $decimals = abs($abs - round($abs)) > 0.001 ? 2 : 0;

        return $prefix.number_format($abs, $decimals, ',', '.');
    }
}
