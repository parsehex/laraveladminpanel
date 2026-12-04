---
paths:
  - routes/api.php
  - 'app/Http/Controllers/Api/**'
  - 'app/Http/Resources/V1/**'
  - 'resources/views/api/**'
---

# API

## API endpoints mirror web permissions and stay token-ability gated
`/api/v1` routes run `auth:sanctum`, `api.user` (active + admin access, same as login/AdminMiddleware) and `abilities:read`, then the same `permission:` middleware as the matching admin page — a token must never see or do more than its owner can in the browser. Write routes sit in the `abilities:write` group; tokens get `write` only when created with "Allow changes" on the Profile page (`ApiTokenController::READ` / `WRITE`). Every new write endpoint goes in that group.

## API writes share the admin's code paths
A write endpoint must call the same code as its admin counterpart, never a re-implementation: `TruckItems` (add/edit items: model matching, category creation, truck cost re-spread), `ItemSales` (mark sold = `mark_sold`, sold details, custom sales), `CatalogModels` (create model, brand sync), `TruckAppliance::applyStatus()` / `applyLocation()`, `FurnitureQuickActions`. If the logic you need lives in a web controller, move it into `app/Support` (or the model) first and point both at it. Validate with the admin's FormRequest where one exists (subclass it under `App\Http\Requests\Api\V1` for API-specific tweaks); refuse fields the endpoint doesn't apply (422 with a pointer to the right endpoint) instead of silently ignoring them. Selling always goes through `/items/{id}/sell`, not the status endpoint, so the dashboard counts it.

## Changes made through the API are marked automatically
`user_actions` and `inventory_status_histories` have `source` (`api` or null = admin site) and `api_token_name`, filled by a model `creating` hook via `App\Support\ActionSource` whenever the request is authenticated with a personal access token. Don't set them by hand. Anything an API write changes should leave a trace in one of those tables (log a `UserAction` if the shared code path doesn't), so the "via API" badge on User Actions and item history can show it.

## Keep the live Claude guide in sync with the endpoints
Claude Code users install a small stub skill (`resources/views/api/claude-skill.blade.php`, served at `/api/v1/claude/skill`) that fetches the live guide (`resources/views/api/claude-guide.blade.php`, `/api/v1/claude/guide`) each conversation. When adding, renaming or changing filters/fields on an endpoint, update the guide in the same change — it is the only API documentation Claude sees, and a test fails if an endpoint path is missing from it. Guide edits reach everyone on deploy. Only change the stub when unavoidable, and bump `ClaudeController::SKILL_VERSION` when you do: the guide uses it to tell Claude to re-download outdated installed copies. The stub must stay generic (URL and token come from `ADMIN_API_URL` / `ADMIN_API_TOKEN` in the user's Claude settings, set by the Profile page's setup prompt).

## API list conventions
List endpoints extend `Api\V1\ApiController`: validate filters (422 on bad input, never silently ignore), `per_page` default 50 / max 200, whitelisted `sort`/`direction`, multi-value filters accept `a,b` or `a[]=`. Do not use `PageSize::resolve()` or `DataTable` sort resolution in the API — they write user preferences. Money is exposed as numbers; blank item status is reported as `Triage` (filter via `ApplianceStatusFilter`). Items lists use `onLiveTruck()` like the admin pages.
