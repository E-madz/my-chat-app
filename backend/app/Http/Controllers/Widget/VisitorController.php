<?php

namespace App\Http\Controllers\Widget;

use App\Events\VisitorUpdated;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateVisitorRequest;
use App\Http\Resources\VisitorProfileResource;
use App\Models\Visitor;
use Illuminate\Http\Resources\Json\JsonResource;

class VisitorController extends Controller
{
    /** The visitor optionally tells operators who they are. */
    public function update(UpdateVisitorRequest $request): JsonResource
    {
        /** @var Visitor $visitor */
        $visitor = $request->user('widget');

        $visitor->update($request->validated());

        // Only tell operators when something actually changed.
        if ($visitor->wasChanged()) {
            VisitorUpdated::dispatch($visitor);
        }

        return VisitorProfileResource::make($visitor);
    }
}
