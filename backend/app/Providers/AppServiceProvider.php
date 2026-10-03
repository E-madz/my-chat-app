<?php

namespace App\Providers;

use App\Models\Visitor;
use App\Models\WorkspaceMember;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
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

            return Visitor::where('token_hash', Visitor::hashToken($token))->first();
        });
    }
}
