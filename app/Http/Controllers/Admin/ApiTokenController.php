<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Personal API tokens for the signed-in user, managed from their Profile page.
 */
class ApiTokenController extends Controller
{
    /**
     * Every token can read. Lookups need this ability.
     */
    public const READ = 'read';

    /**
     * Tokens created with "Allow changes" can also call write endpoints (still limited by the owner's permissions).
     */
    public const WRITE = 'write';

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token_name' => ['required', 'string', 'max:100'],
            'allow_changes' => ['nullable', 'boolean'],
        ]);

        $abilities = $request->boolean('allow_changes') ? [self::READ, self::WRITE] : [self::READ];

        $token = $request->user()->createToken($data['token_name'], $abilities);

        return redirect()
            ->route('admin.profile.edit')
            ->with('api_token', $token->plainTextToken)
            ->with('success', __('API token created. Copy it now; it will not be shown again.'));
    }

    public function destroy(Request $request, int $tokenId): RedirectResponse
    {
        $token = $request->user()->tokens()->whereKey($tokenId)->firstOrFail();
        $token->delete();

        return redirect()
            ->route('admin.profile.edit')
            ->with('success', __('API token ":name" revoked.', ['name' => $token->name]));
    }
}
