---
paths:
  - app/Support/AuthentikLogin.php
  - 'app/Http/Controllers/{AuthController,AuthentikController,InvitationController}.php'
---

# Auth

## Authentik accounts link by sub, email only when verified
A user is tied to Authentik by `users.authentik_id` (the OIDC `sub`), set only through `AuthentikLogin` with `forceFill` — never add it to `$fillable`. An existing account is linked by email on Authentik sign-in only when the `email_verified` claim is `true` (Authentik sends `false` by default since 2025.10, and users can often edit their own email there); otherwise the owner connects from Profile while signed in. Unknown Authentik users get an active account with `role = 'user'` and no Spatie role, so they only reach their profile until an admin assigns a role. Removed (soft-deleted) or inactive accounts are refused.
