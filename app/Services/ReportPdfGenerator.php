<?php

namespace App\Services;

use App\Enums\TransactionType;
use App\Models\Transaction;
use App\Models\Wallet;
use Carbon\Carbon;
use Carbon\CarbonInterface;

class ReportPdfGenerator
{
    private const PAGE_WIDTH = 595.28;   // A4 portrait width in points

    private const PAGE_HEIGHT = 841.89;  // A4 portrait height in points

    private const MARGIN_X = 40.0;

    private const CONTENT_WIDTH = 515.28; // PAGE_WIDTH - 2 * MARGIN_X

    private const BOTTOM_LIMIT = 56.0;

    private const MAX_LEDGER_ROWS = 250;

    /** @var list<string> */
    private array $pages = [];

    private string $currentStream = '';

    private float $y = 0.0;

    /** @var array<string, mixed> */
    private array $report = [];

    /**
     * Approximate Helvetica glyph widths (units per 1000 em) for precise alignment and wrapping.
     *
     * @var array<string, int>
     */
    private const HELVETICA_WIDTHS = [
        ' ' => 278, '!' => 278, '"' => 355, '#' => 556, '$' => 556, '%' => 889,
        '&' => 667, '\'' => 191, '(' => 333, ')' => 333, '*' => 389, '+' => 584,
        ',' => 278, '-' => 333, '.' => 278, '/' => 278, '0' => 556, '1' => 556,
        '2' => 556, '3' => 556, '4' => 556, '5' => 556, '6' => 556, '7' => 556,
        '8' => 556, '9' => 556, ':' => 278, ';' => 278, '<' => 584, '=' => 584,
        '>' => 584, '?' => 556, '@' => 1015, 'A' => 667, 'B' => 667, 'C' => 722,
        'D' => 722, 'E' => 667, 'F' => 611, 'G' => 778, 'H' => 722, 'I' => 278,
        'J' => 500, 'K' => 667, 'L' => 556, 'M' => 833, 'N' => 722, 'O' => 778,
        'P' => 667, 'Q' => 778, 'R' => 722, 'S' => 667, 'T' => 611, 'U' => 722,
        'V' => 667, 'W' => 944, 'X' => 667, 'Y' => 667, 'Z' => 611, '[' => 278,
        '\\' => 278, ']' => 278, '^' => 469, '_' => 556, '`' => 333, 'a' => 556,
        'b' => 556, 'c' => 500, 'd' => 556, 'e' => 556, 'f' => 278, 'g' => 556,
        'h' => 556, 'i' => 222, 'j' => 222, 'k' => 500, 'l' => 222, 'm' => 833,
        'n' => 556, 'o' => 556, 'p' => 556, 'q' => 556, 'r' => 333, 's' => 500,
        't' => 278, 'u' => 556, 'v' => 500, 'w' => 722, 'x' => 500, 'y' => 500,
        'z' => 500, '{' => 334, '|' => 260, '}' => 334, '~' => 584,
    ];

    // Brand & UI color palette (RGB 0..1)
    private const C_EMERALD = [0.020, 0.588, 0.412];       // #059669

    private const C_EMERALD_DARK = [0.016, 0.471, 0.341];  // #047857

    private const C_EMERALD_SOFT = [0.925, 0.992, 0.961];  // #ECFDF5

    private const C_EMERALD_BDR = [0.655, 0.953, 0.816];   // #A7F3D0

    private const C_RED = [0.863, 0.149, 0.149];           // #DC2626

    private const C_RED_BAR = [0.918, 0.443, 0.475];       // #EA7179

    private const C_RED_SOFT = [0.996, 0.949, 0.949];      // #FEF2F2

    private const C_RED_BDR = [0.996, 0.792, 0.792];       // #FECACA

    private const C_BLUE = [0.145, 0.388, 0.922];          // #2563EB

    private const C_INK = [0.059, 0.090, 0.165];           // #0F172A

    private const C_SLATE = [0.278, 0.333, 0.412];         // #475569

    private const C_MUTED = [0.392, 0.455, 0.545];         // #64748B

    private const C_LIGHT_TEXT = [0.580, 0.639, 0.722];    // #94A3B8

    private const C_BORDER = [0.886, 0.910, 0.941];        // #E2E8F0

    private const C_GRID = [0.945, 0.961, 0.976];          // #F1F5F9

    private const C_SURFACE = [0.973, 0.980, 0.988];       // #F8FAFC

    private const C_WHITE = [1.0, 1.0, 1.0];

    /**
     * Render a clean, easy-to-analyze PDF 1.4 binary string for a report payload.
     *
     * @param  array<string, mixed>  $report
     */
    public function generate(array $report): string
    {
        $this->pages = [];
        $this->currentStream = '';
        $this->report = $report;

        // Page 1: Executive Summary & Visual Analysis
        $this->startPage(withTopAccent: true);
        $this->drawHeader();
        $this->drawKpiCards();
        $this->drawCashFlowChart();
        $this->drawInsightsBox();
        $this->drawCategoryBreakdowns();

        // Page 2+: Period Breakdown Table, Wallet Snapshot & Transaction Ledger
        $this->startPage(withTopAccent: false);
        $this->drawContinuationHeader('Detailed Cash Flow & Activity');
        $this->drawPeriodBreakdownTable();
        $this->drawWalletSnapshot();
        $this->drawTransactionLedger();

        $this->commitCurrentPage();

        // Stamp consistent headers/footers ("Page X of Y") on all pages.
        $totalPages = count($this->pages);
        $periodLabel = (string) ($this->report['period']['label'] ?? '');
        for ($i = 0; $i < $totalPages; $i++) {
            $footer = $this->buildFooterStream($periodLabel, $i + 1, $totalPages);
            $this->pages[$i] .= $footer;
        }

        return $this->compilePdf();
    }

    private function startPage(bool $withTopAccent): void
    {
        if ($this->currentStream !== '') {
            $this->commitCurrentPage();
        }

        $this->currentStream = '';

        if ($withTopAccent) {
            $this->rect(0, self::PAGE_HEIGHT - 5, self::PAGE_WIDTH, 5, self::C_EMERALD);
            $this->y = self::PAGE_HEIGHT - 34;
        } else {
            $this->rect(0, self::PAGE_HEIGHT - 3, self::PAGE_WIDTH, 3, self::C_EMERALD);
            $this->y = self::PAGE_HEIGHT - 32;
        }
    }

    private function commitCurrentPage(): void
    {
        if ($this->currentStream !== '') {
            $this->pages[] = $this->currentStream;
            $this->currentStream = '';
        }
    }

    private function ensureSpace(float $neededHeight, ?callable $onNewPage = null): void
    {
        if (($this->y - $neededHeight) < self::BOTTOM_LIMIT) {
            $this->startPage(withTopAccent: false);
            $this->drawContinuationHeader('Cash Flow Report (Continued)');
            if ($onNewPage !== null) {
                $onNewPage();
            }
        }
    }

