#!/usr/bin/env bash
# Shared helpers for the restore scripts. Source, don't run.
#
# Dump formats:
#   custom       pg_dump -Fc (PGDMP)
#   gzip-custom  gzipped pg_dump -Fc (Dokploy backups, scripts/pull-prod-db.sh; often *.sql.gz)
#   sql          plain SQL
#   gzip-sql     gzipped plain SQL

DUMP_DIR="${DUMP_DIR:-storage/app/db-dumps}"

# Print the given dump path, or the newest dump in $DUMP_DIR.
resolve_dump_file() {
  if [[ $# -ge 1 && -n "${1:-}" ]]; then
    printf '%s\n' "$1"
    return
  fi

  if [[ ! -d "$DUMP_DIR" ]]; then
    echo "No dump path given and dump directory missing: $DUMP_DIR" >&2
    echo "Pass a file path, or pull one with: composer pull:prod" >&2
    exit 1
  fi

  local latest
  latest="$(find "$DUMP_DIR" -type f \( \
      -name '*.dump' -o -name '*.sql' -o -name '*.sql.gz' -o -name '*.gz' -o -name '*.backup' \
    \) -print0 2>/dev/null | xargs -0 ls -t 2>/dev/null | head -n 1 || true)"

  if [[ -z "$latest" ]]; then
    echo "No dump path given and no dumps found in $DUMP_DIR" >&2
    echo "Drop a Dokploy/Postgres backup there, or pass a path explicitly." >&2
    exit 1
  fi

  printf '%s\n' "$latest"
}

file_magic_hex() {
  od -An -tx1 -N5 "$1" | tr -d ' \n'
}

# $1=file $2=count: raw bytes from the start of possibly-gzipped content.
peek_bytes() {
  local file="$1"
  local count="$2"
  local magic
  magic="$(file_magic_hex "$file")"

  if [[ "$magic" == 1f8b* ]]; then
    gunzip -c "$file" | head -c "$count"
  else
    head -c "$count" "$file"
  fi
}

detect_format() {
  local file="$1"
  local magic peek
  magic="$(file_magic_hex "$file")"

  if [[ "$magic" == 1f8b* ]]; then
    peek="$(peek_bytes "$file" 5 | tr -d '\0' || true)"
    if [[ "$peek" == PGDMP* ]]; then
      echo "gzip-custom"
    else
      echo "gzip-sql"
    fi
    return
  fi

  peek="$(peek_bytes "$file" 5 | tr -d '\0' || true)"
  if [[ "$peek" == PGDMP* ]]; then
    echo "custom"
  else
    echo "sql"
  fi
}
