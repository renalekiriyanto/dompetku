<?php

namespace App\Models;

use App\Enums\CategoryType;
use Database\Factories\CategoryTransactionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CategoryTransaction extends Model
{
    /** @use HasFactory<CategoryTransactionFactory> */
    use HasFactory;

    /**
     * Curated Bootstrap Icon classes available in the category logo picker.
     *
     * @var array<string, string>
     */
    public const AVAILABLE_ICONS = [
        'bi-briefcase' => 'Gajian / Kerja',
        'bi-cash-stack' => 'Pendapatan / Bonus',
        'bi-laptop' => 'Freelance',
        'bi-graph-up-arrow' => 'Investasi',
        'bi-gift' => 'Hadiah',
        'bi-egg-fried' => 'Makanan',
        'bi-cup-hot' => 'Minuman',
        'bi-bag' => 'Belanja',
        'bi-cart' => 'Groceries',
        'bi-house' => 'Kostan / Hunian',
        'bi-car-front' => 'Transportasi',
        'bi-fuel-pump' => 'BBM',
        'bi-tools' => 'Service',
        'bi-lightning-charge' => 'Tagihan / Listrik',
        'bi-heart-pulse' => 'Kesehatan',
        'bi-film' => 'Hiburan',
        'bi-book' => 'Pendidikan',
        'bi-tag' => 'Lainnya',
    ];

    /**
     * Default categories provisioned automatically for new users.
     *
     * @var list<array{name: string, type: string, icon: string, note: string}>
     */
    public const DEFAULT_CATEGORIES = [
        ['name' => 'Gajian', 'type' => 'income', 'icon' => 'bi-briefcase', 'note' => 'Gaji bulanan & pemasukan rutin'],
        ['name' => 'Makanan', 'type' => 'expense', 'icon' => 'bi-egg-fried', 'note' => 'Makan harian & kuliner'],
        ['name' => 'Minuman', 'type' => 'expense', 'icon' => 'bi-cup-hot', 'note' => 'Kopi, teh & minuman'],
        ['name' => 'Belanja', 'type' => 'expense', 'icon' => 'bi-bag', 'note' => 'Kebutuhan pribadi & rumah tangga'],
        ['name' => 'Kostan', 'type' => 'expense', 'icon' => 'bi-house', 'note' => 'Sewa kost & hunian'],
        ['name' => 'Transportasi', 'type' => 'expense', 'icon' => 'bi-car-front', 'note' => 'Ongkos, bensin & perjalanan'],
        ['name' => 'Service', 'type' => 'expense', 'icon' => 'bi-tools', 'note' => 'Perawatan & perbaikan'],
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'type',
        'icon',
        'note',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CategoryType::class,
        ];
    }

    /**
     * Owner of this category.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Transactions categorized under this category.
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /**
     * Seed the default categories for a user using a single bulk insert.
     */
    public static function seedDefaultsFor(User $user): void
    {
        $now = now();

        $rows = array_map(fn (array $category) => [
            ...$category,
            'user_id' => $user->id,
            'created_at' => $now,
            'updated_at' => $now,
        ], self::DEFAULT_CATEGORIES);

        self::query()->insert($rows);
    }
}
