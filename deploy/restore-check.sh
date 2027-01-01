#!/usr/bin/env bash
# Proves that a backup can be restored: puts it in a new database, checks the books and the links in it, and drops that database again.
# Usage: PGHOST=… PGUSER=… PGPASSWORD=… deploy/restore-check.sh /path/to/database.sql[.gz]
# Never touches another database. Needs the right to create one, and `npm run build` in backend/.
set -euo pipefail
file=${1:?the backup file}
here=$(cd "$(dirname "$0")/.." && pwd)
name="restore_check_$(date +%Y%m%d%H%M%S)_$$"
case $file in *.gz) read_it=(gzip -dc) ;; *) read_it=(cat) ;; esac
createdb "$name"
trap 'dropdb --if-exists --force "$name"' EXIT
start=$SECONDS
"${read_it[@]}" "$file" | psql -q -v ON_ERROR_STOP=1 --single-transaction -d "$name" > /dev/null
echo "restored in $((SECONDS - start)) s"
psql -At -d "$name" -c "select 'tables: ' || count(*) from information_schema.tables where table_schema = 'public'" \
  -c "select 'last migration: ' || migration from migrations order by id desc limit 1" -c "select 'users: ' || count(*) from users" -c "select 'ledger entries: ' || count(*) || ', last of ' || coalesce(max(entry_date)::text, '-') from journal_entries"
cd "$here/backend"
# By the environment: an address in the command line would show the password to everyone on the machine.
DATABASE_URL=$(node -p '`postgresql://${encodeURIComponent(process.env.PGUSER ?? "postgres")}:${encodeURIComponent(process.env.PGPASSWORD ?? "")}@${process.env.PGHOST ?? "127.0.0.1"}:${process.env.PGPORT ?? 5432}/'"$name"'`')
export DATABASE_URL
node --enable-source-maps dist/src/check-data.js
