<?php

namespace App\Http\Controllers;

use App\Enums\TransactionType;
use App\Models\Transaction;
use App\Services\ReportPdfGenerator;
use App\Services\ReportService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportService $reportService,
        private readonly ReportPdfGenerator $pdfGenerator,
    ) {}

    /**
     * Display the interactive cash flow reports dashboard.
     */
    public function index(Request $request): View
    {
        $report = $this->reportService->build($request->user(), $request->query());

        return view('pages.reports.index', [
            'report' => $report,
            'period' => $report['period'],
            'summary' => $report['summary'],
            'buckets' => $report['buckets'],
            'chart' => $report['chart'],
            'expenseCategories' => $report['expense_categories'],
            'incomeCategories' => $report['income_categories'],
            'wallets' => $report['wallets'],
            'totalWalletBalance' => $report['total_wallet_balance'],
            'insights' => $report['insights'],
            'transactions' => $report['transactions'],
            'periodOptions' => ReportService::periodOptions(),
            'yearOptions' => $this->buildYearOptions((int) now()->year, (int) $report['period']['start']->year),
        ]);
    }

    /**
     * Export the active report period as a clean, easy-to-analyze PDF document.
     */
    public function exportPdf(Request $request): Response
    {
        $report = $this->reportService->build($request->user(), $request->query());
        $pdfBinary = $this->pdfGenerator->generate($report);

        $filename = 'dompetku-report-'.$report['period']['filename_slug'].'.pdf';
        $disposition = $request->boolean('preview') ? 'inline' : 'attachment';

        return response($pdfBinary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
            'Content-Length' => (string) strlen($pdfBinary),
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * Export the active report period as an Excel-friendly UTF-8 CSV file.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $report = $this->reportService->build($request->user(), $request->query());
        $filename = 'dompetku-report-'.$report['period']['filename_slug'].'.csv';

        return response()->streamDownload(function () use ($report): void {
            $handle = fopen('php://output', 'wb');
            if ($handle === false) {
                return;
            }

            // UTF-8 BOM for proper rendering in Microsoft Excel.
            fwrite($handle, "\xEF\xBB\xBF");

            $period = $report['period'];
            $summary = $report['summary'];

            fputcsv($handle, ['Dompetku Cash Flow Report']);
            fputcsv($handle, ['Period Type', $period['type_label']]);
            fputcsv($handle, ['Period Range', $period['label']]);
            fputcsv($handle, ['Account', $this->sanitizeCsvCell((string) $report['user_name'])]);
            fputcsv($handle, ['Generated At', $report['generated_at']->format('Y-m-d H:i:s')]);
            fputcsv($handle, []);

            fputcsv($handle, ['SUMMARY']);
            fputcsv($handle, ['Metric', 'Amount (IDR) / Value']);
            fputcsv($handle, ['Total Income', number_format((float) $summary['income'], 2, '.', '')]);
            fputcsv($handle, ['Total Expense', number_format((float) $summary['expense'], 2, '.', '')]);
            fputcsv($handle, ['Net Cash Flow', number_format((float) $summary['net'], 2, '.', '')]);
            fputcsv($handle, ['Savings Rate (%)', $summary['savings_rate'] !== null ? number_format((float) $summary['savings_rate'], 1, '.', '') : 'N/A']);
            fputcsv($handle, ['Internal Transfers (Excluded)', number_format((float) $summary['transfer_total'], 2, '.', '')]);
            fputcsv($handle, []);

            fputcsv($handle, ['CASH FLOW BREAKDOWN']);
            fputcsv($handle, ['Period', 'Income', 'Expense', 'Net Cash Flow', 'Cumulative Net']);
            foreach ($report['buckets'] as $bucket) {
                fputcsv($handle, [
                    $this->sanitizeCsvCell((string) $bucket['full_label']),
                    number_format((float) $bucket['income'], 2, '.', ''),
                    number_format((float) $bucket['expense'], 2, '.', ''),
                    number_format((float) $bucket['net'], 2, '.', ''),
                    number_format((float) $bucket['cumulative_net'], 2, '.', ''),
                ]);
            }
            fputcsv($handle, []);

            fputcsv($handle, ['TRANSACTIONS']);
            fputcsv($handle, ['Date & Time', 'Type', 'Category', 'Wallet', 'Description', 'Amount (IDR)', 'Cash Flow Effect']);
            foreach ($report['transactions'] as $tx) {
                /** @var Transaction $tx */
                $occurred = $tx->occurred_at instanceof CarbonInterface
                    ? $tx->occurred_at
                    : Carbon::parse($tx->occurred_at);
                $effect = match ($tx->type) {
                    TransactionType::Income => number_format((float) $tx->amount, 2, '.', ''),
                    TransactionType::Expense => number_format(-((float) $tx->amount), 2, '.', ''),
                    TransactionType::Transfer => '0.00',
                };

                fputcsv($handle, [
                    $occurred->format('Y-m-d H:i'),
                    $tx->type->label(),
                    $this->sanitizeCsvCell($tx->displayCategory()),
                    $this->sanitizeCsvCell($tx->displayWallet()),
                    $this->sanitizeCsvCell($tx->displayDescription()),
                    number_format((float) $tx->amount, 2, '.', ''),
                    $effect,
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * Build selectable year list covering recent history and the active report year.
     *
     * @return list<int>
     */
    private function buildYearOptions(int $currentYear, int $selectedYear): array
    {
        $minYear = min($currentYear - 5, $selectedYear);
        $maxYear = max($currentYear + 1, $selectedYear);

        return range($maxYear, $minYear);
    }

    /**
     * Neutralize spreadsheet formula prefixes in user-controlled CSV text fields.
     */
    private function sanitizeCsvCell(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
