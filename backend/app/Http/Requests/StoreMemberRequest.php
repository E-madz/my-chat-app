<?php

namespace App\Http\Requests;

use App\Enums\WorkspaceRole;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreMemberRequest extends FormRequest
{
    /** Authorization runs before validation, so a member who may not create anyone learns only that. */
    public function authorize(): bool
    {
        return Gate::allows('create', WorkspaceMember::class);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:50'],
            // Email is the login, so it is unique across all workspaces among ACTIVE members: the
            // address of a removed member can be used again (the database enforces the same rule).
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('workspace_members', 'email')->whereNull('deleted_at')],
            'role' => ['required', Rule::enum(WorkspaceRole::class)->only(WorkspaceRole::assignable())],
            // The creator chooses an initial password and hands it over (email invitations come later).
            'password' => ['required', 'string', 'max:255', Password::min(config('chat.password_min_length'))],
        ];
    }
}
