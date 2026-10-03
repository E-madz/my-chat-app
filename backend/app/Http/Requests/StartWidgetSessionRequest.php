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
            // The page the widget was loaded on.
            'page_url' => ['nullable', 'string', 'max:2048', 'url:http,https'],
        ];
    }
}
