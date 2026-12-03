<?php

namespace App\Http\Requests;

use App\Models\Account;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAccountRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to update an account.
     */
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->family_id !== null;
    }

    /**
     * Prepare input fields before validation.
     */
    protected function prepareForValidation(): void
    {
        $updates = [];

        if (is_string($this->input('name'))) {
            $updates['name'] = trim($this->input('name'));
        }

        if (is_string($this->input('account_number'))) {
            $trimmed = trim($this->input('account_number'));
            $updates['account_number'] = $trimmed !== '' ? $trimmed : null;
        }

        if ($updates !== []) {
            $this->merge($updates);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Account|null $account */
        $account = $this->route('account');

        return [
            'name' => [
                'required',
                'string',
                'max:80',
                function (string $attribute, mixed $value, \Closure $fail) use ($account): void {
                    $familyId = $this->user()?->family_id;
                    if ($familyId === null) {
                        return;
                    }

                    $normalizedName = mb_strtolower(trim((string) $value));

                    $exists = Account::query()
                        ->where('family_id', $familyId)
                        ->whereRaw('LOWER(name) = ?', [$normalizedName])
                        ->when($account instanceof Account, fn ($q) => $q->where('id', '!=', $account->id))
                        ->exists();

                    if ($exists) {
                        $fail('An account with this name already exists in your family.');
                    }
                },
            ],
            'account_type' => ['required', 'in:bank,ewallet,cash'],
            'account_number' => ['nullable', 'string', 'max:50'],
            'initial_balance' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'is_default' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
