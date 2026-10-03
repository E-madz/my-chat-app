<?php

namespace App\Providers;

use App\Models\Visitor;
use App\Models\WorkspaceMember;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->configureGuards();
        $this->configureRateLimiting();
    }

    private function configureGuards(): void
    {
        Auth::viaRequest('panel-token', function (Request $request): ?WorkspaceMember {
            $expected = config('chat.panel_dev_token');
            $token = $request->bearerToken();

            if (! is_string($expected) || $expected === '' || $token === null) {
                return null;
            }

            if (! hash_equals($expected, $token)) {
                return null;
            }

            return WorkspaceMember::where('email', config('chat.panel_dev_member_email'))->first();
        });

        Auth::viaRequest('visitor-token', function (Request $request): ?Visitor {
            $token = $request->bearerToken();

            if ($token === null) {
                return null;
            }

            $visitor = Visitor::where('token_hash', Visitor::hashToken($token))->first();

            // An idle token is treated like an unknown one; the widget starts over as a new visitor.
            return $visitor?->isTokenExpired() ? null : $visitor;
        });
    }

    /**
     * Limits come from config('chat.rate_limits') and are read per request.
     * The throttle middleware answers 429 with a Retry-After header.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('widget-session', function (Request $request) {
            $siteKey = $request->input('site_key');

            return [
                Limit::perMinute(config('chat.rate_limits.widget_session_ip'))->by('ip:'.$request->ip()),
                Limit::perMinute(config('chat.rate_limits.widget_session_site'))
                    ->by('site:'.(is_string($siteKey) ? Str::limit($siteKey, 64, '') : '')),
            ];
        });

        RateLimiter::for('widget-messages', fn (Request $request) => Limit::perMinute(config('chat.rate_limits.widget_messages'))
            ->by('visitor:'.($request->user('widget')?->id ?? $request->ip())));

        RateLimiter::for('widget-profile', fn (Request $request) => Limit::perMinute(config('chat.rate_limits.widget_profile'))
            ->by('visitor:'.($request->user('widget')?->id ?? $request->ip())));

        RateLimiter::for('widget-read', fn (Request $request) => Limit::perMinute(config('chat.rate_limits.widget_read'))
            ->by('visitor:'.($request->user('widget')?->id ?? $request->ip())));

        RateLimiter::for('panel', fn (Request $request) => Limit::perMinute(config('chat.rate_limits.panel'))
            ->by('member:'.($request->user('panel')?->id ?? $request->ip())));
    }
}
