<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DisciplinaryRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            'offence_type' => ['required', 'string'],
            'offence_action' => ['required', 'string', 'max:255'],
            'fine' => ['required', 'string', 'max:255'],
        ];
    }
}
