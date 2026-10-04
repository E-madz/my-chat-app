<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChangePasswordRequest;
use App\Models\WorkspaceMember;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class PasswordController extends Controller
{
    /**
     * Change the member's own password. Every other session is signed out: someone who knew the old
     * password must not stay logged in. The session making this request stays.
     */
    public function update(ChangePasswordRequest $request): Response
    {
        /** @var WorkspaceMember $member */
        $member = $request->user('panel');

        if (! Hash::check($request->validated('current_password'), $member->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['The current password is incorrect.'],
            ]);
        }

        $member->forceFill(['password' => $request->validated('password')])->save();

        $member->tokens()->whereKeyNot($member->currentAccessToken()->getKey())->delete();

        return response()->noContent();
    }
}
