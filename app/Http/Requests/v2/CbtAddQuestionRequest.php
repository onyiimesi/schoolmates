<?php

namespace App\Http\Requests\v2;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CbtAddQuestionRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'subject_id' => ['required'],
            'question' => ['required', 'string'],
            'question_type' => ['required', 'string', 'max:255'],
            'option1' => ['required', 'string', 'max:255'],
            'option2' => ['required', 'string', 'max:255'],
            'option3' => ['required', 'string', 'max:255'],
            'option4' => ['required', 'string', 'max:255'],
            'answer' => ['required', 'string'],
            'cbt_setting_id' => ['required', 'exists:cbt_settings,id'],
            'question_mark' => ['required', 'string'],
        ];
    }
}
