<?php

namespace Tests\Feature;

use App\Enums\CategoryType;
use App\Enums\TransactionType;
use App\Models\CategoryTransaction;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_from_report_and_export_routes(): void
    {
        $this->get(route('reports.index'))->assertRedirect(route('login'));
        $this->get(route('reports.export.pdf'))->assertRedirect(route('login'));
        $this->get(route('reports.export.csv'))->assertRedirect(route('login'));
    }

    public function test_reports_support_daily_weekly_monthly_yearly_and_custom_periods(): void
    {
        $user = User::factory()->create(['name' => 'Budi Santoso']);
        $wallet = Wallet::factory()->for($user)->create(['name' => 'BCA', 'balance' => 10_000_000]);
        $otherWallet = Wallet::factory()->for($user)->create(['name' => 'DANA', 'balance' => 1_000_000]);

        $salary = CategoryTransaction::factory()->for($user)->create([
            'name' => 'Salary',
            'type' => CategoryType::Income,
        ]);
        $groceries = CategoryTransaction::factory()->for($user)->create([
            'name' => 'Groceries',
            'type' => CategoryType::Expense,
        ]);

        // Income inside December 2026
        Transaction::factory()->for($user)->create([
            'wallet_id' => $wallet->id,
            'category_transaction_id' => $salary->id,
            'type' => TransactionType::Income,
            'amount' => 10_000_000,
            'description' => 'Monthly Salary',
            'occurred_at' => '2026-12-05 09:00:00',
        ]);

        // Expense inside December 2026
        Transaction::factory()->for($user)->create([
            'wallet_id' => $wallet->id,
            'category_transaction_id' => $groceries->id,
            'type' => TransactionType::Expense,
            'amount' => 2_500_000,
            'description' => 'Supermarket Run',
            'occurred_at' => '2026-12-10 14:30:00',
        ]);

        // Transfer must be excluded from cash flow totals
        Transaction::factory()->for($user)->create([
            'wallet_id' => $wallet->id,
            'target_wallet_id' => $otherWallet->id,
            'category_transaction_id' => null,
            'type' => TransactionType::Transfer,
            'amount' => 1_000_000,
            'description' => 'Top Up DANA',
            'occurred_at' => '2026-12-10 16:00:00',
        ]);

        // Transaction in a different month (for yearly / custom test)
        Transaction::factory()->for($user)->create([
            'wallet_id' => $wallet->id,
            'category_transaction_id' => $groceries->id,
            'type' => TransactionType::Expense,
            'amount' => 500_000,
            'description' => 'November Snacks',
            'occurred_at' => '2026-11-20 11:00:00',
        ]);

        // Monthly: only Dec 2026 income (10M) and expense (2.5M), net +7.5M
        $monthly = $this->actingAs($user)->get(route('reports.index', [
            'period' => 'monthly',
            'month' => '2026-12',
        ]));
        $monthly->assertOk();
        $monthly->assertSee('December 2026');
        $monthly->assertSee('Rp 10.000.000');
        $monthly->assertSee('Rp 2.500.000');
        $monthly->assertSee('+Rp 7.500.000');
        $monthly->assertSee('75.0%');
        $monthly->assertDontSee('November Snacks');

        // Daily: 2026-12-10 only has 2.5M expense (transfer excluded)
        $daily = $this->actingAs($user)->get(route('reports.index', [
            'period' => 'daily',
            'date' => '2026-12-10',
        ]));
        $daily->assertOk();
        $daily->assertSee('10 December 2026');
        $daily->assertSee('Supermarket Run');
        $daily->assertSee('-Rp 2.500.000');
        $daily->assertDontSee('Monthly Salary');

        // Weekly: week of 2026-12-07 .. 2026-12-13
        $weekly = $this->actingAs($user)->get(route('reports.index', [
            'period' => 'weekly',
            'date' => '2026-12-10',
        ]));
        $weekly->assertOk();
        $weekly->assertSee('07 Dec - 13 Dec 2026');
        $weekly->assertSee('Supermarket Run');
        $weekly->assertDontSee('Monthly Salary');

        // Yearly: includes November & December (10M income, 3M expense, +7M net)
        $yearly = $this->actingAs($user)->get(route('reports.index', [
            'period' => 'yearly',
            'year' => '2026',
        ]));
        $yearly->assertOk();
        $yearly->assertSee('Full Year 2026');
        $yearly->assertSee('Rp 10.000.000');
        $yearly->assertSee('Rp 3.000.000');
        $yearly->assertSee('+Rp 7.000.000');

        // Custom range (reversed dates should auto-swap)
        $custom = $this->actingAs($user)->get(route('reports.index', [
            'period' => 'custom',
            'start_date' => '2026-12-12',
            'end_date' => '2026-11-18',
        ]));
        $custom->assertOk();
        $custom->assertSee('18 Nov - 12 Dec 2026');
        $custom->assertSee('November Snacks');
        $custom->assertSee('Monthly Salary');
        $custom->assertSee('+Rp 7.000.000');
    }

    public function test_reports_isolate_data_between_users(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $otherWallet = Wallet::factory()->for($other)->create();
        $otherCat = CategoryTransaction::factory()->for($other)->create([
            'name' => 'SecretBonus',
            'type' => CategoryType::Income,
        ]);

        Transaction::factory()->for($other)->create([
            'wallet_id' => $otherWallet->id,
            'category_transaction_id' => $otherCat->id,
            'type' => TransactionType::Income,
            'amount' => 99_000_000,
            'description' => 'Private Transaction',
            'occurred_at' => '2026-12-05 10:00:00',
        ]);

        $response = $this->actingAs($owner)->get(route('reports.index', [
            'period' => 'monthly',
            'month' => '2026-12',
        ]));

        $response->assertOk();
        $response->assertDontSee('Private Transaction');
        $response->assertDontSee('SecretBonus');
        $response->assertDontSee('Rp 99.000.000');
    }

    public function test_pdf_export_returns_valid_pdf_binary_for_download_and_preview(): void
    {
        $user = User::factory()->create(['name' => 'Siti Aminah']);
        $wallet = Wallet::factory()->for($user)->create(['name' => 'Mandiri', 'balance' => 5_000_000]);
        $cat = CategoryTransaction::factory()->for($user)->create([
            'name' => 'Food',
            'type' => CategoryType::Expense,
        ]);

        Transaction::factory()->for($user)->create([
            'wallet_id' => $wallet->id,
            'category_transaction_id' => $cat->id,
            'type' => TransactionType::Expense,
            'amount' => 150_000,
            'description' => 'Lunch',
            'occurred_at' => '2026-12-10 12:30:00',
        ]);

        $download = $this->actingAs($user)->get(route('reports.export.pdf', [
            'period' => 'monthly',
            'month' => '2026-12',
        ]));

        $download->assertOk();
        $download->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString(
            'attachment; filename="dompetku-report-monthly-2026-12.pdf"',
            (string) $download->headers->get('Content-Disposition')
        );
        $content = $download->getContent();
        $this->assertStringStartsWith('%PDF-1.4', $content);
        $this->assertStringContainsString('%%EOF', $content);

        $preview = $this->actingAs($user)->get(route('reports.export.pdf', [
            'period' => 'monthly',
            'month' => '2026-12',
            'preview' => 1,
        ]));

        $preview->assertOk();
        $this->assertStringContainsString('inline;', (string) $preview->headers->get('Content-Disposition'));
    }

    public function test_csv_export_returns_utf8_csv_and_neutralizes_formula_injection(): void
    {
        $user = User::factory()->create(['name' => 'Andi']);
        $wallet = Wallet::factory()->for($user)->create(['name' => 'Cash']);
        $cat = CategoryTransaction::factory()->for($user)->create([
            'name' => 'Misc',
            'type' => CategoryType::Expense,
        ]);

        Transaction::factory()->for($user)->create([
            'wallet_id' => $wallet->id,
            'category_transaction_id' => $cat->id,
            'type' => TransactionType::Expense,
            'amount' => 25_000,
            'description' => '=cmd|calc',
            'occurred_at' => '2026-12-10 09:00:00',
        ]);

        $response = $this->actingAs($user)->get(route('reports.export.csv', [
            'period' => 'monthly',
            'month' => '2026-12',
        ]));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("'=cmd|calc", $csv);
    }
}
