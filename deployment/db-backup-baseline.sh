#!/usr/bin/env bash
# Backup DB and critical configs before performance or deploy changes.
# Run from repo root: ./deployment/db-backup-baseline.sh

set -e
cd "$(dirname "$0")/.."
STAMP=$(date +%Y%m%d-%H%M%S)
BACKUP_DIR="${BACKUP_DIR:-storage/app/backups}"

mkdir -p "$BACKUP_DIR"

# .env
if [ -f .env ]; then
  cp .env "$BACKUP_DIR/.env.bak-$STAMP"
  echo "Backed up .env to $BACKUP_DIR/.env.bak-$STAMP"
fi

# SQLite
if [ -f database/database.sqlite ]; then
  cp database/database.sqlite "$BACKUP_DIR/database.sqlite.bak-$STAMP"
  echo "Backed up database.sqlite to $BACKUP_DIR/database.sqlite.bak-$STAMP"
fi

# MySQL: optional (uncomment and set credentials)
# if [ -n "$DB_DATABASE" ]; then
#   mysqldump -u "${DB_USERNAME:-root}" -p"${DB_PASSWORD}" "$DB_DATABASE" > "$BACKUP_DIR/mysql-$STAMP.sql"
#   echo "Backed up MySQL to $BACKUP_DIR/mysql-$STAMP.sql"
# fi

echo "Baseline backup done."
echo "Restore MySQL example: gunzip -c storage/app/backups/pre-migrate-*.sql.gz | mysql -h HOST -u USER -p DB"
echo "Full runbook: deployment/RUNBOOK-ATOMIC-DEPLOY.md"
