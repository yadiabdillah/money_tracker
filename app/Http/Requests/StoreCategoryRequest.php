<?php

namespace App\Http\Requests;

use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;

class StoreCategoryRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to create a category.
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
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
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
            'name' => [
                'required',
                'string',
                'max:50',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $familyId = $this->user()?->family_id;
                    $type = $this->input('type');

                    if ($familyId === null || !in_array($type, ['income', 'expense'], true)) {
                        return;
                    }

                    $normalizedName = mb_strtolower(trim((string) $value));

                    $exists = Category::query()
                        ->where('family_id', $familyId)
                        ->where('type', $type)
                        ->whereRaw('LOWER(name) = ?', [$normalizedName])
                        ->exists();

                    if ($exists) {
                        $fail('A category with this name already exists for the selected type.');
                    }
                },
            ],
            'type' => ['required', 'in:income,expense'],
            'icon' => ['nullable', 'string', 'max:50', 'regex:/^bi-[a-z0-9-]+$/'],
            'color' => ['nullable', 'string', 'max:20', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