    private function drawHeader(): void
    {
        $period = $this->report['period'];
        $generatedAt = $this->report['generated_at'] instanceof CarbonInterface
            ? $this->report['generated_at']->format('d M Y, H:i')
            : now()->format('d M Y, H:i');
        $userName = (string) ($this->report['user_name'] ?? 'User');

        // Brand pill mark on left
        $this->roundedRect(self::MARGIN_X, $this->y - 26, 26, 26, 5, self::C_EMERALD);
        $this->textCentered('D', self::MARGIN_X + 13, $this->y - 18, 14, self::C_WHITE, true);

        $this->text('DOMPETKU', self::MARGIN_X + 34, $this->y - 9, 8.5, self::C_EMERALD_DARK, true);
        $this->text('Personal Finance', self::MARGIN_X + 34, $this->y - 20, 7.5, self::C_MUTED, false);

        // Period badge on right
        $badgeText = strtoupper((string) ($period['type_label'] ?? 'Report')).' REPORT';
        $badgeWidth = $this->measureWidth($badgeText, 7.5, true) + 18;
        $badgeX = self::MARGIN_X + self::CONTENT_WIDTH - $badgeWidth;
        $this->roundedRect($badgeX, $this->y - 18, $badgeWidth, 17, 8, self::C_EMERALD_SOFT, self::C_EMERALD_BDR, 0.7);
        $this->textCentered($badgeText, $badgeX + ($badgeWidth / 2), $this->y - 12.2, 7.5, self::C_EMERALD_DARK, true);

        $this->y -= 44;

        // Report headline
        $this->text('Cash Flow Report', self::MARGIN_X, $this->y, 19, self::C_INK, true);
        $this->textRight(
            'Generated '.$generatedAt,
            self::MARGIN_X + self::CONTENT_WIDTH,
            $this->y + 1,
            7.5,
            self::C_LIGHT_TEXT,
            false
        );

        $this->y -= 14;
        $subLine = $period['label'].'  |  Account: '.$userName;
        $this->text($this->truncate($subLine, self::CONTENT_WIDTH, 8.5, false), self::MARGIN_X, $this->y, 8.5, self::C_MUTED, false);

        $this->y -= 12;
        $this->line(self::MARGIN_X, $this->y, self::MARGIN_X + self::CONTENT_WIDTH, $this->y, self::C_BORDER, 0.8);
        $this->y -= 16;
    }

    private function drawContinuationHeader(string $sectionTitle): void
    {
        $period = $this->report['period'];
        $this->text('DOMPETKU', self::MARGIN_X, $this->y, 8, self::C_EMERALD_DARK, true);
        $this->text('  /  '.$sectionTitle, self::MARGIN_X + $this->measureWidth('DOMPETKU', 8, true), $this->y, 8, self::C_MUTED, false);
        $this->textRight($period['label'], self::MARGIN_X + self::CONTENT_WIDTH, $this->y, 8, self::C_MUTED, false);

        $this->y -= 8;
        $this->line(self::MARGIN_X, $this->y, self::MARGIN_X + self::CONTENT_WIDTH, $this->y, self::C_BORDER, 0.6);
        $this->y -= 20;
    }

    private function drawKpiCards(): void
    {
        $summary = $this->report['summary'];
        $gap = 10.0;
        $cardWidth = (self::CONTENT_WIDTH - ($gap * 3)) / 4;
        $cardHeight = 62.0;
        $topY = $this->y;
        $bottomY = $topY - $cardHeight;

        $netColor = match ($summary['status']) {
            'surplus' => self::C_EMERALD_DARK,
            'deficit' => self::C_RED,
            default => self::C_INK,
        };
        $netBg = match ($summary['status']) {
            'surplus' => self::C_EMERALD_SOFT,
            'deficit' => self::C_RED_SOFT,
            default => self::C_SURFACE,
        };
        $netBorder = match ($summary['status']) {
            'surplus' => self::C_EMERALD_BDR,
            'deficit' => self::C_RED_BDR,
            default => self::C_BORDER,
        };

        $savingsText = $summary['savings_rate'] !== null
            ? number_format((float) $summary['savings_rate'], 1).'%'
            : 'N/A';
        $savingsSub = match (true) {
            $summary['savings_rate'] === null => 'No income recorded',
            $summary['savings_rate'] >= 20 => 'Healthy (>= 20%)',
            $summary['savings_rate'] >= 0 => 'Below 20% target',
            default => 'Spending > income',
        };
        $savingsColor = match (true) {
            $summary['savings_rate'] === null => self::C_MUTED,
            $summary['savings_rate'] >= 20 => self::C_EMERALD_DARK,
            $summary['savings_rate'] >= 0 => self::C_INK,
            default => self::C_RED,
        };

        $expenseSub = $summary['expense_ratio'] !== null
            ? $summary['expense_count'].' tx | '.number_format((float) $summary['expense_ratio'], 0).'% of inc.'
            : $summary['expense_count'].' transaction'.($summary['expense_count'] === 1 ? '' : 's');

        $netPrefix = $summary['net'] > 0 ? '+' : '';
        $netSubtitle = ucfirst((string) $summary['status']);
        if ($summary['previous_income'] > 0 || $summary['previous_expense'] > 0) {
            $diffPrefix = $summary['net_change'] >= 0 ? '+' : '';
            $netSubtitle .= ' ('.$diffPrefix.$this->formatCompactRupiah($summary['net_change']).')';
        }

        $cards = [
            [
                'label' => 'TOTAL INCOME',
                'value' => Wallet::formatRupiah($summary['income']),
                'sub' => $summary['income_count'].' transaction'.($summary['income_count'] === 1 ? '' : 's'),
                'value_color' => self::C_EMERALD_DARK,
                'bg' => self::C_WHITE,
                'border' => self::C_BORDER,
                'accent' => self::C_EMERALD,
            ],
            [
                'label' => 'TOTAL EXPENSE',
                'value' => Wallet::formatRupiah($summary['expense']),
                'sub' => $expenseSub,
                'value_color' => self::C_RED,
                'bg' => self::C_WHITE,
                'border' => self::C_BORDER,
                'accent' => self::C_RED_BAR,
            ],
            [
                'label' => 'NET CASH FLOW',
                'value' => $netPrefix.Wallet::formatRupiah($summary['net']),
                'sub' => $netSubtitle,
                'value_color' => $netColor,
                'bg' => $netBg,
                'border' => $netBorder,
                'accent' => $netColor,
            ],
            [
                'label' => 'SAVINGS RATE',
                'value' => $savingsText,
                'sub' => $savingsSub,
                'value_color' => $savingsColor,
                'bg' => self::C_WHITE,
                'border' => self::C_BORDER,
                'accent' => self::C_BLUE,
            ],
        ];

        foreach ($cards as $i => $card) {
            $x = self::MARGIN_X + ($i * ($cardWidth + $gap));
            $this->roundedRect($x, $bottomY, $cardWidth, $cardHeight, 5, $card['bg'], $card['border'], 0.7);
            // Subtle top indicator strip
            $this->rect($x + 10, $topY - 3, 22, 2.2, $card['accent']);

            $this->text($card['label'], $x + 10, $topY - 17, 6.5, self::C_MUTED, true);

            // Auto-scale value font slightly if IDR figure is very long
            $valSize = 12.0;
            $maxTextW = $cardWidth - 20;
            while ($valSize > 8.5 && $this->measureWidth($card['value'], $valSize, true) > $maxTextW) {
                $valSize -= 0.5;
            }
            $this->text(
                $this->truncate($card['value'], $maxTextW, $valSize, true),
                $x + 10,
                $topY - 36,
                $valSize,
                $card['value_color'],
                true
            );

            $this->text(
                $this->truncate($card['sub'], $maxTextW, 7.0, false),
                $x + 10,
                $topY - 51,
                7.0,
                self::C_MUTED,
                false
            );
        }

        $this->y = $bottomY - 16;
    }

