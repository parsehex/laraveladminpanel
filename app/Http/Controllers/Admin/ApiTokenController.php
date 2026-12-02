<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Personal API tokens for the signed-in user, managed from their Profile page.
 */
class ApiTokenController extends Controller
{
    /**
     * Abilities granted to new tokens. The API is read-only for now.
     *
     * @var list<string>
     */
    public const ABILITIES = ['read'];

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token_name' => ['required', 'string', 'max:100'],
        ]);

        $token = $request->user()->createToken($data['token_name'], self::ABILITIES);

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

    /**
     * The Claude Code skill that teaches Claude how to call this site's API.
     */
    public function skill(): Response
    {
        $markdown = view('api.claude-skill', [
            'baseUrl' => url('/api/v1'),
            'siteUrl' => url('/'),
        ])->render();

        return response($markdown, 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="SKILL.md"',
        ]);
    }
}
