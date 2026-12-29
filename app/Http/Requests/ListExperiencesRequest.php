<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class ListExperiencesRequest extends FormRequest
{
    private const string CITY_SLUG_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    private const int CITY_MAX_LENGTH = 64;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'city' => ['required', 'string', 'max:'.self::CITY_MAX_LENGTH, 'regex:'.self::CITY_SLUG_PATTERN],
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
     * Normalize the city so "Sao-Paulo-SP" and "sao-paulo-sp" share the same stored experiences.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('city'))) {
            $this->merge(['city' => Str::lower($this->input('city'))]);
        }
    }
}
