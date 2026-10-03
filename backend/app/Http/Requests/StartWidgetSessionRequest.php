<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StartWidgetSessionRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'site_key' => ['required', 'string', 'max:64', 'exists:sites,site_key'],
        ];
    }
}
