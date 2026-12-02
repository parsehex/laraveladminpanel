---
paths:
  - routes/api.php
  - 'app/Http/Controllers/Api/**'
  - 'app/Http/Resources/V1/**'
  - resources/views/api/claude-skill.blade.php
---

# API

## API endpoints mirror web permissions and stay token-ability gated
`/api/v1` routes run `auth:sanctum`, `api.user` (active + admin access, same as login/AdminMiddleware) and `abilities:read`, then the same `permission:` middleware as the matching admin page — a token must never see more than its owner can in the browser. Tokens are created/revoked by each user on their Profile page (`ApiTokenController`) with `ApiTokenController::ABILITIES`. v1 is read-only; write endpoints should require a new ability (e.g. `write`) rather than reusing `read`.

## Keep the Claude skill in sync with the endpoints
`resources/views/api/claude-skill.blade.php` is the SKILL.md users download from their Profile page so Claude Code knows how to call the API. When adding, renaming or changing filters/fields on an endpoint, update the skill in the same change — it is the only API documentation Claude sees.

## API list conventions
List endpoints extend `Api\V1\ApiController`: validate filters (422 on bad input, never silently ignore), `per_page` default 50 / max 200, whitelisted `sort`/`direction`, multi-value filters accept `a,b` or `a[]=`. Do not use `PageSize::resolve()` or `DataTable` sort resolution in the API — they write user preferences. Money is exposed as numbers; blank item status is reported as `Triage` (filter via `ApplianceStatusFilter`). Items lists use `onLiveTruck()` like the admin pages.
