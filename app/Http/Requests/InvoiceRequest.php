<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class InvoiceRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            'sch_id' => ['string'],
            'campus' => ['string', 'max:255'],
            'admission_number' => ['required', 'string', 'max:255'],
            'student_id' => ['required'],
            'fullname' => ['required', 'string', 'max:255'],
            'class' => ['required', 'string', 'max:255'],
            'fee' => ['required', 'array', 'min:1'],
            'fee.*' => ['required', 'array'],
            'fee.*.feetype' => ['required'],
            'fee.*.amount' => ['required'],
            'fee.*.discount' => ['required'],
            'fee.*.discount_amount' => ['required'],
            'notation' => ['string', 'max:255'],
            'invoice_no' => ['string', 'max:100'],
            'chart_account_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }
}
