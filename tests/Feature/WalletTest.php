<?php

namespace Tests\Feature;

use App\Enums\WalletType;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WalletTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_access_wallet_endpoints(): void
    {
        $wallet = Wallet::factory()->create();

        $this->get(route('wallets.index'))->assertRedirect(route('login'));
        $this->post(route('wallets.store'), [])->assertRedirect(route('login'));
        $this->put(route('wallets.update', $wallet), [])->assertRedirect(route('login'));
        $this->delete(route('wallets.destroy', $wallet))->assertRedirect(route('login'));
        $this->patch(route('wallets.visibility.update'), ['hidden' => true])->assertRedirect(route('login'));
    }

    public function test_wallets_page_displays_only_authenticated_users_wallets_and_active_totals(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        Wallet::factory()->for($user)->create([
            'name' => 'BCA Utama',
            'type' => WalletType::Bank,
            'balance' => 1500000,
            'is_active' => true,
        ]);

        Wallet::factory()->for($user)->inactive()->create([
            'name' => 'Dompet Lama',
            'type' => WalletType::Cash,
            'balance' => 500000,
        ]);

        Wallet::factory()->for($otherUser)->create([
            'name' => 'Other User Wallet',
            'balance' => 9999999,
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)->get(route('wallets.index'));

        $response->assertStatus(200);
        $response->assertSee('BCA Utama');
        $response->assertSee('Dompet Lama');
        $response->assertSee('Inactive');
        $response->assertSee('Rp 1.500.000');
        $response->assertSee('1 account');
        $response->assertDontSee('Other User Wallet');
    }

    public function test_user_can_create_a_wallet(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('wallets.store'), [
            'name' => 'GoPay',
            'type' => WalletType::EWallet->value,
            'balance' => '250000',
            'is_active' => '1',
        ]);

        $response->assertRedirect(route('wallets.index'));
        $response->assertSessionHas('status');

        $this->assertDatabaseHas('wallets', [
            'user_id' => $user->id,
            'name' => 'GoPay',
            'type' => 'ewallet',
            'balance' => '250000.00',
            'is_active' => true,
        ]);
    }

    public function test_wallet_creation_validates_inputs(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->from(route('wallets.index'))
            ->post(route('wallets.store'), [
                'name' => '',
                'type' => 'crypto',
                'balance' => '-100',
            ]);

        $response->assertRedirect(route('wallets.index'));
        $response->assertSessionHasErrors(['name', 'type', 'balance']);
        $this->assertDatabaseCount('wallets', 0);
    }

    public function test_user_can_update_their_own_wallet(): void
    {
        $user = User::factory()->create();
        $wallet = Wallet::factory()->for($user)->create([
            'name' => 'Cash',
            'type' => WalletType::Cash,
            'balance' => 100000,
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)->put(route('wallets.update', $wallet), [
            'name' => 'Cash Dompet',
            'type' => WalletType::Cash->value,
            'balance' => '350000',
            'is_active' => '0',
        ]);

        $response->assertRedirect(route('wallets.index'));
        $response->assertSessionHas('status');

        $this->assertDatabaseHas('wallets', [
            'id' => $wallet->id,
            'name' => 'Cash Dompet',
            'balance' => '350000.00',
            'is_active' => false,
        ]);
    }

    public function test_user_cannot_update_or_delete_another_users_wallet(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();

        $wallet = Wallet::factory()->for($owner)->create([
            'name' => 'Owner BCA',
            'balance' => 5000000,
        ]);

        $this->actingAs($intruder)
            ->put(route('wallets.update', $wallet), [
                'name' => 'Hacked',
                'type' => WalletType::Bank->value,
                'balance' => '0',
                'is_active' => '1',
            ])
            ->assertForbidden();

        $this->actingAs($intruder)
            ->delete(route('wallets.destroy', $wallet))
            ->assertForbidden();

        $this->assertDatabaseHas('wallets', [
            'id' => $wallet->id,
            'name' => 'Owner BCA',
        ]);
    }

    public function test_user_can_delete_their_own_wallet_without_transactions(): void
    {
        $user = User::factory()->create();
        $wallet = Wallet::factory()->for($user)->create(['name' => 'Temporary Wallet']);

        $response = $this->actingAs($user)->delete(route('wallets.destroy', $wallet));

        $response->assertRedirect(route('wallets.index'));
        $response->assertSessionHas('status');
        $this->assertDatabaseMissing('wallets', ['id' => $wallet->id]);
    }

    public function test_user_cannot_delete_wallet_that_has_transactions(): void
    {
        $user = User::factory()->create();
        $wallet = Wallet::factory()->for($user)->create(['name' => 'Main Bank']);

        DB::table('transactions')->insert([
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'type_transaction_id' => 1,
            'category_transaction_id' => 1,
            'amount' => 50000,
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($user)->delete(route('wallets.destroy', $wallet));

        $response->assertRedirect(route('wallets.index'));
        $response->assertSessionHasErrors('wallet');
        $this->assertDatabaseHas('wallets', ['id' => $wallet->id]);
    }

    public function test_user_can_toggle_and_persist_balance_visibility_for_dashboard_and_wallets(): void
    {
        $user = User::factory()->create(['hide_wallet_balance' => false]);
        Wallet::factory()->for($user)->create([
            'name' => 'BCA',
            'type' => WalletType::Bank,
            'balance' => 2750000,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->patchJson(route('wallets.visibility.update'), ['hidden' => true])
            ->assertOk()
            ->assertJson(['hidden' => true]);

        $this->assertTrue($user->fresh()->hide_wallet_balance);

        $dashboardHidden = $this->actingAs($user->fresh())->get(route('dashboard'));
        $dashboardHidden->assertOk();
        $dashboardHidden->assertSee('aria-pressed="true"', false);
        $dashboardHidden->assertSee('Rp ••••••••');

        $walletsHidden = $this->actingAs($user->fresh())->get(route('wallets.index'));
        $walletsHidden->assertOk();
        $walletsHidden->assertSee('aria-pressed="true"', false);
        $walletsHidden->assertSee('Rp ••••••••');

        $this->actingAs($user->fresh())
            ->patchJson(route('wallets.visibility.update'), ['hidden' => false])
            ->assertOk()
            ->assertJson(['hidden' => false]);

        $dashboardShown = $this->actingAs($user->fresh())->get(route('dashboard'));
        $dashboardShown->assertOk();
        $dashboardShown->assertSee('aria-pressed="false"', false);
        $dashboardShown->assertSee('Rp 2.750.000');
    }

    public function test_dashboard_displays_only_active_wallets_and_active_total_balance(): void
    {
        $user = User::factory()->create();

        Wallet::factory()->for($user)->create([
            'name' => 'Active Cash',
            'type' => WalletType::Cash,
            'balance' => 1200000,
            'is_active' => true,
        ]);

        Wallet::factory()->for($user)->inactive()->create([
            'name' => 'Hidden Inactive Wallet',
            'type' => WalletType::Bank,
            'balance' => 8000000,
        ]);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee('Active Cash');
        $response->assertSee('Rp 1.200.000');
        $response->assertSee('1 active wallet');
        $response->assertDontSee('Hidden Inactive Wallet');
    }
}
