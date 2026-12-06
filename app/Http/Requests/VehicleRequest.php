<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class VehicleRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            'type' => ['required', 'string'],
            'make' => ['required', 'string', 'max:255'],
            'number' => ['required', 'string', 'max:255'],
            'drivername' => ['required', 'string', 'max:255'],
        ];
    }
}
