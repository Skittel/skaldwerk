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
# KI-Worker: Unit aus dem Repo installieren und neu starten (neuer Code)
if ! cmp -s "$QUELLE/infra/systemd/skaldwerk-ki.service" /etc/systemd/system/skaldwerk-ki.service; then
  sudo -n install -m 644 "$QUELLE/infra/systemd/skaldwerk-ki.service" /etc/systemd/system/skaldwerk-ki.service && sudo -n systemctl daemon-reload && sudo -n systemctl enable -q skaldwerk-ki
fi
sudo -n systemctl restart skaldwerk-ki
echo "deploy ok $(git -C "$QUELLE" rev-parse --short HEAD)"
