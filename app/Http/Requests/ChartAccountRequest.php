<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ChartAccountRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            'name' => ['required', 'string'],
            'acct_type' => ['required', 'string', 'max:255'],
        ];
    }
}
