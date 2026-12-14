---
paths:
  - 'app/**/*.php'
  - config/database.php
---

# Database

## Production may run with emulated prepares: never compare a PHP int to a text column
The new site reaches its database across the internet with `DB_EMULATE_PREPARES=true` (one round trip per query instead of three; the dashboard went from ~1.7s to ~0.6s at 17ms latency) and `DB_PERSISTENT=true`. With emulation, PDO writes integer bindings into the SQL unquoted, so `where('unit_label', 5)` or `->where('extra->id', $int)` becomes `text_column = 5` and Postgres errors; with server-side prepares it silently worked. Cast to `(string)` when comparing request ints or IDs against varchar/text/JSON-text. Booleans are handled by Laravel's PostgresConnection (`'true'`/`'false'` under emulation). Tests run without emulation by default; run `DB_EMULATE_PREPARES=true vendor/bin/phpunit` to check.