    private function drawCashFlowChart(): void
    {
        $buckets = $this->report['buckets'];
        $cardHeight = 190.0;
        $topY = $this->y;
        $bottomY = $topY - $cardHeight;

        $this->roundedRect(self::MARGIN_X, $bottomY, self::CONTENT_WIDTH, $cardHeight, 5, self::C_WHITE, self::C_BORDER, 0.7);

        // Card header
        $this->text('Cash Flow Trend', self::MARGIN_X + 14, $topY - 18, 10, self::C_INK, true);
        $this->text('Income vs Expense with Net Cash Flow line', self::MARGIN_X + 14, $topY - 29, 7.2, self::C_MUTED, false);

        // Inline legend on right
        $legendY = $topY - 17;
        $lx = self::MARGIN_X + self::CONTENT_WIDTH - 14;

        $netLabel = 'Net';
        $lx -= $this->measureWidth($netLabel, 7.2, false);
        $this->text($netLabel, $lx, $legendY, 7.2, self::C_SLATE, false);
        $lx -= 14;
        $this->line($lx, $legendY + 2.4, $lx + 10, $legendY + 2.4, self::C_INK, 1.5);
        $this->circle($lx + 5, $legendY + 2.4, 2.0, self::C_INK);

        $lx -= 14;
        $expLabel = 'Expense';
        $lx -= $this->measureWidth($expLabel, 7.2, false);
        $this->text($expLabel, $lx, $legendY, 7.2, self::C_SLATE, false);
        $lx -= 11;
        $this->roundedRect($lx, $legendY - 0.8, 7, 7, 1.5, self::C_RED_BAR);

        $lx -= 14;
        $incLabel = 'Income';
        $lx -= $this->measureWidth($incLabel, 7.2, false);
        $this->text($incLabel, $lx, $legendY, 7.2, self::C_SLATE, false);
        $lx -= 11;
        $this->roundedRect($lx, $legendY - 0.8, 7, 7, 1.5, self::C_EMERALD);

        // Plot bounds
        $plotLeft = self::MARGIN_X + 58;
        $plotRight = self::MARGIN_X + self::CONTENT_WIDTH - 16;
        $plotTop = $topY - 46;
        $plotBottom = $bottomY + 30;
        $plotW = $plotRight - $plotLeft;
        $plotH = $plotTop - $plotBottom;

        if ($buckets === []) {
            $this->textCentered('No data available for chart.', $plotLeft + ($plotW / 2), $plotBottom + ($plotH / 2), 8.5, self::C_MUTED, false);
            $this->y = $bottomY - 16;

            return;
        }

        // Compute clean zero-aligned scale steps (so Rp 0 always sits cleanly on a labeled tick)
        $maxVal = 0.0;
        $minVal = 0.0;
        foreach ($buckets as $b) {
            $maxVal = max($maxVal, (float) $b['income'], (float) $b['expense'], (float) $b['net']);
            $minVal = min($minVal, (float) $b['net']);
        }

        if ($maxVal <= 0 && $minVal >= 0) {
            $maxVal = 100000.0;
        }

        $totalSpan = max(1.0, $maxVal - $minVal);
        $step = $this->niceStep($totalSpan / 4);
        $niceMax = ceil($maxVal / $step) * $step;
        $niceMin = $minVal < 0 ? floor($minVal / $step) * $step : 0.0;
        if ($niceMax <= $niceMin) {
            $niceMax = $niceMin + $step;
        }
        $range = $niceMax - $niceMin;

        $toY = fn (float $val): float => $plotBottom + (($val - $niceMin) / $range) * $plotH;
        $zeroY = $toY(0.0);

        // Horizontal gridlines & Y-axis labels aligned precisely on step multiples including Rp 0
        for ($tick = $niceMin; $tick <= $niceMax + ($step * 0.01); $tick += $step) {
            $isZero = abs($tick) < ($step * 0.01);
            $gy = $toY($isZero ? 0.0 : $tick);
            $this->line(
                $plotLeft,
                $gy,
                $plotRight,
                $gy,
                $isZero ? self::C_LIGHT_TEXT : self::C_GRID,
                $isZero ? 0.85 : 0.7
            );
            $this->textRight(
                $this->formatAxisRupiah($isZero ? 0.0 : $tick),
                $plotLeft - 6,
                $gy - 2.3,
                6.5,
                $isZero ? self::C_SLATE : self::C_LIGHT_TEXT,
                false
            );
        }

        // Bars + Net line coordinates
        $count = count($buckets);
        $slotW = $plotW / $count;
        $barGroupW = min(28.0, $slotW * 0.66);
        $barGap = min(3.0, $barGroupW * 0.14);
        $barW = max(2.0, ($barGroupW - $barGap) / 2);

        $labelSkip = match (true) {
            $count > 24 => 4,
            $count > 14 => 2,
            default => 1,
        };
        $labelSize = $count > 10 ? 5.8 : 6.7;

        $netPoints = [];

        foreach ($buckets as $i => $b) {
            $centerX = $plotLeft + ($slotW * $i) + ($slotW / 2);
            $income = (float) $b['income'];
            $expense = (float) $b['expense'];
            $net = (float) $b['net'];

            // Income bar
            if ($income > 0) {
                $barH = max(1.5, $toY($income) - $zeroY);
                $this->rect($centerX - ($barGap / 2) - $barW, $zeroY, $barW, $barH, self::C_EMERALD);
            }

            // Expense bar
            if ($expense > 0) {
                $barH = max(1.5, $toY($expense) - $zeroY);
                $this->rect($centerX + ($barGap / 2), $zeroY, $barW, $barH, self::C_RED_BAR);
            }

            $netPoints[] = [$centerX, $toY($net), $net];

            if ($i % $labelSkip === 0 || $i === $count - 1) {
                $lbl = $this->truncate((string) $b['label'], $slotW * $labelSkip + 2, $labelSize, false);
                $this->textCentered($lbl, $centerX, $plotBottom - 13, $labelSize, self::C_MUTED, false);
            }
        }

        // Draw Net Cash Flow line overlay on top of bars
        if (count($netPoints) >= 2) {
            for ($i = 0; $i < count($netPoints) - 1; $i++) {
                $this->line(
                    $netPoints[$i][0],
                    $netPoints[$i][1],
                    $netPoints[$i + 1][0],
                    $netPoints[$i + 1][1],
                    self::C_INK,
                    1.3
                );
            }
        }
        foreach ($netPoints as [$px, $py, $netVal]) {
            $dotColor = $netVal < 0 ? self::C_RED : self::C_INK;
            $this->circle($px, $py, 2.2, self::C_WHITE);
            $this->circle($px, $py, 1.6, $dotColor);
        }

        if ($this->report['summary']['cashflow_count'] === 0) {
            $this->roundedRect($plotLeft + ($plotW / 2) - 85, $plotBottom + ($plotH / 2) - 11, 170, 22, 4, self::C_SURFACE, self::C_BORDER, 0.5);
            $this->textCentered('No income or expense in this period', $plotLeft + ($plotW / 2), $plotBottom + ($plotH / 2) - 2.5, 7.5, self::C_MUTED, false);
        }

        $this->y = $bottomY - 16;
    }

