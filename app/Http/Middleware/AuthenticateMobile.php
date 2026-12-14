<?php

namespace App\Http\Middleware;

use App\Http\Resources\Api\V1\ApiPresenter;
use App\Models\User;
use App\Services\MobileToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * API v1 authentication: stateless signed mobile token first
 * (survives ephemeral-instance reseeds), Sanctum bearer fallback for
 * tokens issued before this change / other clients.
 */
class AuthenticateMobile
{
    public function __construct(private MobileToken $tokens) {}

    public function handle(Request $request, Closure $next): Response
    {
        $bearer = $request->bearerToken();

        if (MobileToken::isMobileToken($bearer)) {
            $payload = $this->tokens->verify($bearer);
            $user = $payload
                ? User::where('email', strtolower((string) $payload['email']))->first()
                : null;

            if (! $user) {
                return ApiPresenter::error('Session expired. Please log in again.', 401);
            }
            if ($user->isSuspended()) {
                return ApiPresenter::error('Your account has been suspended. Please contact support.', 403);
            }

            Auth::setUser($user);
            $request->setUserResolver(fn () => $user);

            return $next($request);
        }

        // Sanctum fallback (legacy tokens).
        $user = Auth::guard('sanctum')->user();
        if (! $user) {
            return ApiPresenter::error('Session expired. Please log in again.', 401);
        }
        Auth::setUser($user);
        $request->setUserResolver(fn () => $user);

        return $next($request);
    }
}
