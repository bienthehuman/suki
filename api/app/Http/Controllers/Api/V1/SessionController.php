<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\LogIn;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

final class SessionController extends Controller
{
    /**
     * Log in (web).
     *
     * @unauthenticated
     */
    public function store(LoginRequest $request, LogIn $logIn): UserResource
    {
        abort_unless($request->hasSession(), 400, 'Cookie login is only for the web app. Use a device token.');

        $user = $logIn->handle($request->string('email')->toString(), $request->string('password')->toString());
        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return new UserResource($user);
    }

    /** Log out (web). */
    public function destroy(Request $request): Response
    {
        abort_unless($request->hasSession(), 400, 'No web session. Use DELETE /auth/tokens/current.');

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
