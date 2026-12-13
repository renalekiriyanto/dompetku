<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('target_wallet_id')
                ->nullable()
                ->after('wallet_id')
                ->constrained('wallets')
                ->nullOnDelete();

            $table->string('type', 20)
                ->default('expense')
                ->after('target_wallet_id');

            $table->unsignedBigInteger('type_transaction_id')->nullable()->change();
            $table->unsignedBigInteger('category_transaction_id')->nullable()->change();

            $table->index(['user_id', 'occurred_at', 'id'], 'tx_user_occurred_id_idx');
            $table->index(['user_id', 'type', 'occurred_at'], 'tx_user_type_occurred_idx');
            $table->index(['user_id', 'category_transaction_id', 'occurred_at'], 'tx_user_cat_occurred_idx');
            $table->index(['user_id', 'wallet_id', 'occurred_at'], 'tx_user_wallet_occurred_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex('tx_user_occurred_id_idx');
            $table->dropIndex('tx_user_type_occurred_idx');
            $table->dropIndex('tx_user_cat_occurred_idx');
            $table->dropIndex('tx_user_wallet_occurred_idx');

            $table->dropConstrainedForeignId('target_wallet_id');
            $table->dropColumn('type');

            $table->unsignedBigInteger('type_transaction_id')->nullable(false)->change();
            $table->unsignedBigInteger('category_transaction_id')->nullable(false)->change();
        });
    }
};
