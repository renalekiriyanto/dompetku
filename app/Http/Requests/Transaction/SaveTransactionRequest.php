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
            $merged['amount'] = trim((string) $this->input('amount'));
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
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999.99'],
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
}
