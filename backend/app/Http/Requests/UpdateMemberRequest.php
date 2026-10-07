<?php

namespace App\Http\Requests;

use App\Enums\WorkspaceRole;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateMemberRequest extends FormRequest
{
    private ?WorkspaceMember $target = null;

    /**
     * The member being edited. Looked up inside the actor's workspace, so another workspace's member
     * is a 404 - and that happens before any 403, so a 403 never confirms that a foreign id exists.
     */
    public function target(): WorkspaceMember
    {
        return $this->target ??= WorkspaceMember::where('workspace_id', $this->user('panel')->workspace_id)
            ->find($this->route('member')) ?? abort(404);
    }

    /**
     * Each field needs its own permission and is checked by presence, before validation, so a member
     * who may not do something is refused even if the value would also have been invalid.
     */
    public function authorize(): bool
    {
        $target = $this->target();

        return Gate::allows('update', $target)
            && (! $this->has('role') || Gate::allows('changeRole', $target))
            && (! $this->has('password') || Gate::allows('setPassword', $target));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:50'],
            'role' => ['sometimes', 'required', Rule::enum(WorkspaceRole::class)->only(WorkspaceRole::assignable())],
            'password' => ['sometimes', 'required', 'string', 'max:255', Password::min(config('chat.password_min_length'))],
        ];
    }
}