    private function drawInsightsBox(): void
    {
        $insights = array_slice($this->report['insights'] ?? [], 0, 5);
        if ($insights === []) {
            return;
        }

        // Pre-wrap text lines to calculate exact dynamic box height
        $textMaxWidth = self::CONTENT_WIDTH - 42;
        $prepared = [];
        $contentHeight = 28.0; // header spacing

        foreach ($insights as $item) {
            $title = (string) ($item['title'] ?? '');
            $detail = (string) ($item['detail'] ?? '');
            $lineText = $title !== '' ? $title.': '.$detail : $detail;
            $wrapped = $this->wrapText($lineText, $textMaxWidth, 7.8, false);
            $prepared[] = [
                'tone' => (string) ($item['tone'] ?? 'neutral'),
                'title' => $title,
                'detail' => $detail,
                'lines' => $wrapped,
            ];
            $contentHeight += (count($wrapped) * 11.2) + 4.0;
        }
        $contentHeight += 6.0;

        $this->ensureSpace($contentHeight + 12);

        $topY = $this->y;
        $bottomY = $topY - $contentHeight;

        $this->roundedRect(self::MARGIN_X, $bottomY, self::CONTENT_WIDTH, $contentHeight, 5, self::C_SURFACE, self::C_BORDER, 0.7);
        $this->rect(self::MARGIN_X, $bottomY + 3, 3.2, $contentHeight - 6, self::C_EMERALD);

        $this->text('Key Insights & Analysis', self::MARGIN_X + 14, $topY - 16, 9.5, self::C_INK, true);

        $cursorY = $topY - 31;
        foreach ($prepared as $item) {
            $dotColor = match ($item['tone']) {
                'positive' => self::C_EMERALD,
                'warning' => self::C_RED,
                'info' => self::C_BLUE,
                default => self::C_MUTED,
            };

            $this->circle(self::MARGIN_X + 18, $cursorY + 2.4, 2.3, $dotColor);

            foreach ($item['lines'] as $lineIdx => $line) {
                $prefix = $this->normalizeText($item['title'].':');
                if ($lineIdx === 0 && $item['title'] !== '' && str_starts_with($line, $prefix)) {
                    $rest = ltrim(substr($line, strlen($prefix)));
                    $this->text($prefix, self::MARGIN_X + 27, $cursorY, 7.8, self::C_INK, true);
                    $offsetX = $this->measureWidth($prefix, 7.8, true) + 3.0;
                    $this->text($rest, self::MARGIN_X + 27 + $offsetX, $cursorY, 7.8, self::C_SLATE, false);
                } else {
                    $this->text($line, self::MARGIN_X + 27, $cursorY, 7.8, self::C_SLATE, false);
                }
                $cursorY -= 11.2;
            }
            $cursorY -= 4.0;
        }

        $this->y = $bottomY - 16;
    }

    private function drawCategoryBreakdowns(): void
    {
        $expenseCats = array_slice($this->report['expense_categories'] ?? [], 0, 6);
        $incomeCats = array_slice($this->report['income_categories'] ?? [], 0, 6);

        $rowCount = max(count($expenseCats), count($incomeCats), 1);
        $cardHeight = 42.0 + ($rowCount * 28.0);
        $this->ensureSpace($cardHeight + 10);

        $gap = 12.0;
        $colW = (self::CONTENT_WIDTH - $gap) / 2;
        $topY = $this->y;
        $bottomY = $topY - $cardHeight;

        $this->drawCategoryCard(
            self::MARGIN_X,
            $topY,
            $colW,
            $cardHeight,
            'Top Spending Categories',
            'Share of total expenses',
            $expenseCats,
            self::C_RED_BAR,
            'No expense recorded.'
        );

        $this->drawCategoryCard(
            self::MARGIN_X + $colW + $gap,
            $topY,
            $colW,
            $cardHeight,
            'Income Sources',
            'Share of total income',
            $incomeCats,
            self::C_EMERALD,
            'No income recorded.'
        );

        $this->y = $bottomY - 14;
    }

    /**
     * @param  list<array<string, mixed>>  $categories
     * @param  array{0: float, 1: float, 2: float}  $barColor
     */
    private function drawCategoryCard(
        float $x,
        float $topY,
        float $width,
        float $height,
        string $title,
        string $subtitle,
        array $categories,
        array $barColor,
        string $emptyText
    ): void {
        $bottomY = $topY - $height;
        $this->roundedRect($x, $bottomY, $width, $height, 5, self::C_WHITE, self::C_BORDER, 0.7);
        $this->text($title, $x + 12, $topY - 17, 9.5, self::C_INK, true);
        $this->text($subtitle, $x + 12, $topY - 27, 7.0, self::C_MUTED, false);

        if ($categories === []) {
            $this->text($emptyText, $x + 12, $topY - 50, 7.8, self::C_MUTED, false);

            return;
        }

        $barW = $width - 24;
        $cursorY = $topY - 45;

        foreach ($categories as $cat) {
            $pct = max(0.0, min(100.0, (float) ($cat['percent'] ?? 0)));
            $name = (string) ($cat['name'] ?? '-');
            $amtText = (string) ($cat['formatted_amount'] ?? Wallet::formatRupiah(0));
            $rightText = $amtText.' ('.number_format($pct, 1).'%)';
            $rightW = $this->measureWidth($rightText, 7.2, false);

            $this->text(
                $this->truncate($name, $barW - $rightW - 8, 7.6, true),
                $x + 12,
                $cursorY,
                7.6,
                self::C_INK,
                true
            );
            $this->textRight($rightText, $x + $width - 12, $cursorY, 7.2, self::C_SLATE, false);

            // Progress bar track + fill
            $trackY = $cursorY - 8.5;
            $this->roundedRect($x + 12, $trackY, $barW, 4.2, 2, self::C_GRID);
            if ($pct > 0) {
                $fillW = max(3.5, ($barW * $pct) / 100);
                $this->roundedRect($x + 12, $trackY, $fillW, 4.2, 2, $barColor);
            }

            $cursorY -= 28.0;
        }
    }

