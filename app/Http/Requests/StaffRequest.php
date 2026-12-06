<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules;

class StaffRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            'designation_id' => ['required', 'string'],
            'department' => ['required', 'string', 'max:255'],
            'surname' => ['required', 'string', 'max:255'],
            'firstname' => ['required', 'string', 'max:255'],
            'middlename' => ['required', 'string', 'max:255'],
            'campus' => ['required', 'string', 'max:255'],
            'password' => ['string', Rules\Password::defaults()],
            'pass_word' => ['string', 'max:255'],
            'status' => ['string', 'max:20'],
        ];
    }
}
