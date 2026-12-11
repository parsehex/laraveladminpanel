---
paths:
  - 'scripts/**'
---

# Scripts

## Dev DB restore from dumps
Use scripts/restore-dev-db.sh (composer restore:dev) to load a Postgres dump into the local dev DB. It auto-detects Dokploy gzipped -Fc dumps (*.sql.gz), custom PGDMP dumps, and plain SQL. After restore it migrates and seeds InventoryStatusSeeder, FlowSeeder, and local-only UserSeeder. Never point it at *_testing.

## Remote restore is atomic and never seeds users
scripts/restore-remote-db.sh (composer restore:remote) replaces a remote database (e.g. the self-hosted Dokploy one) from a dump: it shows the target and requires typing its database name, then wipes `public` and restores in ONE psql transaction with ON_ERROR_STOP, so any failure leaves the target untouched. It does not migrate or seed; redeploying runs docker/start.sh. Prod dumps from the old host contain non-standard `ALTER COLUMN ... SET (pg_attver=...)` lines (and pg_dump 17+ writes `SET transaction_timeout`); the script strips them. restore-dev-db.sh doesn't stop on errors, so it skips them without saying so. Dump-format helpers live in scripts/lib/dumps.sh, shared by both restore scripts.