    private function drawPeriodBreakdownTable(): void
    {
        $buckets = $this->report['buckets'] ?? [];
        $summary = $this->report['summary'];

        $this->text('Cash Flow Breakdown by Period', self::MARGIN_X, $this->y, 11, self::C_INK, true);
        $this->y -= 13;
        $this->text('Transfers between wallets are excluded from cash flow totals.', self::MARGIN_X, $this->y, 7.4, self::C_MUTED, false);
        $this->y -= 12;

        $cols = [
            ['label' => 'Period', 'w' => 145.28, 'align' => 'L'],
            ['label' => 'Income', 'w' => 92.5, 'align' => 'R'],
            ['label' => 'Expense', 'w' => 92.5, 'align' => 'R'],
            ['label' => 'Net Cash Flow', 'w' => 92.5, 'align' => 'R'],
            ['label' => 'Cumulative Net', 'w' => 92.5, 'align' => 'R'],
        ];

        $drawHeader = function () use ($cols): void {
            $headerH = 20.0;
            $this->rect(self::MARGIN_X, $this->y - $headerH, self::CONTENT_WIDTH, $headerH, self::C_SURFACE, self::C_BORDER, 0.5);
            $cx = self::MARGIN_X;
            foreach ($cols as $col) {
                if ($col['align'] === 'R') {
                    $this->textRight(strtoupper($col['label']), $cx + $col['w'] - 7, $this->y - 13, 6.8, self::C_MUTED, true);
                } else {
                    $this->text(strtoupper($col['label']), $cx + 7, $this->y - 13, 6.8, self::C_MUTED, true);
                }
                $cx += $col['w'];
            }
            $this->y -= $headerH;
        };

        $this->ensureSpace(44);
        $drawHeader();

        $rowH = 18.0;
        foreach ($buckets as $idx => $bucket) {
            $this->ensureSpace($rowH + 4, $drawHeader);

            if ($idx % 2 === 1) {
                $this->rect(self::MARGIN_X, $this->y - $rowH, self::CONTENT_WIDTH, $rowH, [0.988, 0.992, 0.996]);
            }

            $net = (float) $bucket['net'];
            $cum = (float) $bucket['cumulative_net'];
            $netPrefix = $net > 0 ? '+' : '';
            $cumPrefix = $cum > 0 ? '+' : '';

            $netColor = $net > 0 ? self::C_EMERALD_DARK : ($net < 0 ? self::C_RED : self::C_MUTED);
            $cumColor = $cum > 0 ? self::C_EMERALD_DARK : ($cum < 0 ? self::C_RED : self::C_SLATE);

            $cx = self::MARGIN_X;
            $this->text(
                $this->truncate((string) $bucket['full_label'], $cols[0]['w'] - 12, 7.6, false),
                $cx + 7,
                $this->y - 12,
                7.6,
                self::C_INK,
                false
            );
            $cx += $cols[0]['w'];

            $this->textRight(
                Wallet::formatRupiah($bucket['income']),
                $cx + $cols[1]['w'] - 7,
                $this->y - 12,
                7.5,
                $bucket['income'] > 0 ? self::C_EMERALD_DARK : self::C_LIGHT_TEXT,
                false
            );
            $cx += $cols[1]['w'];

            $this->textRight(
                Wallet::formatRupiah($bucket['expense']),
                $cx + $cols[2]['w'] - 7,
                $this->y - 12,
                7.5,
                $bucket['expense'] > 0 ? self::C_SLATE : self::C_LIGHT_TEXT,
                false
            );
            $cx += $cols[2]['w'];

            $this->textRight(
                $netPrefix.Wallet::formatRupiah($net),
                $cx + $cols[3]['w'] - 7,
                $this->y - 12,
                7.5,
                $netColor,
                true
            );
            $cx += $cols[3]['w'];

            $this->textRight(
                $cumPrefix.Wallet::formatRupiah($cum),
                $cx + $cols[4]['w'] - 7,
                $this->y - 12,
                7.5,
                $cumColor,
                false
            );

            $this->y -= $rowH;
            $this->line(self::MARGIN_X, $this->y, self::MARGIN_X + self::CONTENT_WIDTH, $this->y, self::C_GRID, 0.5);
        }

        // Total row
        $this->ensureSpace(24);
        $totalH = 21.0;
        $this->rect(self::MARGIN_X, $this->y - $totalH, self::CONTENT_WIDTH, $totalH, self::C_EMERALD_SOFT, self::C_EMERALD_BDR, 0.6);

        $netPrefix = $summary['net'] > 0 ? '+' : '';
        $netColor = $summary['net'] > 0 ? self::C_EMERALD_DARK : ($summary['net'] < 0 ? self::C_RED : self::C_INK);

        $cx = self::MARGIN_X;
        $this->text('TOTAL', $cx + 7, $this->y - 13.5, 7.6, self::C_INK, true);
        $cx += $cols[0]['w'];
        $this->textRight(Wallet::formatRupiah($summary['income']), $cx + $cols[1]['w'] - 7, $this->y - 13.5, 7.6, self::C_EMERALD_DARK, true);
        $cx += $cols[1]['w'];
        $this->textRight(Wallet::formatRupiah($summary['expense']), $cx + $cols[2]['w'] - 7, $this->y - 13.5, 7.6, self::C_RED, true);
        $cx += $cols[2]['w'];
        $this->textRight($netPrefix.Wallet::formatRupiah($summary['net']), $cx + $cols[3]['w'] - 7, $this->y - 13.5, 7.6, $netColor, true);
        $cx += $cols[3]['w'];
        $this->textRight($netPrefix.Wallet::formatRupiah($summary['net']), $cx + $cols[4]['w'] - 7, $this->y - 13.5, 7.6, $netColor, true);

        $this->y -= ($totalH + 18);
    }

