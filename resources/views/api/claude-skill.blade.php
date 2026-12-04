---
name: admin-api
description: Look up and update live data in our inventory admin site (trucks, appliance and furniture items, product models, categories, brands, statuses, locations, parts, sales) through its API. Use whenever a task needs current data from the admin site, such as finding an item by unit label or serial, checking what is on a truck, checking which models, categories or serials already exist before building a truck import CSV, or totaling sales for a period. Also use when the user asks to change something there, such as moving items to a new status or location, marking items sold, fixing item details, adding items to a truck, or adding models.
---

<!-- skill-version: {{ $skillVersion }} -->

# Inventory admin API

The site serves the instructions for using this API live, so they always match the current API. **Before your first API call in a conversation, fetch the guide and follow it:**

```bash
curl -sf -H "Authorization: Bearer $ADMIN_API_TOKEN" "$ADMIN_API_URL/claude/guide"
```

Fetch it once per conversation. Don't rely on a version you remember from an earlier conversation.

Never print, echo or repeat `$ADMIN_API_TOKEN`.

## If the guide won't load

- **`ADMIN_API_URL` or `ADMIN_API_TOKEN` is empty:** setup isn't finished, or Claude Code hasn't been restarted since. Ask the user to restart Claude Code. If that doesn't help, they should open their Profile page in the admin site, go to the **API access** section, create a token, and paste the setup instructions it shows into Claude Code.
- **HTTP 401:** the token was revoked or replaced. Have the user create a new token the same way.
- **HTTP 403:** the user's account is inactive or has no admin access. They need to ask an admin.
- **Can't connect:** check `$ADMIN_API_URL` for typos, or the site may be down. Tell the user rather than guessing at data.
