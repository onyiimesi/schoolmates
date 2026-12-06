<?php

namespace App\Http\Requests\v2;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class FlipClassAssessmentRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'flip_class_id' => ['required', 'integer', 'exists:flip_classes,id'],
            'question_type' => ['required', 'string', 'in:objective'],
            'question' => ['required', 'string'],
            'answer' => ['required', 'string'],
            'subject_id' => ['required', 'exists:subjects,id'],
            'option1' => ['required', 'string'],
            'option2' => ['required', 'string'],
            'option3' => ['required', 'string'],
            'option4' => ['required', 'string'],
        ];
    }
}
