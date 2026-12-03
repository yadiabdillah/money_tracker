<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class UpdateMemberRoleRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to update a family member's role.
     */
    public function authorize(): bool
    {
        $targetUser = $this->route('user');

        return $this->user() !== null
            && $this->user()->family_id !== null
            && $this->user()->isAdmin()
            && $targetUser instanceof User
            && (int) $targetUser->family_id === (int) $this->user()->family_id;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'role' => ['required', 'in:admin,member'],
        ];
    }
}
