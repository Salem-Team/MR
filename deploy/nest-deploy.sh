#!/usr/bin/env bash
# Puts the main branch on the live server. Run as root. Takes the place of the script that deployed Laravel on MySQL.
set -Eeuo pipefail
trap 'echo "stopped at line $LINENO: $BASH_COMMAND" >&2' ERR
umask 022
APP=/var/www/mr; HOME_DIR=/srv/mr-nest; PGSOCK=(-h /var/run/postgresql -p 55433); export COMPOSER_ALLOW_SUPERUSER=1
cd "$APP"

SAVE="/root/mr-before-$(date +%Y%m%d-%H%M%S)"
( umask 077; mkdir "$SAVE"
  for db in $(cd /; runuser -u postgres -- psql "${PGSOCK[@]}" -Atc "select datname from pg_database where datname like 'rootk\_mr%'"); do
    (cd /; runuser -u postgres -- pg_dump "${PGSOCK[@]}" -Fc "$db") > "$SAVE/$db.dump"; pg_restore -l "$SAVE/$db.dump" | grep 'TABLE DATA' > /dev/null
  done; ls "$SAVE"/*.dump )

git update-index --no-skip-worktree typed-router.d.ts 2>/dev/null || true
# Only changed files of the repository: with --include-untracked git also removes the empty folders of storage/, and Laravel then does not start.
git diff --quiet HEAD || git stash push -m "pre-deploy-$(date +%s)"
git pull --ff-only origin main
composer install --no-dev --optimize-autoloader --no-interaction
npm ci && npm run build

# Built beside the one that runs, which is not touched until the end.
NEW="$HOME_DIR/$(git rev-parse --short HEAD)"
if [[ ! -f "$NEW/ready" ]]; then
  rm -rf "$NEW"; mkdir -p "$NEW"; git archive HEAD backend | tar -x --strip-components=1 -C "$NEW"
  ( cd "$NEW" && npm ci && NODE_OPTIONS=--max-old-space-size=3500 npm run build && touch ready )
fi

mr-php artisan optimize:clear
mr-php artisan migrate --force --no-interaction
mr-php artisan tenants:update --no-interaction
mr-php artisan permissions:sync --no-interaction
chown -R www-data:www-data storage bootstrap/cache

OLD="$(readlink "$HOME_DIR/current" || true)"
start() { ln -sfn "$1" "$HOME_DIR/current"; systemctl restart mr-nest; for _ in $(seq 30); do curl -fsS -o /dev/null http://127.0.0.1:3101/nest/health/ready 2>/dev/null && return; sleep 1; done; return 1; }
start "$NEW" || { echo "the new release does not answer; going back to $OLD" >&2; [[ -z "$OLD" ]] || start "$OLD"; exit 1; }
echo "__DEPLOYED__ $(git log -1 --format='%h %s')"
