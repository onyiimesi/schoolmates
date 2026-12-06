<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TransferFundsRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            'from' => ['required'],
            'to' => ['required'],
            'amount' => ['required'],
            'memo' => ['required'],
            'transfer_date' => ['required'],
        ];
    }
}
