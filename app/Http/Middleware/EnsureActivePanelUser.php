<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActivePanelUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->canSignInToPanel()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->withErrors(['email' => 'You do not have access to the admin panel or your account has been blocked.']);
        }

        if ($user->must_change_password && ! $request->routeIs('profile.*') && ! $request->routeIs('logout')) {
            return redirect()->route('profile.edit')
                ->with('warning', 'Please change your auto-generated password before continuing.');
        }

        return $next($request);
    }
}
