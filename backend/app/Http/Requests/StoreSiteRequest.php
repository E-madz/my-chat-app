<?php

namespace App\Http\Requests;

use App\Models\Site;
use App\Support\OriginPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class StoreSiteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', Site::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:50'],
            ...self::originRules(),
        ];
    }

    /** @return array<string, mixed> */
    public static function originRules(): array
    {
        return [
            // An empty list is valid: the site then accepts no origin at all (disabled).
            'allowed_origins' => ['sometimes', 'array', 'max:20'],
            // `bail`: stop at the first failure, so the origin check below only ever sees a string.
            'allowed_origins.*' => ['bail', 'required', 'string', 'max:255', function (string $attribute, mixed $value, \Closure $fail) {
                if (! is_string($value) || ! OriginPolicy::isValidPattern(trim($value))) {
                    $fail('"'.Str::limit((string) $value, 60).'" is not a valid origin. Use https://example.com or https://*.example.com (no path, no trailing slash).');
                }
            }],
        ];
    }

    /**
     * The origins as stored: trimmed, lower-cased (matching is case-insensitive) and without
     * duplicates.
     *
     * @return array<int, string>
     */
    public static function normalizeOrigins(array $origins): array
    {
        return array_values(array_unique(array_map(fn (string $origin) => Str::lower(trim($origin)), $origins)));
    }
}
