<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAgent
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        if (! $user->isAgent() && ! $user->isManager()) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden. This API is restricted to Agent/Manager accounts.',
            ], 403);
        }

        // APP-FR-3: Blocked agents are signed out at the next request and cannot log in.
        if (! $user->isActive()) {
            $user->tokens()->delete();
            $user->update(['device_push_token' => null]);

            return response()->json([
                'success' => false,
                'message' => 'Your account has been blocked. You have been signed out.',
                'code' => 'ACCOUNT_BLOCKED',
            ], 403);
        }

        return $next($request);
    }
}
