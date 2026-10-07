<?php

namespace App\Http\Requests;

use App\Models\Conversation;
use Illuminate\Support\Facades\Gate;

/**
 * An operator's reply. The conversation is looked up inside the operator's workspace first, so an
 * unknown or foreign id is a 404 before anything about the body is judged (and a 403 never confirms
 * that a foreign id exists).
 */
class StoreReplyRequest extends SendMessageRequest
{
    private ?Conversation $conversation = null;

    public function conversation(): Conversation
    {
        return $this->conversation ??= Conversation::where('workspace_id', $this->user('panel')->workspace_id)
            ->find($this->route('conversation')) ?? abort(404);
    }

    public function authorize(): bool
    {
        return Gate::allows('reply', $this->conversation());
    }
}
