<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CodeConductRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            'rule' => ['required', 'string'],
            'description' => ['required', 'string', 'max:255'],
            'apply_to' => ['required', 'string', 'max:255'],
        ];
    }
}
