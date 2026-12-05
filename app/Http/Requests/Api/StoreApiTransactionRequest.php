<?php

namespace App\Http\Requests\Api;

use App\Models\Account;
use App\Models\Category;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreApiTransactionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to create a transaction via API.
     */
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->family_id !== null;
    }

    /**
     * Normalize optional text fields before validation.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('description'))) {
            $trimmed = trim($this->input('description'));
            $this->merge(['description' => $trimmed !== '' ? $trimmed : null]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'account_id' => [
                'required',
                'integer',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $exists = Account::query()
                        ->where('id', (int) $value)
                        ->forFamily((int) $this->user()?->family_id)
                        ->active()
                        ->exists();

                    if (!$exists) {
                        $fail('The selected account is invalid or inactive for your family.');
                    }
                },
            ],
            'type' => ['required', 'in:income,expense'],
            'category_id' => [
                'required',
                'integer',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $category = Category::query()
                        ->where('id', (int) $value)
                        ->forFamily($this->user()?->family_id)
                        ->active()
                        ->first();

                    if (!$category) {
                        $fail('The selected category is invalid or unavailable for your family.');

                        return;
                    }

                    if ($category->type !== $this->input('type')) {
                        $fail('The selected category does not match the transaction type.');
                    }
                },
            ],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999999.99'],
            'transaction_date' => ['required', 'date', 'date_format:Y-m-d'],
            'description' => ['nullable', 'string', 'max:200'],
        ];
    }

    /**
     * Return a standardized 422 JSON error envelope on validation failure.
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'error' => [
                'code' => 'VALIDATION_ERROR',
                'message' => 'The given data was invalid.',
                'details' => $validator->errors()->toArray(),
            ],
        ], 422));
    }
}
