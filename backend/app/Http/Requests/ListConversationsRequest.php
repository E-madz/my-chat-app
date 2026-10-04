<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListConversationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        // `active` is open + pending: everything that is not closed.
        return ['status' => ['sometimes', Rule::in(['open', 'pending', 'closed', 'active'])]];
    }
}
