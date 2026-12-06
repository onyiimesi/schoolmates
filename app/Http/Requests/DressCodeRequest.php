<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DressCodeRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            'day' => ['required', 'string'],
            'wear' => ['required', 'string'],
            'description' => ['required', 'string'],
        ];
    }
}
