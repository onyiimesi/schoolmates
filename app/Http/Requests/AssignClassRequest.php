<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AssignClassRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            'class_assigned' => ['required', 'string'],
            'teacher_surname' => ['string'],
            'teacher_firstname' => ['string'],
            'teacher_middlename' => ['string'],
            'subjects' => ['required', 'array'],
            'subjects.*.name' => ['required', 'string'],
        ];
    }
}
