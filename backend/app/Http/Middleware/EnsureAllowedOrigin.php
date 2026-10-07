<?php

namespace App\Http\Middleware;

use App\Models\Site;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Only the origins registered on a site may use its key.
 *
 * The site is the authenticated visitor's, or - on the unauthenticated session endpoint -
 * the one named by `site_key`. An unknown key is left to validation (422).
 *
 * This keeps other websites from reusing a public site key in a browser. It is not a defence
 * against a non-browser client, which can send any Origin header it likes: tokens and rate
 * limits cover that.
 */
class EnsureAllowedOrigin
{
    public function handle(Request $request, Closure $next): Response
    {
        $site = $request->user('widget')?->site ?? $this->siteFromRequest($request);

        if ($site !== null && ! $site->allowsOrigin($request->headers->get('Origin'))) {
            throw new AccessDeniedHttpException('Origin not allowed.');
        }

        return $next($request);
    }

    private function siteFromRequest(Request $request): ?Site
    {
        $key = $request->input('site_key');

        return is_string($key) ? Site::where('site_key', $key)->first() : null;
    }
}
