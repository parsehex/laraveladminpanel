<?php

namespace App\Http\Controllers;

use App\Exceptions\AuthentikLoginRefused;
use App\Support\AuthentikLogin;
use App\Support\PanelRedirector;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

/**
 * Sign-in through Authentik, and connecting a signed-in user's Authentik account from their profile.
 */
class AuthentikController extends Controller
{
    public function redirect(): SymfonyRedirectResponse
    {
        abort_unless(AuthentikLogin::isConfigured(), 404);

        return AuthentikLogin::driver()->redirect();
    }

    public function connect(Request $request): SymfonyRedirectResponse
    {
        abort_unless(AuthentikLogin::isConfigured(), 404);

        $request->session()->put(AuthentikLogin::SESSION_CONNECT_USER_ID, $request->user()->id);

        return AuthentikLogin::driver()->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        abort_unless(AuthentikLogin::isConfigured(), 404);

        $connectingUserId = $request->session()->pull(AuthentikLogin::SESSION_CONNECT_USER_ID);
        $isConnecting = $connectingUserId !== null && $connectingUserId === Auth::id();

        if ($request->filled('error')) {
            return $this->refuse('Authentik sign-in was cancelled.', $isConnecting);
        }

        try {
            $authentikUser = AuthentikLogin::driver()->user();
        } catch (InvalidStateException) {
            return $this->refuse('Your Authentik sign-in expired. Please try again.', $isConnecting);
        } catch (GuzzleException $exception) {
            report($exception);

            return $this->refuse('Could not finish signing in with Authentik. Please try again.', $isConnecting);
        }

        try {
            if ($isConnecting) {
                AuthentikLogin::connect($request->user(), $authentikUser);

                return redirect()->route('admin.profile.edit')->with('success', 'Your Authentik account is connected.');
            }

            $user = AuthentikLogin::findOrCreateUser($authentikUser);
        } catch (AuthentikLoginRefused $refusal) {
            return $this->refuse($refusal->getMessage(), $isConnecting);
        }

        if (! $user->isActive()) {
            return $this->refuse('Your account is inactive. Please contact administrator.', false);
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put(AuthentikLogin::SESSION_SIGNED_IN, true);

        $destination = PanelRedirector::routeNameFor($user);
        $greeting = $user->wasRecentlyCreated
            ? 'Welcome, '.$user->name.'! An administrator still needs to give you access.'
            : 'Welcome back, '.$user->name.'!';

        return redirect()->route($destination)->with('success', $greeting);
    }

    private function refuse(string $message, bool $isConnecting): RedirectResponse
    {
        if ($isConnecting) {
            return redirect()->route('admin.profile.edit')->with('error', $message);
        }

        return redirect()->route('login')->withErrors(['authentik' => $message]);
    }
}
