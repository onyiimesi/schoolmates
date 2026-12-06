<?php

namespace App\Http\Requests\v2;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CbtBulkQuestionRequest extends FormRequest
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
            'question_type' => ['required', 'string', 'max:255'],
            'cbt_setting_id' => ['required', 'exists:cbt_settings,id'],
            'question_mark' => ['required', 'string'],
            'questions' => ['required', 'string'],
        ];
    }
}
