<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Resources\MemberResource;
use App\Models\WorkspaceMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    /**
     * Exchange email and password for a bearer token.
     *
     * Wrong password and unknown email are indistinguishable: same status, same message, and the
     * same work (one password hash check either way, against a throwaway hash when there is no
     * such member), so neither the response nor its timing reveals which emails exist.
     */
    public function store(LoginRequest $request): JsonResponse
    {
        $password = $request->validated('password');
        $member = WorkspaceMember::where('email', Str::lower($request->validated('email')))->first();

        $passwordMatches = Hash::check($password, $member?->password ?? $this->throwawayHash());

        if (! $member || ! $passwordMatches) {
            throw ValidationException::withMessages([
                'email' => ['These credentials do not match our records.'],
            ]);
        }

        // The configured cost may have been raised since this hash was made.
        if (Hash::needsRehash($member->password)) {
            $member->forceFill(['password' => $password])->save();
        }

        $token = $member->createToken(
            $request->validated('device_name') ?? 'panel',
            ['*'],
            now()->addDays(config('chat.panel_token_ttl_days')),
        );

        return response()->json(['data' => [
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $token->accessToken->expires_at,
            'member' => MemberResource::make($member)->resolve(),
        ]]);
    }

    private function throwawayHash(): string
    {
        return Cache::rememberForever('auth:throwaway-hash', fn () => Hash::make(Str::random(32)));
    }
}
