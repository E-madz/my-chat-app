<?php

namespace App\Providers;

use App\Models\Visitor;
use App\Tenancy\CurrentWorkspace;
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
        // Scoped: a fresh instance per request / job, so no tenant can leak into the next one.
        $this->app->scoped(CurrentWorkspace::class);
    }

    public function boot(): void
    {
        $this->configureGuards();
        $this->configureRateLimiting();
    }

    private function configureGuards(): void
    {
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
        // Brute force: attempts are counted per email+IP (a targeted guess) and per IP (spraying
        // many emails). Both apply to every attempt, successful or not.
        RateLimiter::for('auth-login', function (Request $request) {
            $email = $request->input('email');

            return [
                Limit::perMinute(config('chat.rate_limits.auth_login_email_ip'))
                    ->by('login:'.(is_string($email) ? Str::lower(Str::limit($email, 255, '')) : '').'|'.$request->ip()),
                Limit::perMinute(config('chat.rate_limits.auth_login_ip'))->by('login-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('auth-password', fn (Request $request) => Limit::perMinute(config('chat.rate_limits.auth_password'))
            ->by('password:'.($request->user('panel')?->id ?? $request->ip())));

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
