<?php

use App\Models\CategoryTransaction;
use App\Models\TypeTransaction;
use App\Models\User;
use App\Models\Wallet;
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
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(User::class);
            $table->foreignIdFor(Wallet::class);
            $table->foreignIdFor(TypeTransaction::class);
            $table->foreignIdFor(CategoryTransaction::class);
            $table->decimal('amount', 15, 2)->default(0);
            $table->longText('description')->nullable();
            $table->dateTime('occurred_at');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
