<?php

namespace App\Http\Controllers;

use App\Support\AuthentikLogin;
use App\Support\PanelRedirector;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function showLoginForm()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        abort_unless(AuthentikLogin::passwordLoginEnabled(), 404);

        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);
        $remember = $request->boolean('remember');

        if (Auth::attempt($credentials, $remember)) {
            $request->session()->regenerate();

            $user = Auth::user();

            // Check if user is active
            if (! $user->isActive()) {
                Auth::logout();

                return back()->withErrors([
                    'email' => 'Your account is inactive. Please contact administrator.',
                ]);
            }

            return redirect()
                ->route(PanelRedirector::routeNameFor($user))
                ->with('success', 'Welcome back, '.$user->name.'!');
        }

        throw ValidationException::withMessages([
            'email' => 'The provided credentials do not match our records.',
        ]);
    }

    public function logout(Request $request)
    {
        $signedInThroughAuthentik = (bool) $request->session()->get(AuthentikLogin::SESSION_SIGNED_IN, false);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $authentikLogoutUrl = AuthentikLogin::logoutUrl();

        if ($signedInThroughAuthentik && $authentikLogoutUrl !== null) {
            return redirect()->away($authentikLogoutUrl);
        }

        return redirect('/login')->with('success', 'You have been logged out successfully.');
    }
}
