<?php

declare(strict_types=1);

namespace FireflyIII\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ExpenseShareStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        return [
            'idempotency_key'   => 'required|string|min:8|max:100|regex:/^[A-Za-z0-9._:-]+$/',
            'grant_id'          => 'required|integer|min:1',
            'source_account_id' => 'required|integer|min:1',
            'amount'            => 'required|string|max:32',
            'description'       => 'required|string|min:1|max:1000',
            'date'              => 'required|date',
            'notes'             => 'nullable|string|max:5000',
            'destination_name'  => 'required|string|min:1|max:255',
            'category_name'     => 'nullable|string|max:255',
            'budget_name'       => 'nullable|string|max:255',
            'category_id'       => 'prohibited',
            'budget_id'         => 'prohibited',
            'destination_id'    => 'prohibited',
            'user_id'           => 'prohibited',
            'user_group_id'     => 'prohibited',
        ];
    }
}
