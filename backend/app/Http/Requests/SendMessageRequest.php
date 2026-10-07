<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SendMessageRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:'.config('chat.message_max_length')],
            // Chosen by the sender once per message and repeated when retrying (a UUID or ULID).
            'client_message_id' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{8,36}$/'],
        ];
    }
}
