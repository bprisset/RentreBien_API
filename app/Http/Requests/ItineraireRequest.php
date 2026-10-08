<?php

namespace App\Http\Requests;

use App\Providers\ItineraireProvider;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ItineraireRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'depart' => ['required', 'array'],
            'depart.lat' => ['required', 'numeric', 'between:-90,90'],
            'depart.lon' => ['required', 'numeric', 'between:-180,180'],
            'arrivee' => ['required', 'array'],
            'arrivee.lat' => ['required', 'numeric', 'between:-90,90'],
            'arrivee.lon' => ['required', 'numeric', 'between:-180,180'],
            'profil' => ['sometimes', 'string', Rule::in(ItineraireProvider::profils())],
        ];
    }
}
