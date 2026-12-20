<?php

namespace Tests\Feature;

use App\Enums\TransactionType;
use App\Enums\WalletType;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_access_transaction_endpoints(): void
    {
        $transaction = Transaction::factory()->create();

        $this->get(route('transactions.index'))->assertRedirect(route('login'));
        $this->post(route('transactions.store'), [])->assertRedirect(route('login'));
        $this->put(route('transactions.update', $transaction), [])->assertRedirect(route('login'));
        $this->delete(route('transactions.destroy', $transaction))->assertRedirect(route('login'));
    }

    public function test_user_can_create_income_expense_and_transfer_transactions_and_balances_update_atomically(): void
    {
        $user = User::factory()->create();
        $bca = Wallet::factory()->for($user)->create(['name' => 'BCA', 'type' => WalletType::Bank, 'balance' => 1000000]);
        $cash = Wallet::factory()->for($user)->create(['name' => 'Cash', 'type' => WalletType::Cash, 'balance' => 200000]);

        $incomeCategory = $user->categories()->where('name', 'Gajian')->firstOrFail();
        $expenseCategory = $user->categories()->where('name', 'Makanan')->firstOrFail();

        $this->actingAs($user)->post(route('transactions.store'), [
            'type' => TransactionType::Income->value,
            'amount' => '2500000',
            'occurred_at' => '2026-12-01T09:00',
            'wallet_id' => $bca->id,
            'category_transaction_id' => $incomeCategory->id,
            'description' => 'Gaji Desember',
        ])->assertRedirect(route('transactions.index'));

        $this->assertSame('3500000.00', (string) $bca->fresh()->balance);

        $this->actingAs($user)->post(route('transactions.store'), [
            'type' => TransactionType::Expense->value,
            'amount' => '75000',
            'occurred_at' => '2026-12-02T12:30',
            'wallet_id' => $cash->id,
            'category_transaction_id' => $expenseCategory->id,
            'description' => 'Makan siang',
        ])->assertRedirect(route('transactions.index'));

        $this->assertSame('125000.00', (string) $cash->fresh()->balance);

        $this->actingAs($user)->post(route('transactions.store'), [
            'type' => TransactionType::Transfer->value,
            'amount' => '500000',
            'occurred_at' => '2026-12-03T15:00',
            'wallet_id' => $bca->id,
            'target_wallet_id' => $cash->id,
            'description' => 'Tarik tunai',
        ])->assertRedirect(route('transactions.index'));

        $this->assertSame('3000000.00', (string) $bca->fresh()->balance);
        $this->assertSame('625000.00', (string) $cash->fresh()->balance);
    }

    public function test_transaction_validation_prevents_same_wallet_transfer_mismatched_category_and_idor(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $wallet = Wallet::factory()->for($user)->create(['balance' => 500000]);
        $otherWallet = Wallet::factory()->for($otherUser)->create(['balance' => 500000]);
        $expenseCategory = $user->categories()->where('name', 'Makanan')->firstOrFail();

        $this->actingAs($user)
            ->from(route('transactions.index'))
            ->post(route('transactions.store'), [
                'type' => TransactionType::Transfer->value,
                'amount' => '100000',
                'occurred_at' => '2026-12-05T10:00',
                'wallet_id' => $wallet->id,
                'target_wallet_id' => $wallet->id,
            ])
            ->assertSessionHasErrors('target_wallet_id');

        $this->actingAs($user)
            ->from(route('transactions.index'))
            ->post(route('transactions.store'), [
                'type' => TransactionType::Income->value,
                'amount' => '100000',
                'occurred_at' => '2026-12-05T10:00',
                'wallet_id' => $wallet->id,
                'category_transaction_id' => $expenseCategory->id,
            ])
            ->assertSessionHasErrors('category_transaction_id');

        $this->actingAs($user)
            ->from(route('transactions.index'))
            ->post(route('transactions.store'), [
                'type' => TransactionType::Expense->value,
                'amount' => '100000',
                'occurred_at' => '2026-12-05T10:00',
                'wallet_id' => $otherWallet->id,
                'category_transaction_id' => $expenseCategory->id,
            ])
            ->assertSessionHasErrors('wallet_id');

        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_user_can_update_transaction_and_reconcile_balances_across_type_and_wallet_changes(): void
    {
        $user = User::factory()->create();
        $cash = Wallet::factory()->for($user)->create(['name' => 'Cash', 'balance' => 900000]);
        $bca = Wallet::factory()->for($user)->create(['name' => 'BCA', 'balance' => 2000000]);

        $expenseCategory = $user->categories()->where('name', 'Makanan')->firstOrFail();
        $incomeCategory = $user->categories()->where('name', 'Gajian')->firstOrFail();

        $transaction = Transaction::factory()->for($user)->create([
            'type' => TransactionType::Expense,
            'wallet_id' => $cash->id,
            'category_transaction_id' => $expenseCategory->id,
            'amount' => 100000,
            'occurred_at' => '2026-12-04 12:00:00',
        ]);

        $this->actingAs($user)->put(route('transactions.update', $transaction), [
            'type' => TransactionType::Income->value,
            'amount' => '250000',
            'occurred_at' => '2026-12-04T14:00',
            'wallet_id' => $bca->id,
            'category_transaction_id' => $incomeCategory->id,
            'description' => 'Revisi ke pemasukan BCA',
        ])->assertRedirect(route('transactions.index'));

        $this->assertSame('1000000.00', (string) $cash->fresh()->balance);
        $this->assertSame('2250000.00', (string) $bca->fresh()->balance);
        $this->assertDatabaseHas('transactions', [
            'id' => $transaction->id,
            'type' => TransactionType::Income->value,
            'wallet_id' => $bca->id,
            'category_transaction_id' => $incomeCategory->id,
            'amount' => '250000.00',
        ]);
    }

    public function test_user_can_delete_transfer_transaction_and_restore_both_wallet_balances(): void
    {
        $user = User::factory()->create();
        $bca = Wallet::factory()->for($user)->create(['balance' => 1500000]);
        $dana = Wallet::factory()->for($user)->create(['balance' => 500000]);

        $transfer = Transaction::factory()->for($user)->transfer()->create([
            'wallet_id' => $bca->id,
            'target_wallet_id' => $dana->id,
            'amount' => 300000,
            'occurred_at' => '2026-12-05 10:00:00',
        ]);

        $this->actingAs($user)->delete(route('transactions.destroy', $transfer))
            ->assertRedirect(route('transactions.index'));

        $this->assertDatabaseMissing('transactions', ['id' => $transfer->id]);
        $this->assertSame('1800000.00', (string) $bca->fresh()->balance);
        $this->assertSame('200000.00', (string) $dana->fresh()->balance);
    }

    public function test_user_cannot_update_or_delete_another_users_transaction(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();

        $ownerWallet = Wallet::factory()->for($owner)->create(['balance' => 1000000]);
        $ownerCategory = $owner->categories()->where('name', 'Makanan')->firstOrFail();

        $transaction = Transaction::factory()->for($owner)->create([
            'type' => TransactionType::Expense,
            'wallet_id' => $ownerWallet->id,
            'category_transaction_id' => $ownerCategory->id,
            'amount' => 50000,
        ]);

        $intruderWallet = Wallet::factory()->for($intruder)->create();
        $intruderCategory = $intruder->categories()->where('name', 'Makanan')->firstOrFail();

        $this->actingAs($intruder)
            ->put(route('transactions.update', $transaction), [
                'type' => TransactionType::Expense->value,
                'amount' => '10000',
                'occurred_at' => '2026-12-05T10:00',
                'wallet_id' => $intruderWallet->id,
                'category_transaction_id' => $intruderCategory->id,
            ])
            ->assertForbidden();

        $this->actingAs($intruder)
            ->delete(route('transactions.destroy', $transaction))
            ->assertForbidden();

        $this->assertDatabaseHas('transactions', ['id' => $transaction->id]);
    }

    public function test_transactions_can_be_filtered_by_type_category_date_range_and_search(): void
    {
        $user = User::factory()->create();
        $bca = Wallet::factory()->for($user)->create(['name' => 'BCA']);
        $cash = Wallet::factory()->for($user)->create(['name' => 'Cash']);

        $gajian = $user->categories()->where('name', 'Gajian')->firstOrFail();
        $makanan = $user->categories()->where('name', 'Makanan')->firstOrFail();
        $transport = $user->categories()->where('name', 'Transportasi')->firstOrFail();

        Transaction::factory()->for($user)->income()->create([
            'wallet_id' => $bca->id,
            'category_transaction_id' => $gajian->id,
            'description' => 'Bonus Proyek Alpha',
            'occurred_at' => '2026-11-10 09:00:00',
        ]);

        Transaction::factory()->for($user)->create([
            'type' => TransactionType::Expense,
            'wallet_id' => $cash->id,
            'category_transaction_id' => $makanan->id,
            'description' => 'Nasi Goreng Malam',
            'occurred_at' => '2026-12-05 19:00:00',
        ]);

        Transaction::factory()->for($user)->create([
            'type' => TransactionType::Expense,
            'wallet_id' => $cash->id,
            'category_transaction_id' => $transport->id,
            'description' => 'Ojek Online Pagi',
            'occurred_at' => '2026-12-08 08:00:00',
        ]);

        Transaction::factory()->for($user)->transfer()->create([
            'wallet_id' => $bca->id,
            'target_wallet_id' => $cash->id,
            'description' => 'Topup Kas Tunai',
            'occurred_at' => '2026-12-09 11:00:00',
        ]);

        // Filter by type: income
        $this->actingAs($user)->get(route('transactions.index', ['type' => 'income']))
            ->assertOk()
            ->assertSee('Bonus Proyek Alpha')
            ->assertDontSee('Nasi Goreng Malam')
            ->assertDontSee('Topup Kas Tunai');

        // Filter by type: transfer
        $this->actingAs($user)->get(route('transactions.index', ['type' => 'transfer']))
            ->assertOk()
            ->assertSee('Topup Kas Tunai')
            ->assertDontSee('Nasi Goreng Malam');

        // Filter by category: Makanan
        $this->actingAs($user)->get(route('transactions.index', ['category_id' => $makanan->id]))
            ->assertOk()
            ->assertSee('Nasi Goreng Malam')
            ->assertDontSee('Ojek Online Pagi')
            ->assertDontSee('Bonus Proyek Alpha');

        // Filter by date range: Dec 6 - Dec 10
        $this->actingAs($user)->get(route('transactions.index', [
            'date_from' => '2026-12-06',
            'date_to' => '2026-12-10',
        ]))
            ->assertOk()
            ->assertSee('Ojek Online Pagi')
            ->assertSee('Topup Kas Tunai')
            ->assertDontSee('Nasi Goreng Malam')
            ->assertDontSee('Bonus Proyek Alpha');

        // Filter by search query
        $this->actingAs($user)->get(route('transactions.index', ['q' => 'Nasi Goreng']))
            ->assertOk()
            ->assertSee('Nasi Goreng Malam')
            ->assertDontSee('Ojek Online Pagi');
    }

    public function test_dashboard_reflects_live_monthly_totals_and_recent_transactions(): void
    {
        $user = User::factory()->create();
        $wallet = Wallet::factory()->for($user)->create(['name' => 'BCA', 'balance' => 3000000]);
        $gajian = $user->categories()->where('name', 'Gajian')->firstOrFail();
        $makanan = $user->categories()->where('name', 'Makanan')->firstOrFail();

        Transaction::factory()->for($user)->income()->create([
            'wallet_id' => $wallet->id,
            'category_transaction_id' => $gajian->id,
            'amount' => 5000000,
            'description' => 'Gaji Bulan Ini',
            'occurred_at' => now(),
        ]);

        Transaction::factory()->for($user)->create([
            'type' => TransactionType::Expense,
            'wallet_id' => $wallet->id,
            'category_transaction_id' => $makanan->id,
            'amount' => 120000,
            'description' => 'Makan Malam Keluarga',
            'occurred_at' => now(),
        ]);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee('Rp 5.000.000');
        $response->assertSee('Rp 120.000');
        $response->assertSee('Gaji Bulan Ini');
        $response->assertSee('Makan Malam Keluarga');
    }

    public function test_amount_accepts_indonesian_and_us_delimiters_and_rejects_malformed_inputs(): void
    {
        $user = User::factory()->create();
        $wallet = Wallet::factory()->for($user)->create(['balance' => 10_000_000]);
        $category = $user->categories()->where('name', 'Makanan')->firstOrFail();

        $validCases = [
            ['input' => '50.000', 'expected' => '50000.00'],
            ['input' => '1.250.000,50', 'expected' => '1250000.50'],
            ['input' => 'Rp 75.500,25', 'expected' => '75500.25'],
            ['input' => '1,250,000.75', 'expected' => '1250000.75'],
            ['input' => '25000,5', 'expected' => '25000.50'],
            ['input' => '10000.25', 'expected' => '10000.25'],
        ];

        foreach ($validCases as $case) {
            $this->actingAs($user)->post(route('transactions.store'), [
                'type' => TransactionType::Expense->value,
                'amount' => $case['input'],
                'occurred_at' => '2026-12-20T10:00',
                'wallet_id' => $wallet->id,
                'category_transaction_id' => $category->id,
                'description' => 'Case '.$case['input'],
            ])->assertRedirect(route('transactions.index'));

            $this->assertDatabaseHas('transactions', [
                'description' => 'Case '.$case['input'],
                'amount' => $case['expected'],
            ]);
        }

        $invalidCases = ['1.2.3', '1.250,123', '1.25,50', '1234.567', '-50.000', '50.000,', 'abc'];

        foreach ($invalidCases as $badInput) {
            $this->actingAs($user)
                ->from(route('transactions.index'))
                ->post(route('transactions.store'), [
                    'type' => TransactionType::Expense->value,
                    'amount' => $badInput,
                    'occurred_at' => '2026-12-20T10:00',
                    'wallet_id' => $wallet->id,
                    'category_transaction_id' => $category->id,
                    'description' => 'Bad '.$badInput,
                ])
                ->assertSessionHasErrors('amount');
        }

        $this->assertDatabaseCount('transactions', count($validCases));
    }
}