    private function drawWalletSnapshot(): void
    {
        $wallets = $this->report['wallets'] ?? [];
        if ($wallets === []) {
            return;
        }

        $totalBalance = (float) ($this->report['total_wallet_balance'] ?? 0);
        $perRow = 3;
        $rows = (int) ceil(count($wallets) / $perRow);
        $cardH = 38.0 + ($rows * 26.0);

        $this->ensureSpace($cardH + 12);

        $topY = $this->y;
        $bottomY = $topY - $cardH;
        $this->roundedRect(self::MARGIN_X, $bottomY, self::CONTENT_WIDTH, $cardH, 5, self::C_SURFACE, self::C_BORDER, 0.7);

        $this->text('Current Active Wallet Balances', self::MARGIN_X + 12, $topY - 16, 9, self::C_INK, true);
        $this->textRight(
            'Total: '.Wallet::formatRupiah($totalBalance),
            self::MARGIN_X + self::CONTENT_WIDTH - 12,
            $topY - 16,
            8.5,
            self::C_EMERALD_DARK,
            true
        );

        $cellGap = 10.0;
        $innerW = self::CONTENT_WIDTH - 24;
        $cellW = ($innerW - ($cellGap * ($perRow - 1))) / $perRow;

        foreach ($wallets as $idx => $wallet) {
            $r = intdiv($idx, $perRow);
            $c = $idx % $perRow;
            $wx = self::MARGIN_X + 12 + ($c * ($cellW + $cellGap));
            $wy = $topY - 28 - ($r * 26.0);

            $this->roundedRect($wx, $wy - 20, $cellW, 20, 3, self::C_WHITE, self::C_BORDER, 0.45);
            $this->text(
                $this->truncate((string) $wallet['name'], $cellW * 0.52, 7.2, true),
                $wx + 7,
                $wy - 12.5,
                7.2,
                self::C_INK,
                true
            );
            $this->textRight(
                (string) $wallet['formatted_balance'],
                $wx + $cellW - 7,
                $wy - 12.5,
                7.2,
                self::C_SLATE,
                false
            );
        }

        $this->y = $bottomY - 18;
    }

    private function drawTransactionLedger(): void
    {
        $transactions = $this->report['transactions'];
        $totalCount = $transactions->count();

        $this->ensureSpace(58);

        $this->text('Transaction Details', self::MARGIN_X, $this->y, 11, self::C_INK, true);
        $subtitle = $totalCount === 0
            ? 'No transactions found in this period.'
            : ($totalCount > self::MAX_LEDGER_ROWS
                ? 'Showing the latest '.self::MAX_LEDGER_ROWS.' of '.$totalCount.' transactions. Export CSV for the full list.'
                : $totalCount.' transaction'.($totalCount === 1 ? '' : 's').' recorded in this period.');
        $this->y -= 12;
        $this->text($subtitle, self::MARGIN_X, $this->y, 7.4, self::C_MUTED, false);
        $this->y -= 12;

        if ($totalCount === 0) {
            $this->roundedRect(self::MARGIN_X, $this->y - 34, self::CONTENT_WIDTH, 34, 4, self::C_SURFACE, self::C_BORDER, 0.6);
            $this->textCentered('No activity recorded during this period.', self::MARGIN_X + (self::CONTENT_WIDTH / 2), $this->y - 20, 8, self::C_MUTED, false);
            $this->y -= 44;

            return;
        }

        $cols = [
            ['label' => 'Date', 'w' => 64.0, 'align' => 'L'],
            ['label' => 'Description', 'w' => 143.28, 'align' => 'L'],
            ['label' => 'Category', 'w' => 84.0, 'align' => 'L'],
            ['label' => 'Wallet', 'w' => 88.0, 'align' => 'L'],
            ['label' => 'Type', 'w' => 48.0, 'align' => 'C'],
            ['label' => 'Amount', 'w' => 88.0, 'align' => 'R'],
        ];

        $drawHeader = function () use ($cols): void {
            $headerH = 19.0;
            $this->rect(self::MARGIN_X, $this->y - $headerH, self::CONTENT_WIDTH, $headerH, self::C_SURFACE, self::C_BORDER, 0.5);
            $cx = self::MARGIN_X;
            foreach ($cols as $col) {
                $label = strtoupper($col['label']);
                if ($col['align'] === 'R') {
                    $this->textRight($label, $cx + $col['w'] - 6, $this->y - 12.2, 6.6, self::C_MUTED, true);
                } elseif ($col['align'] === 'C') {
                    $this->textCentered($label, $cx + ($col['w'] / 2), $this->y - 12.2, 6.6, self::C_MUTED, true);
                } else {
                    $this->text($label, $cx + 6, $this->y - 12.2, 6.6, self::C_MUTED, true);
                }
                $cx += $col['w'];
            }
            $this->y -= $headerH;
        };

        $drawHeader();

        $rowH = 17.0;
        $displayRows = $transactions->take(self::MAX_LEDGER_ROWS)->values();

        foreach ($displayRows as $idx => $tx) {
            /** @var Transaction $tx */
            $this->ensureSpace($rowH + 4, $drawHeader);

            if ($idx % 2 === 1) {
                $this->rect(self::MARGIN_X, $this->y - $rowH, self::CONTENT_WIDTH, $rowH, [0.988, 0.992, 0.996]);
            }

            $occurred = $tx->occurred_at instanceof CarbonInterface
                ? $tx->occurred_at
                : Carbon::parse($tx->occurred_at);

            $typeColor = match ($tx->type) {
                TransactionType::Income => self::C_EMERALD_DARK,
                TransactionType::Expense => self::C_RED,
                TransactionType::Transfer => self::C_MUTED,
            };

            $amountPrefix = $tx->type->amountPrefix();
            $amountText = $amountPrefix.$tx->formattedAmount();

            $cx = self::MARGIN_X;
            $this->text($occurred->format('d M Y'), $cx + 6, $this->y - 11.2, 7.0, self::C_MUTED, false);
            $cx += $cols[0]['w'];

            $this->text(
                $this->truncate($tx->displayDescription(), $cols[1]['w'] - 10, 7.2, false),
                $cx + 6,
                $this->y - 11.2,
                7.2,
                self::C_INK,
                false
            );
            $cx += $cols[1]['w'];

            $this->text(
                $this->truncate($tx->displayCategory(), $cols[2]['w'] - 10, 7.0, false),
                $cx + 6,
                $this->y - 11.2,
                7.0,
                self::C_SLATE,
                false
            );
            $cx += $cols[2]['w'];

            $this->text(
                $this->truncate($tx->displayWallet(), $cols[3]['w'] - 10, 7.0, false),
                $cx + 6,
                $this->y - 11.2,
                7.0,
                self::C_SLATE,
                false
            );
            $cx += $cols[3]['w'];

            $this->textCentered(
                $tx->type->label(),
                $cx + ($cols[4]['w'] / 2),
                $this->y - 11.2,
                6.6,
                $typeColor,
                true
            );
            $cx += $cols[4]['w'];

            $this->textRight(
                $amountText,
                $cx + $cols[5]['w'] - 6,
                $this->y - 11.2,
                7.2,
                $typeColor,
                $tx->type !== TransactionType::Transfer
            );

            $this->y -= $rowH;
            $this->line(self::MARGIN_X, $this->y, self::MARGIN_X + self::CONTENT_WIDTH, $this->y, self::C_GRID, 0.45);
        }

        if ($totalCount > self::MAX_LEDGER_ROWS) {
            $this->ensureSpace(22);
            $this->y -= 10;
            $this->text(
                'Note: '.$totalCount.' total transactions exist in this period. Download the CSV report for the complete unfiltered list.',
                self::MARGIN_X,
                $this->y,
                7.0,
                self::C_MUTED,
                false
            );
            $this->y -= 8;
        }
    }

