<?php

namespace App\Http\Requests;

use App\Models\Site;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateSiteRequest extends FormRequest
{
    private ?Site $site = null;

    /** The site being edited, looked up inside the actor's workspace (404 otherwise, before any 403). */
    public function site(): Site
    {
        return $this->site ??= Site::where('workspace_id', $this->user('panel')->workspace_id)
            ->find($this->route('site')) ?? abort(404);
    }

    public function authorize(): bool
    {
        return Gate::allows('update', $this->site());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:50'],
            ...StoreSiteRequest::originRules(),
        ];
    }
}
