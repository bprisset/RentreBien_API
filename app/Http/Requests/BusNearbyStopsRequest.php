<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BusNearbyStopsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lon' => ['required', 'numeric', 'between:-180,180'],
            'horaire' => ['sometimes', 'string', 'regex:'.BusScheduleRequest::TIME_REGEX],
        ];
    }
}
