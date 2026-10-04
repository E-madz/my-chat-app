<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSiteRequest;
use App\Http\Requests\UpdateSiteRequest;
use App\Http\Resources\SiteResource;
use App\Models\Site;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class SiteController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Site::class);

        $sites = Site::where('workspace_id', $request->user('panel')->workspace_id)
            ->withCount('conversations')
            ->orderBy('id')
            ->get();

        return SiteResource::collection($sites);
    }

    public function store(StoreSiteRequest $request): JsonResponse
    {
        $origins = StoreSiteRequest::normalizeOrigins($request->validated('allowed_origins', []));

        // 128 random bits; the unique index is the final arbiter, so a (practically impossible)
        // collision is retried rather than surfaced.
        for ($attempt = 1; ; $attempt++) {
            try {
                $site = Site::create([
                    'workspace_id' => $request->user('panel')->workspace_id,
                    'name' => $request->validated('name'),
                    'site_key' => bin2hex(random_bytes(16)),
                    'allowed_origins' => $origins,
                ]);

                break;
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 3) {
                    throw $e;
                }
            }
        }

        return SiteResource::make($site->loadCount('conversations'))->response()->setStatusCode(201);
    }

    /** Name and allowed origins only: a site's key never changes. */
    public function update(UpdateSiteRequest $request): SiteResource
    {
        $site = $request->site();
        $data = $request->validated();

        if (array_key_exists('allowed_origins', $data)) {
            $data['allowed_origins'] = StoreSiteRequest::normalizeOrigins($data['allowed_origins']);
        }

        $site->update($data);

        return SiteResource::make($site->loadCount('conversations'));
    }

    /**
     * Deleting a site would cascade to its visitors, conversations and messages, so it is refused
     * while there are conversations. To switch a site off, clear its allowed origins instead.
     */
    public function destroy(Request $request, string $site): Response
    {
        $target = Site::where('workspace_id', $request->user('panel')->workspace_id)->find($site) ?? abort(404);

        Gate::authorize('delete', $target);

        abort_if(
            $target->conversations()->exists(),
            409,
            'This site has conversations and cannot be deleted. Clear its allowed origins to switch it off.',
        );

        $target->delete();

        return response()->noContent();
    }
}
