<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BusScheduleRequest extends FormRequest
{
    public const TIME_REGEX = '/^([0-9]|[0-4][0-9]):[0-5][0-9](:[0-5][0-9])?$/';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'horaire' => ['required', 'string', 'regex:'.self::TIME_REGEX],
        ];
    }
}
