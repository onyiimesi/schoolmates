<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PreSchoolSubjectRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            'period' => ['required'],
            'term' => ['required', 'string'],
            'session' => ['required'],
            'subject' => ['required', 'string'],
            'topic' => ['required', 'array'],
        ];
    }
}
