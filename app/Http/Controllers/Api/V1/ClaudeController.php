<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Http\Response;

/**
 * Serves Claude Code's `admin-api` skill: a small installed stub, and the live guide the stub fetches.
 */
class ClaudeController extends ApiController
{
    /**
     * Bump when resources/views/api/claude-skill.blade.php changes, so the guide tells Claude
     * to re-download outdated installed copies. Guide-only changes don't need a bump.
     */
    public const SKILL_VERSION = 2;

    /**
     * The full, current usage guide. Edited freely; every Claude Code session fetches it fresh.
     */
    public function guide(): Response
    {
        return $this->markdown(view('api.claude-guide', [
            'baseUrl' => url('/api/v1'),
            'siteUrl' => url('/'),
            'skillVersion' => self::SKILL_VERSION,
        ])->render());
    }

    /**
     * The SKILL.md installed at ~/.claude/skills/admin-api/. Identical for every user.
     */
    public function skill(): Response
    {
        return $this->markdown(view('api.claude-skill', [
            'skillVersion' => self::SKILL_VERSION,
        ])->render());
    }

    private function markdown(string $content): Response
    {
        return response($content, 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
        ]);
    }
}
