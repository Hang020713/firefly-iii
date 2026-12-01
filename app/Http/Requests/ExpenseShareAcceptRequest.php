<?php

declare(strict_types=1);

namespace FireflyIII\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ExpenseShareAcceptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        return [
            'invitation_id' => 'required|integer|min:1',
            'token'         => 'required|string|size:64',
            'account_id'    => 'required|integer|min:1',
            'user_id'       => 'prohibited',
            'user_group_id' => 'prohibited',
        ];
    }
}
