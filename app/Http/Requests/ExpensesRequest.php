<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ExpensesRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            'term' => ['sometimes', 'string'],
            'session' => ['sometimes', 'string', 'max:255'],
            'period' => ['sometimes', 'string', 'max:255'],
            'fund_allocation_id' => ['sometimes', 'nullable', 'integer'],
            'chart_account_id' => ['sometimes', 'nullable', 'integer'],
            'expense_category' => ['required', 'string', 'max:255'],
            'bank_name' => ['required', 'string', 'max:255'],
            'account_name' => ['required', 'string', 'max:255'],
            'payment_type' => ['required', 'string', 'max:255'],
            'beneficiary' => ['required', 'string', 'max:255'],
            'transaction_id' => ['max:255'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'purpose' => ['required', 'string', 'max:255'],
        ];
    }
}
