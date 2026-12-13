<?php

namespace App\Http\Requests\Wallet;

use App\Enums\WalletType;
use App\Models\Wallet;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveWalletRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $wallet = $this->route('wallet');

        if ($wallet instanceof Wallet) {
            return $this->user()?->can('update', $wallet) ?? false;
        }

        return $this->user()?->can('create', Wallet::class) ?? false;
    }

    /**
     * Normalize wallet inputs prior to validation.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('name')) {
            $this->merge([
                'name' => trim((string) $this->input('name')),
            ]);
        }

        if ($this->has('balance')) {
            $this->merge([
                'balance' => trim((string) $this->input('balance')),
            ]);
        }
    }

    /**
     * Validation rules for creating or updating a wallet.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::enum(WalletType::class)],
            'balance' => ['required', 'numeric', 'min:0', 'max:9999999999999.99'],
            'is_active' => ['sometimes', 'boolean'],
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
            'name' => 'wallet name',
            'type' => 'wallet type',
            'balance' => 'balance',
            'is_active' => 'active status',
        ];
    }
}
