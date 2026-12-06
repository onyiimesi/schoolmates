<?php

namespace App\Http\Requests\v2;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CbtSetupRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'period' => ['required'],
            'term' => ['required'],
            'session' => ['required'],
            'subject_id' => ['required'],
            'question_type' => ['required', 'string'],
            'instruction' => ['required'],
            'duration' => ['required'],
            'mark' => ['required'],
        ];
    }
}
