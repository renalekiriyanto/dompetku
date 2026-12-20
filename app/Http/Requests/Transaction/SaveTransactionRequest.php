<?php

namespace App\Http\Requests\Transaction;

use App\Enums\TransactionType;
use App\Models\Transaction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveTransactionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $transaction = $this->route('transaction');

        if ($transaction instanceof Transaction) {
            return $this->user()?->can('update', $transaction) ?? false;
        }

        return $this->user()?->can('create', Transaction::class) ?? false;
    }

    /**
     * Normalize transaction inputs prior to validation.
     */
    protected function prepareForValidation(): void
    {
        $merged = [];

        if ($this->has('amount')) {
            $merged['amount'] = $this->normalizeAmount($this->input('amount'));
        }

        if ($this->has('description')) {
            $description = trim((string) $this->input('description'));
            $merged['description'] = $description !== '' ? $description : null;
        }

        if ($this->input('type') === TransactionType::Transfer->value) {
            $merged['category_transaction_id'] = null;
        } else {
            $merged['target_wallet_id'] = null;
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /**
     * Validation rules for creating or updating a transaction.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $userId = $this->user()?->id;
        $type = (string) $this->input('type');
        $isTransfer = $type === TransactionType::Transfer->value;

        return [
            'type' => ['required', Rule::enum(TransactionType::class)],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999999.99'],
            'occurred_at' => ['required', 'date'],
            'description' => ['nullable', 'string', 'max:500'],
            'wallet_id' => [
                'required',
                'integer',
                Rule::exists('wallets', 'id')->where('user_id', $userId),
            ],
            'target_wallet_id' => $isTransfer
                ? [
                    'required',
                    'integer',
                    'different:wallet_id',
                    Rule::exists('wallets', 'id')->where('user_id', $userId),
                ]
                : ['nullable'],
            'category_transaction_id' => $isTransfer
                ? ['nullable']
                : [
                    'required',
                    'integer',
                    Rule::exists('category_transactions', 'id')
                        ->where('user_id', $userId)
                        ->where('type', $type),
                ],
        ];
    }

    /**
     * Human-readable attribute names for validation error messages.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'type' => 'transaction type',
            'amount' => 'amount',
            'occurred_at' => 'date',
            'description' => 'description',
            'wallet_id' => $this->input('type') === TransactionType::Transfer->value ? 'source wallet' : 'wallet',
            'target_wallet_id' => 'destination wallet',
            'category_transaction_id' => 'category',
        ];
    }

    /**
     * Normalize Indonesian (1.250.000,50), US (1,250,000.50), and plain numeric strings
     * into a canonical decimal string. Malformed strings are returned untouched so
     * validation rejects them instead of silently saving a wrong amount.
     */
    private function normalizeAmount(mixed $value): string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return '';
        }

        // Remove optional currency prefix and whitespace/NBSP separators.
        $cleaned = preg_replace('/^(?:rp\.?|idr)\s*/iu', '', $raw) ?? $raw;
        $cleaned = preg_replace('/[\s\x{00A0}]+/u', '', $cleaned) ?? $cleaned;

        // Reject any unexpected characters (letters, minus signs, symbols) via validator.
        if (! preg_match('/^[0-9.,]+$/', $cleaned)) {
            return $raw;
        }

        $hasDot = str_contains($cleaned, '.');
        $hasComma = str_contains($cleaned, ',');

        if (! $hasDot && ! $hasComma) {
            return $this->stripLeadingZeros($cleaned);
        }

        // Both separators present: the last one must be a valid decimal separator.
        if ($hasDot && $hasComma) {
            $lastDot = strrpos($cleaned, '.');
            $lastComma = strrpos($cleaned, ',');

            if ($lastComma > $lastDot) {
                // Indonesian / EU format: 1.250.000,50
                if (preg_match('/^\d{1,3}(\.\d{3})+,\d{1,2}$/', $cleaned)) {
                    [$intPart, $decPart] = explode(',', $cleaned, 2);

                    return $this->stripLeadingZeros(str_replace('.', '', $intPart)).'.'.$decPart;
                }

                return $raw;
            }

            // US format: 1,250,000.50
            if (preg_match('/^\d{1,3}(,\d{3})+\.\d{1,2}$/', $cleaned)) {
                [$intPart, $decPart] = explode('.', $cleaned, 2);

                return $this->stripLeadingZeros(str_replace(',', '', $intPart)).'.'.$decPart;
            }

            return $raw;
        }

        // Only dots present.
        if ($hasDot) {
            if (substr_count($cleaned, '.') > 1) {
                // Multiple dots are only valid as Indonesian thousand grouping (e.g. 1.250.000).
                return preg_match('/^\d{1,3}(\.\d{3})+$/', $cleaned)
                    ? $this->stripLeadingZeros(str_replace('.', '', $cleaned))
                    : $raw;
            }

            // Single dot: 1-3 digits before + exactly 3 after is a thousand separator (e.g. 50.000).
            if (preg_match('/^\d{1,3}\.\d{3}$/', $cleaned)) {
                return $this->stripLeadingZeros(str_replace('.', '', $cleaned));
            }

            // Otherwise only allow canonical decimal with 1-2 fractional digits (e.g. 50000.50).
            if (preg_match('/^\d+\.\d{1,2}$/', $cleaned)) {
                [$intPart, $decPart] = explode('.', $cleaned, 2);

                return $this->stripLeadingZeros($intPart).'.'.$decPart;
            }

            return $raw;
        }

        // Only commas present.
        if (substr_count($cleaned, ',') > 1) {
            return preg_match('/^\d{1,3}(,\d{3})+$/', $cleaned)
                ? $this->stripLeadingZeros(str_replace(',', '', $cleaned))
                : $raw;
        }

        // Single comma: 1-2 fractional digits => decimal (e.g. 50000,50).
        if (preg_match('/^\d+,\d{1,2}$/', $cleaned)) {
            [$intPart, $decPart] = explode(',', $cleaned, 2);

            return $this->stripLeadingZeros($intPart).'.'.$decPart;
        }

        // Single comma: 1-3 digits before + exactly 3 after => thousand separator (e.g. 50,000).
        if (preg_match('/^\d{1,3},\d{3}$/', $cleaned)) {
            return $this->stripLeadingZeros(str_replace(',', '', $cleaned));
        }

        return $raw;
    }

    private function stripLeadingZeros(string $digits): string
    {
        $trimmed = ltrim($digits, '0');

        return $trimmed === '' ? '0' : $trimmed;
    }
}
