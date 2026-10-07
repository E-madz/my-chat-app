<?php

namespace App\Http\Requests;

use App\Queries\MessageWindow;
use Illuminate\Foundation\Http\FormRequest;

class ListMessagesRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Older than this message number (for "load earlier") ...
            'before_seq' => ['sometimes', 'integer', 'min:1', 'prohibits:after_seq'],
            // ... or newer than it (to catch up after a dropped connection). Never both.
            'after_seq' => ['sometimes', 'integer', 'min:0', 'prohibits:before_seq'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.MessageWindow::MAX_LIMIT],
        ];
    }
}
