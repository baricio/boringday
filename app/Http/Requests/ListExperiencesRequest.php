<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class ListExperiencesRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'city' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
        ];
    }

    /**
     * Get the validated city slug, e.g. "sao-paulo-sp".
     */
    public function city(): string
    {
        return $this->string('city')->value();
    }

    /**
     * Normalize the city so "Sao-Paulo-SP" and "sao-paulo-sp" share the same cache entry.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('city'))) {
            $this->merge(['city' => Str::lower($this->input('city'))]);
        }
    }
}
