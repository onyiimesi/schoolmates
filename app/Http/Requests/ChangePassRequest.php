<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ChangePassRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            'old_password' => ['required', 'string', 'max:255'],
            'new_password' => ['required', 'string', 'max:255'],
            'confirm_password' => ['required', 'same:new_password'],
            'pass_word' => ['string'],
        ];
    }
}
