#!/usr/bin/env bash
set -euo pipefail

# Replace a remote Postgres database (e.g. the self-hosted Dokploy instance) with a dump.
#
# The target's public schema is wiped and the dump restored in ONE transaction: if anything
# fails, the target is left exactly as it was. Nothing runs against the target before you
# confirm by typing its database name.
#
# This does not migrate or seed. Redeploy the app afterwards: docker/start.sh runs
# migrate --force, the deploy seeders and permission:cache-reset with production settings.
#
# Usage:
#   composer restore:remote
#   composer restore:remote -- path/to/backup.sql.gz
#   bash scripts/restore-remote-db.sh [dump-file]
#
# The target URL is read from a hidden prompt (or $TARGET_DATABASE_URL) and never printed.

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

# shellcheck source=lib/dumps.sh
source "$ROOT_DIR/scripts/lib/dumps.sh"

for tool in psql pg_restore; do
  if ! command -v "$tool" >/dev/null 2>&1; then
    echo "$tool not found. Install PostgreSQL client tools first." >&2
    exit 1
  fi
done

DUMP_FILE="$(resolve_dump_file "${1:-}")"

if [[ ! -f "$DUMP_FILE" ]]; then
  echo "Dump not found: $DUMP_FILE" >&2
  exit 1
fi

FORMAT="$(detect_format "$DUMP_FILE")"

TARGET_URL="${TARGET_DATABASE_URL:-}"

if [[ -z "$TARGET_URL" ]]; then
  echo "Paste the TARGET database URL, the one being replaced (input hidden), then press Enter:"
  echo "Example: postgresql://user:password@your-server:5432/dbname"
  read -r -s TARGET_URL
  echo
fi

case "$TARGET_URL" in
  postgres://*|postgresql://*)
    ;;
  *)
    echo "URL must start with postgres:// or postgresql://" >&2
    exit 1
    ;;
esac

target_psql() {
  psql "$TARGET_URL" -X -v ON_ERROR_STOP=1 "$@"
}

TARGET_HOST="${TARGET_URL#*://}"
TARGET_HOST="${TARGET_HOST##*@}"
TARGET_HOST="${TARGET_HOST%%/*}"

TARGET_INFO="$(target_psql -At -c "SELECT current_database(), current_setting('server_version_num'), current_setting('server_version'), (SELECT count(*) FROM pg_tables WHERE schemaname = 'public')")"
IFS='|' read -r TARGET_DB SERVER_VERSION_NUM SERVER_VERSION TABLE_COUNT <<<"$TARGET_INFO"

if [[ -z "$TARGET_DB" || -z "$SERVER_VERSION_NUM" ]]; then
  echo "Could not read the target database. Nothing was changed." >&2
  exit 1
fi

if [[ "$TARGET_DB" == *"_testing" ]]; then
  echo "Refusing to restore into test database [$TARGET_DB]." >&2
  exit 1
fi

TARGET_SUMMARY="no app tables yet"
if [[ "$(target_psql -At -c "SELECT to_regclass('public.users') IS NOT NULL")" == "t" ]]; then
  TARGET_SUMMARY="$(target_psql -At -c "SELECT (SELECT count(*) FROM users) || ' users, last activity ' || COALESCE((SELECT max(created_at)::text FROM user_actions), 'none')" 2>/dev/null || echo "users table present")"
fi

SOURCE_DB="unknown"
DUMPED_AT="unknown"
if [[ "$FORMAT" == custom || "$FORMAT" == gzip-custom ]]; then
  if [[ "$FORMAT" == gzip-custom ]]; then
    # pg_restore -l stops after the table of contents, so gunzip is cut off (SIGPIPE): expected.
    DUMP_TOC="$({ gunzip -c "$DUMP_FILE" 2>/dev/null || true; } | pg_restore -l)"
  else
    DUMP_TOC="$(pg_restore -l "$DUMP_FILE")"
  fi
  SOURCE_DB="$(printf '%s\n' "$DUMP_TOC" | sed -n 's/^;[[:space:]]*dbname: //p' | head -n 1)"
  DUMPED_AT="$(printf '%s\n' "$DUMP_TOC" | sed -n 's/^;[[:space:]]*Archive created at //p' | head -n 1)"
fi

echo
echo "Dump:    $DUMP_FILE ($FORMAT, $(du -h "$DUMP_FILE" | awk '{print $1}'))"
echo "         from database [$SOURCE_DB], taken $DUMPED_AT"
echo "Target:  [$TARGET_DB] on $TARGET_HOST, PostgreSQL $SERVER_VERSION"
echo "         currently $TABLE_COUNT tables; $TARGET_SUMMARY"
echo
echo "Everything in the target's public schema will be DELETED and replaced by the dump."

if [[ "$TARGET_DB" == "$SOURCE_DB" ]]; then
  echo
  echo "WARNING: the target has the same name as the database the dump came from."
  echo "Make sure this is the NEW server, not the one you dumped from."
fi

echo
read -r -p "Type the target database name to continue: " CONFIRMATION

if [[ "$CONFIRMATION" != "$TARGET_DB" ]]; then
  echo "Names don't match. Nothing was changed."
  exit 1
fi

dump_as_sql() {
  case "$FORMAT" in
    custom)
      pg_restore --no-owner --no-acl -f - "$DUMP_FILE"
      ;;
    gzip-custom)
      gunzip -c "$DUMP_FILE" | pg_restore --no-owner --no-acl -f -
      ;;
    sql)
      cat "$DUMP_FILE"
      ;;
    gzip-sql)
      gunzip -c "$DUMP_FILE"
      ;;
    *)
      echo "Unrecognized dump format: $FORMAT" >&2
      exit 1
      ;;
  esac
}

# Drop statements a plain PostgreSQL server rejects:
#  - SET transaction_timeout: written by pg_dump 17+, unknown to older servers.
#  - ALTER COLUMN ... SET (pg_attver=...): a column option the old prod host adds; not standard Postgres.
strip_unsupported_statements() {
  local patterns=('/^ALTER TABLE ONLY [^ ]* ALTER COLUMN [^ ]* SET (pg_attver=[0-9]*);$/d')

  if (( SERVER_VERSION_NUM < 170000 )); then
    patterns+=('/^SET transaction_timeout = 0;$/d')
  fi

  sed "${patterns[@]/#/-e}"
}

echo
echo "Restoring (single transaction) ..."

{
  echo "BEGIN;"
  echo "SET lock_timeout = '15s';"
  echo "SET client_min_messages = warning;"
  echo "DROP SCHEMA IF EXISTS public CASCADE;"
  echo "CREATE SCHEMA public;"
  echo "GRANT USAGE ON SCHEMA public TO PUBLIC;"
  dump_as_sql | strip_unsupported_statements
  echo "COMMIT;"
} | target_psql -q -f - >/dev/null

echo
echo "Restored. The target now has:"
target_psql -At -F ': ' -c "
  SELECT 'users', count(*)::text FROM users
  UNION ALL SELECT 'trucks', count(*)::text FROM trucks
  UNION ALL SELECT 'items', count(*)::text FROM truck_appliances
  UNION ALL SELECT 'latest migration', max(migration) FROM migrations
" | sed 's/^/  /'

unset TARGET_URL TARGET_DATABASE_URL

echo
echo "Next: redeploy the app in Dokploy so it migrates, seeds statuses/flows and resets the permission cache."
