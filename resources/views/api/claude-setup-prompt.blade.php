Please set up my access to our inventory admin site's API so you can use it in future conversations.

1. In ~/.claude/settings.json, add these two entries to the "env" object. Keep everything else in the file exactly as it is; create the file or the "env" object if they don't exist, and replace these two entries if they're already there:
   "ADMIN_API_URL": "{!! $apiUrl !!}"
   "ADMIN_API_TOKEN": "{!! $token !!}"

2. Install the skill file:
   mkdir -p ~/.claude/skills/admin-api
   curl -sf -H "Authorization: Bearer {!! $token !!}" "{!! $apiUrl !!}/claude/skill" -o ~/.claude/skills/admin-api/SKILL.md

3. Check that it works:
   curl -sf -H "Authorization: Bearer {!! $token !!}" "{!! $apiUrl !!}/me"
   It should return my account ({!! $userName !!}).

4. Tell me when to restart Claude Code (or start a new session) so the new settings take effect.

The token is private. Don't repeat it back to me or save it anywhere except settings.json.
