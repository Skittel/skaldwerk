#!/bin/bash
# Rollt den Arbeitsstand des Repos (~/skaldwerk) nach /var/www/skaldwerk aus und fuehrt Migrationen aus.
# Nie die .env oder writable/ ueberschreiben.
set -e
QUELLE="${QUELLE:-$HOME/skaldwerk}"; ZIEL=/var/www/skaldwerk
rsync -a --delete \
  --exclude '.git' --exclude '.env' --exclude 'writable/' --exclude 'tests/' --exclude 'infra/' --exclude 'docs/' --exclude '.githooks' \
  "$QUELLE/" "$ZIEL/"
sudo -n install -d -o www-data -g www-data -m 750 "$ZIEL"/writable/{cache,logs,session,uploads,debugbar}
sudo -n chown -R ubuntu:www-data "$ZIEL"/app "$ZIEL"/public "$ZIEL"/vendor 2>/dev/null || true
cd "$ZIEL" && sudo -n -u www-data php spark migrate --all -n 2>&1 | tail -2
echo "deploy ok $(git -C "$QUELLE" rev-parse --short HEAD)"
