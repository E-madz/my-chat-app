<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** "I have read everything up to message number `seq`." */
class MarkReadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return self::rulesFor();
    }

    /** @return array<string, mixed> */
    public static function rulesFor(): array
    {
        return ['seq' => ['required', 'integer', 'min:0']];
    }
}
