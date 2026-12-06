<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GradingSystemRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            'score_from' => ['required', 'string'],
            'score_to' => ['required', 'string'],
            'grade' => ['required', 'string'],
            'remark' => ['required', 'string'],
        ];
    }
}
