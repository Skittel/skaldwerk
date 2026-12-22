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
# systemd-Units aus dem Repo installieren (KI-Worker, Aufräumlauf samt Timer); Worker neu starten (neuer Code)
for u in "$QUELLE"/infra/systemd/*.service "$QUELLE"/infra/systemd/*.timer; do
  n=$(basename "$u")
  if ! cmp -s "$u" "/etc/systemd/system/$n"; then
    sudo -n install -m 644 "$u" "/etc/systemd/system/$n" && sudo -n systemctl daemon-reload
  fi
done
# Die PHP-Unit (mod_php: apache2, sonst php-fpm) darf /proc/cpuinfo & Co. lesen – Systemwerte für GET /status
PHPUNIT=$(systemctl list-units --type=service --all --no-legend "php*-fpm.service" 2>/dev/null | awk '{print $1}' | head -1)
[ -z "$PHPUNIT" ] && PHPUNIT=apache2.service
if ! cmp -s "$QUELLE/infra/systemd/php-skaldwerk.conf" "/etc/systemd/system/$PHPUNIT.d/skaldwerk.conf"; then
  sudo -n install -d -m 755 "/etc/systemd/system/$PHPUNIT.d" \
    && sudo -n install -m 644 "$QUELLE/infra/systemd/php-skaldwerk.conf" "/etc/systemd/system/$PHPUNIT.d/skaldwerk.conf" \
    && sudo -n systemctl daemon-reload && sudo -n systemctl restart "$PHPUNIT"
fi
# Browser-Sonde (vorschau_ansehen): Skripte nach /opt/skaldwerk/sonde, sofern eingerichtet (infra/skripte/sonde-einrichten.sh)
if [ -d /opt/skaldwerk/sonde ]; then
  for s in "$QUELLE"/infra/sonde/*.py; do
    cmp -s "$s" "/opt/skaldwerk/sonde/$(basename "$s")" || sudo -n install -o www-data -g www-data -m 644 "$s" "/opt/skaldwerk/sonde/$(basename "$s")"
  done
fi
sudo -n systemctl enable -q skaldwerk-ki skaldwerk-aufraeumen.timer
sudo -n systemctl start skaldwerk-aufraeumen.timer
sudo -n systemctl restart skaldwerk-ki
git -C "$QUELLE" rev-parse --short HEAD | sudo -n tee "$ZIEL/VERSION" >/dev/null
echo "deploy ok $(git -C "$QUELLE" rev-parse --short HEAD)"
