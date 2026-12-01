<?php

declare(strict_types=1);

namespace FireflyIII\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ExpenseShareInviteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        return [
            'email'            => 'required|email|max:255',
            'expires_in_hours' => 'nullable|integer|min:1|max:720',
            'user_id'          => 'prohibited',
            'user_group_id'    => 'prohibited',
        ];
    }
}
