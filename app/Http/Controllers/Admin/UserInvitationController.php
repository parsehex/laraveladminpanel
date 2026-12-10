<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\UserInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Invite links created from the Users page. Each link lets one person create their own account with the role chosen here.
 */
class UserInvitationController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:users.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', 'string', Rule::in(Role::query()->where('guard_name', 'web')->pluck('name'))],
            'name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'email', 'max:255', 'unique:users,email,NULL,id,deleted_at,NULL'],
            'platform' => ['nullable', Rule::in(['amazon', 'shopify'])],
        ], [
            'email.unique' => 'Someone already has an account with this email.',
        ]);

        [, $plainToken] = UserInvitation::issue($data, $request->user());

        return redirect()
            ->route('admin.users.index')
            ->with('invitation_url', route('invitation.show', $plainToken))
            ->with('success', 'Invite link created. Copy it now; it will not be shown again.');
    }

    public function destroy(UserInvitation $invitation): RedirectResponse
    {
        abort_if($invitation->accepted_at !== null, 404);

        $invitation->delete();

        return redirect()
            ->route('admin.users.index')
            ->with('success', 'Invite link revoked.');
    }
}
