<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'Invalid email or password.']);
        }

        if ($user->isBlocked()) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'Your account has been blocked. Please contact the Super Admin.']);
        }

        if (! $user->canSignInToPanel()) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'You do not have access to the admin panel.']);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        AuditService::record('User', $user->id, $user->name, 'signed_in', null, null, 'Signed in to Web CRM', $user);

        if ($user->must_change_password) {
            return redirect()->route('profile.edit')
                ->with('warning', 'Welcome! Please set a new password to secure your account.');
        }

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user) {
            AuditService::record('User', $user->id, $user->name, 'signed_out', null, null, 'Signed out of Web CRM', $user);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'You have been signed out.');
    }

    public function editProfile(Request $request): View
    {
        return view('profile.edit', ['user' => $request->user()->load('manager')]);
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $user = $request->user();
        $user->update([
            'password' => Hash::make($request->password),
            'must_change_password' => false,
        ]);

        AuditService::record('User', $user->id, $user->name, 'password_changed', null, null, 'Updated own password', $user);

        return redirect()->route('dashboard')->with('success', 'Password updated successfully.');
    }
}
