<?php

namespace App\Http\Requests\v2;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class LessonNoteRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'staff_id' => ['required', 'exists:staff,id'],
            'week' => ['required', 'numeric'],
            'subject_id' => ['required', 'numeric'],
            'class_id' => ['required', 'numeric', 'exists:class_models,id'],
            'topic' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string'],
            'file' => ['required'],
            'file_name' => ['required'],
            'date_from' => ['required', 'date'],
            'date_to' => ['required', 'date'],
        ];
    }
}
