<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('category_transactions', function (Blueprint $table) {
            $table->foreignIdFor(User::class)
                ->nullable()
                ->after('id')
                ->constrained()
                ->cascadeOnDelete();
            $table->string('icon', 50)->default('bi-tag')->after('type');
            $table->string('note', 160)->nullable()->after('icon');
        });

        // Backfill default categories for any existing users without categories.
        $now = now();
        $defaults = [
            ['name' => 'Gajian', 'type' => 'income', 'icon' => 'bi-briefcase', 'note' => 'Gaji bulanan & pemasukan rutin'],
            ['name' => 'Makanan', 'type' => 'expense', 'icon' => 'bi-egg-fried', 'note' => 'Makan harian & kuliner'],
            ['name' => 'Minuman', 'type' => 'expense', 'icon' => 'bi-cup-hot', 'note' => 'Kopi, teh & minuman'],
            ['name' => 'Belanja', 'type' => 'expense', 'icon' => 'bi-bag', 'note' => 'Kebutuhan pribadi & rumah tangga'],
            ['name' => 'Kostan', 'type' => 'expense', 'icon' => 'bi-house', 'note' => 'Sewa kost & hunian'],
            ['name' => 'Transportasi', 'type' => 'expense', 'icon' => 'bi-car-front', 'note' => 'Ongkos, bensin & perjalanan'],
            ['name' => 'Service', 'type' => 'expense', 'icon' => 'bi-tools', 'note' => 'Perawatan & perbaikan'],
        ];

        $userIds = DB::table('users')->pluck('id');
        foreach ($userIds as $userId) {
            $hasCategories = DB::table('category_transactions')
                ->where('user_id', $userId)
                ->exists();

            if (! $hasCategories) {
                $rows = array_map(fn (array $item) => [
                    ...$item,
                    'user_id' => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $defaults);

                DB::table('category_transactions')->insert($rows);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('category_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignIdFor(User::class);
            $table->dropColumn(['icon', 'note']);
        });
    }
};
