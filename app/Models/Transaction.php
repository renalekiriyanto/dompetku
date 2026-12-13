<?php

namespace App\Models;

use App\Enums\TransactionType;
use Carbon\CarbonInterface;
use Database\Factories\TransactionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaction extends Model
{
    /** @use HasFactory<TransactionFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'wallet_id',
        'target_wallet_id',
        'category_transaction_id',
        'type',
        'amount',
        'description',
        'occurred_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => TransactionType::class,
            'amount' => 'decimal:2',
            'occurred_at' => 'datetime',
        ];
    }

    /**
     * Owner of this transaction.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Primary wallet (source for expense/transfer, destination for income).
     */
    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    /**
     * Destination wallet when transaction type is transfer.
     */
    public function targetWallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class, 'target_wallet_id');
    }

    /**
     * Category associated with income or expense transactions.
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(CategoryTransaction::class, 'category_transaction_id');
    }

    /**
     * Order newest transactions first using the composite index.
     */
    public function scopeLatestOccurred(Builder $query): void
    {
        $query->orderByDesc('occurred_at')->orderByDesc('id');
    }

    /**
     * Apply user-facing filters using index-friendly predicates.
     *
     * @param  array{type?: ?string, category_id?: ?int, date_from?: ?CarbonInterface, date_to?: ?CarbonInterface, search?: ?string}  $filters
     */
    public function scopeFilter(Builder $query, array $filters): void
    {
        $query
            ->when($filters['type'] ?? null, fn (Builder $q, string $type) => $q->where('type', $type))
            ->when($filters['category_id'] ?? null, fn (Builder $q, int $categoryId) => $q->where('category_transaction_id', $categoryId))
            ->when($filters['date_from'] ?? null, fn (Builder $q, CarbonInterface $from) => $q->where('occurred_at', '>=', $from->copy()->startOfDay()))
            ->when($filters['date_to'] ?? null, fn (Builder $q, CarbonInterface $to) => $q->where('occurred_at', '<=', $to->copy()->endOfDay()))
            ->when($filters['search'] ?? null, function (Builder $q, string $search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(function (Builder $sub) use ($like): void {
                    $sub->where('description', 'like', $like)
                        ->orWhereHas('category', fn (Builder $cat) => $cat->where('name', 'like', $like))
                        ->orWhereHas('wallet', fn (Builder $wal) => $wal->where('name', 'like', $like))
                        ->orWhereHas('targetWallet', fn (Builder $tw) => $tw->where('name', 'like', $like));
                });
            });
    }

    /**
     * Formatted IDR amount string.
     */
    public function formattedAmount(): string
    {
        return Wallet::formatRupiah($this->amount ?? 0);
    }

    /**
     * Human-readable display title (falls back to category or transfer label).
     */
    public function displayDescription(): string
    {
        if (filled($this->description)) {
            return (string) $this->description;
        }

        if ($this->type === TransactionType::Transfer) {
            return 'Wallet Transfer';
        }

        return $this->category?->name ?? $this->type->label();
    }

    /**
     * Human-readable category label for display.
     */
    public function displayCategory(): string
    {
        if ($this->type === TransactionType::Transfer) {
            return 'Wallet Transfer';
        }

        return $this->category?->name ?? '-';
    }

    /**
     * Human-readable wallet label (e.g. "BCA → DANA" for transfers).
     */
    public function displayWallet(): string
    {
        $source = $this->wallet?->name ?? '-';

        if ($this->type === TransactionType::Transfer) {
            $target = $this->targetWallet?->name ?? '-';

            return "{$source} → {$target}";
        }

        return $source;
    }

    /**
     * Icon class for display in lists and tables.
     */
    public function displayIcon(): string
    {
        if ($this->type === TransactionType::Transfer) {
            return 'bi-arrow-left-right';
        }

        return $this->category?->icon ?? match ($this->type) {
            TransactionType::Income => 'bi-arrow-down-left',
            default => 'bi-arrow-up-right',
        };
    }
}
