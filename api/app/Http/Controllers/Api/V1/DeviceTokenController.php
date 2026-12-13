<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\IssueDeviceToken;
use App\Actions\Auth\RevokeDeviceToken;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\DeviceTokenRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\TransientToken;

final class DeviceTokenController extends Controller
{
    /**
     * Issue a device token.
     *
     * The token expires 12 hours after it is issued (one shift), at `expires_at`. After that
     * every request gets 401 and the device logs in again.
     *
     * @unauthenticated
     *
     * @throws AuthorizationException
     */
    public function store(DeviceTokenRequest $request, IssueDeviceToken $issue): JsonResponse
    {
        $token = $issue->handle(
            $request->string('email')->toString(),
            $request->string('password')->toString(),
            $request->string('device_name')->toString(),
        );

        return response()->json([
            /** @var string */
            'token' => $token->plainTextToken,
            /** @var string ISO 8601 UTC. */
            'expires_at' => $token->accessToken->expires_at?->toIso8601ZuluString(),
        ], 201);
    }

    /** Log this device out. */
    public function destroy(Request $request, RevokeDeviceToken $revoke): Response
    {
        /** @var User $user */
        $user = $request->user();
        /** @var PersonalAccessToken|TransientToken|null $token Cookie sessions carry a TransientToken. */
        $token = $user->currentAccessToken();
        abort_unless($token instanceof PersonalAccessToken, 400, 'This request was not made with a device token.');

        $revoke->handle($user, $token);

        return response()->noContent();
    }
}