    private function buildFooterStream(string $periodLabel, int $pageNumber, int $totalPages): string
    {
        $saved = $this->currentStream;
        $this->currentStream = '';

        $lineY = 36.0;
        $textY = 23.0;
        $this->line(self::MARGIN_X, $lineY, self::MARGIN_X + self::CONTENT_WIDTH, $lineY, self::C_BORDER, 0.5);
        $this->text(
            $this->truncate('Dompetku Cash Flow Report  |  '.$periodLabel, 380, 7.0, false),
            self::MARGIN_X,
            $textY,
            7.0,
            self::C_LIGHT_TEXT,
            false
        );
        $this->textRight(
            "Page {$pageNumber} of {$totalPages}",
            self::MARGIN_X + self::CONTENT_WIDTH,
            $textY,
            7.0,
            self::C_LIGHT_TEXT,
            false
        );

        $footer = $this->currentStream;
        $this->currentStream = $saved;

        return $footer;
    }

    // =========================================================================
    // Low-level PDF 1.4 Vector Primitives & Document Compiler
    // =========================================================================

    /**
     * @param  array{0: float, 1: float, 2: float}|null  $fill
     * @param  array{0: float, 1: float, 2: float}|null  $stroke
     */
    private function rect(
        float $x,
        float $y,
        float $w,
        float $h,
        ?array $fill = null,
        ?array $stroke = null,
        float $lineWidth = 0.5
    ): void {
        $op = $this->paintOp($fill, $stroke);
        if ($op === '') {
            return;
        }

        $s = "q\n";
        if ($fill !== null) {
            $s .= $this->rgbFill($fill);
        }
        if ($stroke !== null) {
            $s .= $this->rgbStroke($stroke).$this->num($lineWidth)." w\n";
        }
        $s .= sprintf("%.2F %.2F %.2F %.2F re %s\nQ\n", $x, $y, $w, $h, $op);
        $this->currentStream .= $s;
    }

