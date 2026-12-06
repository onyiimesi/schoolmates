<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CreateStationaryRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'cost_price' => ['nullable', 'numeric'],
            'selling_price' => ['nullable', 'numeric'],
            'quantity' => ['required', 'integer'],
            'image' => ['nullable', 'file', 'mimes:png,jpg,jpeg'],
        ];
    }
}
