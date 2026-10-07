<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            // Capped so a huge string is never fed to the hasher (bcrypt only uses 72 bytes anyway).
            'password' => ['required', 'string', 'max:255'],
            // A label for this login, shown to the member later when they manage their sessions.
            'device_name' => ['nullable', 'string', 'max:50'],
        ];
    }
}
