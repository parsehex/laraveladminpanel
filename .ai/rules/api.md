---
paths:
  - routes/api.php
  - 'app/Http/Controllers/Api/**'
  - 'app/Http/Resources/V1/**'
  - 'resources/views/api/**'
---

# API

## API endpoints mirror web permissions and stay token-ability gated
`/api/v1` routes run `auth:sanctum`, `api.user` (active + admin access, same as login/AdminMiddleware) and `abilities:read`, then the same `permission:` middleware as the matching admin page — a token must never see more than its owner can in the browser. Tokens are created/revoked by each user on their Profile page (`ApiTokenController`) with `ApiTokenController::ABILITIES`. v1 is read-only; write endpoints should require a new ability (e.g. `write`) rather than reusing `read`.

## Keep the live Claude guide in sync with the endpoints
Claude Code users install a small stub skill (`resources/views/api/claude-skill.blade.php`, served at `/api/v1/claude/skill`) that fetches the live guide (`resources/views/api/claude-guide.blade.php`, `/api/v1/claude/guide`) each conversation. When adding, renaming or changing filters/fields on an endpoint, update the guide in the same change — it is the only API documentation Claude sees, and a test fails if an endpoint path is missing from it. Guide edits reach everyone on deploy. Only change the stub when unavoidable, and bump `ClaudeController::SKILL_VERSION` when you do: the guide uses it to tell Claude to re-download outdated installed copies. The stub must stay generic (URL and token come from `ADMIN_API_URL` / `ADMIN_API_TOKEN` in the user's Claude settings, set by the Profile page's setup prompt).

## API list conventions
List endpoints extend `Api\V1\ApiController`: validate filters (422 on bad input, never silently ignore), `per_page` default 50 / max 200, whitelisted `sort`/`direction`, multi-value filters accept `a,b` or `a[]=`. Do not use `PageSize::resolve()` or `DataTable` sort resolution in the API — they write user preferences. Money is exposed as numbers; blank item status is reported as `Triage` (filter via `ApplianceStatusFilter`). Items lists use `onLiveTruck()` like the admin pages.
