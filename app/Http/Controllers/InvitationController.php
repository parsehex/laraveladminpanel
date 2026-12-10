<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserAction;
use App\Models\UserInvitation;
use App\Support\PanelRedirector;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Public page where an invited person creates their account. Unknown, used and expired links are 404s.
 */
class InvitationController extends Controller
{
    public function show(string $token): View
    {
        $invitation = UserInvitation::query()->pending()->withToken($token)->firstOrFail();

        return view('auth.invitation', compact('invitation', 'token'));
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $invitation = UserInvitation::query()->pending()->withToken($token)->firstOrFail();

        if ($invitation->email !== null) {
            $request->merge(['email' => $invitation->email]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email,NULL,id,deleted_at,NULL'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'email.unique' => 'An account with this email already exists. Try signing in instead.',
        ]);

        $user = DB::transaction(function () use ($invitation, $data): User {
            $lockedInvitation = UserInvitation::query()->pending()->lockForUpdate()->findOrFail($invitation->id);

            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'role' => $lockedInvitation->role,
                'platform' => $lockedInvitation->platform,
                'status' => 'active',
            ]);
            $user->syncRoles([$lockedInvitation->role]);

            $lockedInvitation->update([
                'accepted_at' => now(),
                'accepted_user_id' => $user->id,
            ]);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        UserAction::log('accept_invitation', null, [
            'invitation_id' => $invitation->id,
            'invited_by_user_id' => $invitation->created_by,
            'role' => $invitation->role,
        ], $user);

        return redirect()
            ->route(PanelRedirector::routeNameFor($user))
            ->with('success', 'Welcome, '.$user->name.'! Your account is ready.');
    }
}