    /**
     * @param  array{0: float, 1: float, 2: float}|null  $fill
     * @param  array{0: float, 1: float, 2: float}|null  $stroke
     */
    private function roundedRect(
        float $x,
        float $y,
        float $w,
        float $h,
        float $r,
        ?array $fill = null,
        ?array $stroke = null,
        float $lineWidth = 0.5
    ): void {
        $op = $this->paintOp($fill, $stroke);
        if ($op === '') {
            return;
        }

        $r = min($r, $w / 2, $h / 2);
        $k = 0.5522847498;
        $rk = $r * $k;

        $s = "q\n";
        if ($fill !== null) {
            $s .= $this->rgbFill($fill);
        }
        if ($stroke !== null) {
            $s .= $this->rgbStroke($stroke).$this->num($lineWidth)." w\n";
        }

        $s .= sprintf("%.2F %.2F m\n", $x + $r, $y);
        $s .= sprintf("%.2F %.2F l\n", $x + $w - $r, $y);
        $s .= sprintf("%.2F %.2F %.2F %.2F %.2F %.2F c\n", $x + $w - $r + $rk, $y, $x + $w, $y + $r - $rk, $x + $w, $y + $r);
        $s .= sprintf("%.2F %.2F l\n", $x + $w, $y + $h - $r);
        $s .= sprintf("%.2F %.2F %.2F %.2F %.2F %.2F c\n", $x + $w, $y + $h - $r + $rk, $x + $w - $r + $rk, $y + $h, $x + $w - $r, $y + $h);
        $s .= sprintf("%.2F %.2F l\n", $x + $r, $y + $h);
        $s .= sprintf("%.2F %.2F %.2F %.2F %.2F %.2F c\n", $x + $r - $rk, $y + $h, $x, $y + $h - $r + $rk, $x, $y + $h - $r);
        $s .= sprintf("%.2F %.2F l\n", $x, $y + $r);
        $s .= sprintf("%.2F %.2F %.2F %.2F %.2F %.2F c\n", $x, $y + $r - $rk, $x + $r - $rk, $y, $x + $r, $y);
        $s .= "{$op}\nQ\n";

        $this->currentStream .= $s;
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $fill
     */
    private function circle(float $cx, float $cy, float $r, array $fill): void
    {
        $rk = $r * 0.5522847498;
        $s = "q\n".$this->rgbFill($fill);
        $s .= sprintf("%.2F %.2F m\n", $cx + $r, $cy);
        $s .= sprintf("%.2F %.2F %.2F %.2F %.2F %.2F c\n", $cx + $r, $cy + $rk, $cx + $rk, $cy + $r, $cx, $cy + $r);
        $s .= sprintf("%.2F %.2F %.2F %.2F %.2F %.2F c\n", $cx - $rk, $cy + $r, $cx - $r, $cy + $rk, $cx - $r, $cy);
        $s .= sprintf("%.2F %.2F %.2F %.2F %.2F %.2F c\n", $cx - $r, $cy - $rk, $cx - $rk, $cy - $r, $cx, $cy - $r);
        $s .= sprintf("%.2F %.2F %.2F %.2F %.2F %.2F c\n", $cx + $rk, $cy - $r, $cx + $r, $cy - $rk, $cx + $r, $cy);
        $s .= "f\nQ\n";
        $this->currentStream .= $s;
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $stroke
     */
    private function line(float $x1, float $y1, float $x2, float $y2, array $stroke, float $width = 0.6): void
    {
        $this->currentStream .= sprintf(
            "q\n%s%.2F w\n%.2F %.2F m %.2F %.2F l S\nQ\n",
            $this->rgbStroke($stroke),
            $width,
            $x1,
            $y1,
            $x2,
            $y2
        );
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $color
     */
    private function text(string $text, float $x, float $y, float $size, array $color, bool $bold = false): void
    {
        $font = $bold ? 'F2' : 'F1';
        $encoded = $this->escapePdfText($this->normalizeText($text));
        $this->currentStream .= sprintf(
            "q\nBT\n%s/%s %.2F Tf\n1 0 0 1 %.2F %.2F Tm\n(%s) Tj\nET\nQ\n",
            $this->rgbFill($color),
            $font,
            $size,
            $x,
            $y,
            $encoded
        );
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $color
     */
    private function textRight(string $text, float $rightX, float $y, float $size, array $color, bool $bold = false): void
    {
        $width = $this->measureWidth($text, $size, $bold);
        $this->text($text, $rightX - $width, $y, $size, $color, $bold);
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $color
     */
    private function textCentered(string $text, float $centerX, float $y, float $size, array $color, bool $bold = false): void
    {
        $width = $this->measureWidth($text, $size, $bold);
        $this->text($text, $centerX - ($width / 2), $y, $size, $color, $bold);
    }

    /**
     * @param  array{0: float, 1: float, 2: float}|null  $fill
     * @param  array{0: float, 1: float, 2: float}|null  $stroke
     */
    private function paintOp(?array $fill, ?array $stroke): string
    {
        if ($fill !== null && $stroke !== null) {
            return 'B';
        }
        if ($fill !== null) {
            return 'f';
        }
        if ($stroke !== null) {
            return 'S';
        }

        return '';
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $rgb
     */
    private function rgbFill(array $rgb): string
    {
        return sprintf("%.3F %.3F %.3F rg\n", $rgb[0], $rgb[1], $rgb[2]);
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $rgb
     */
    private function rgbStroke(array $rgb): string
    {
        return sprintf("%.3F %.3F %.3F RG\n", $rgb[0], $rgb[1], $rgb[2]);
    }

    private function num(float $value): string
    {
        return number_format($value, 2, '.', '');
    }

    private function normalizeText(string $text): string
    {
        $replacements = [
            '→' => '->',
            '←' => '<-',
            '–' => '-',
            '—' => '-',
            '•' => '-',
            '≥' => '>=',
            '≤' => '<=',
            '×' => 'x',
            '“' => '"',
            '”' => '"',
            '‘' => "'",
            '’' => "'",
            '…' => '...',
            "\u{00A0}" => ' ',
        ];

        $text = strtr($text, $replacements);
        $text = preg_replace('/[\r\n\t]+/', ' ', $text) ?? $text;

        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
            if ($converted !== false) {
                return $converted;
            }
        }

        return preg_replace('/[^\x20-\x7E]/', '', $text) ?? '';
    }

    private function escapePdfText(string $text): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }

    private function measureWidth(string $text, float $size, bool $bold = false): float
    {
        $normalized = $this->normalizeText($text);
        $sum = 0;
        $len = strlen($normalized);

        for ($i = 0; $i < $len; $i++) {
            $ch = $normalized[$i];
            $sum += self::HELVETICA_WIDTHS[$ch] ?? 556;
        }

        // Bold Helvetica is slightly wider on average (~7%).
        $factor = $bold ? 1.07 : 1.0;

        return ($sum / 1000) * $size * $factor;
    }

    private function truncate(string $text, float $maxWidth, float $size, bool $bold = false): string
    {
        $clean = trim($this->normalizeText($text));
        if ($this->measureWidth($clean, $size, $bold) <= $maxWidth) {
            return $clean;
        }

        $ellipsis = '...';
        $len = strlen($clean);
        while ($len > 1) {
            $len--;
            $candidate = rtrim(substr($clean, 0, $len)).$ellipsis;
            if ($this->measureWidth($candidate, $size, $bold) <= $maxWidth) {
                return $candidate;
            }
        }

        return $ellipsis;
    }

    /**
     * @return list<string>
     */
    private function wrapText(string $text, float $maxWidth, float $size, bool $bold = false): array
    {
        $clean = trim($this->normalizeText($text));
        if ($clean === '') {
            return [];
        }

        $words = preg_split('/\s+/', $clean) ?: [$clean];
        $lines = [];
        $current = '';

        foreach ($words as $word) {
            $candidate = $current === '' ? $word : $current.' '.$word;
            if ($this->measureWidth($candidate, $size, $bold) <= $maxWidth) {
                $current = $candidate;
            } else {
                if ($current !== '') {
                    $lines[] = $current;
                }
                $current = $word;
            }
        }

        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines;
    }

    private function niceStep(float $rawStep): float
    {
        if ($rawStep <= 0) {
            return 25000.0;
        }

        $magnitude = pow(10, floor(log10($rawStep)));
        $normalized = $rawStep / $magnitude;

        $nice = match (true) {
            $normalized <= 1.0 => 1.0,
            $normalized <= 2.0 => 2.0,
            $normalized <= 2.5 => 2.5,
            $normalized <= 5.0 => 5.0,
            default => 10.0,
        };

        return $nice * $magnitude;
    }

    private function formatAxisRupiah(float $value): string
    {
        $abs = abs($value);
        $sign = $value < -0.004 ? '-' : '';

        if ($abs < 0.004) {
            return 'Rp 0';
        }
        if ($abs >= 1_000_000_000) {
            $num = $abs / 1_000_000_000;

            return $sign.'Rp '.rtrim(rtrim(number_format($num, 1, '.', ''), '0'), '.').' M';
        }
        if ($abs >= 1_000_000) {
            $num = $abs / 1_000_000;

            return $sign.'Rp '.rtrim(rtrim(number_format($num, 1, '.', ''), '0'), '.').' jt';
        }
        if ($abs >= 1_000) {
            $num = $abs / 1_000;

            return $sign.'Rp '.rtrim(rtrim(number_format($num, 0, '.', ''), '0'), '.').' rb';
        }

        return $sign.'Rp '.number_format($abs, 0, ',', '.');
    }

    private function formatCompactRupiah(float $value): string
    {
        return $this->formatAxisRupiah($value);
    }

    /**
     * Compile all buffered pages and Type1 fonts into a valid PDF 1.4 document.
     */
    private function compilePdf(): string
    {
        $objects = [];

        // Object 1: Catalog
        // Object 2: Pages
        // Object 3: Font Helvetica (F1)
        // Object 4: Font Helvetica-Bold (F2)
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

        $pageIds = [];
        $nextId = 5;

        foreach ($this->pages as $stream) {
            $contentId = $nextId++;
            $pageId = $nextId++;

            $objects[$contentId] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream.'endstream';
            $objects[$pageId] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>',
                self::PAGE_WIDTH,
                self::PAGE_HEIGHT,
                $contentId
            );
            $pageIds[] = $pageId;
        }

        $kidsRef = implode(' ', array_map(fn (int $id): string => "{$id} 0 R", $pageIds));
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids ['.$kidsRef.'] /Count '.count($pageIds).' >>';

        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0 => 0];

        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $totalObjs = count($objects) + 1;

        $pdf .= "xref\n0 {$totalObjs}\n";
        $pdf .= "0000000000 65535 f \n";

        for ($id = 1; $id < $totalObjs; $id++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
        }

        $pdf .= "trailer\n<< /Size {$totalObjs} /Root 1 0 R >>\n";
        $pdf .= "startxref\n{$xrefOffset}\n%%EOF\n";

        return $pdf;
    }
}
