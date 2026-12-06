<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CreateObjectiveRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            '*.period' => ['required', 'string'],
            '*.term' => ['required', 'string'],
            '*.session' => ['required', 'string'],
            '*.question_type' => ['required', 'string'],
            '*.question' => ['required', 'string'],
            '*.question_number' => ['required', 'integer'],
            '*.answer' => ['required', 'string'],
            '*.subject_id' => ['required', 'integer'],
            '*.option1' => ['required', 'string'],
            '*.option2' => ['required', 'string'],
            '*.option3' => ['required', 'string'],
            '*.option4' => ['required', 'string'],
            '*.total_question' => ['required', 'integer'],
            '*.question_mark' => ['required', 'integer'],
            '*.total_mark' => ['required', 'integer'],
            '*.week' => ['required', 'string'],
        ];
    }
}
