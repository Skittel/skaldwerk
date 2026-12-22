#!/bin/bash
# Richtet die Browser-Sonde für Skaldwerk ein (Playwright + Chromium unter /opt/skaldwerk/sonde, Dienstnutzer www-data).
# Einmal als ubuntu mit sudo-Rechten ausführen; danach kopiert deploy-lokal.sh die Skripte aus infra/sonde/ dorthin.
# Der KI-Worker (systemd, ProtectSystem=strict) liest /opt/skaldwerk/sonde nur; schreibbar ist /var/lib/skaldwerk/sonde (HOME).
set -e
SONDE=/opt/skaldwerk/sonde
sudo -n install -d -o www-data -g www-data -m 755 "$SONDE"
sudo -n install -d -o www-data -g www-data -m 750 /var/lib/skaldwerk/sonde
if [ ! -x "$SONDE/venv/bin/python" ]; then
  sudo -n -u www-data env HOME="$SONDE" python3 -m venv "$SONDE/venv"
fi
sudo -n -u www-data env HOME="$SONDE" "$SONDE/venv/bin/pip" install -q --upgrade pip playwright pillow
# Systempakete, die Chromium braucht (Playwright kennt die Liste)
sudo -n env PLAYWRIGHT_BROWSERS_PATH="$SONDE/browsers" "$SONDE/venv/bin/playwright" install-deps chromium
sudo -n -u www-data env HOME="$SONDE" PLAYWRIGHT_BROWSERS_PATH="$SONDE/browsers" "$SONDE/venv/bin/playwright" install chromium
sudo -n install -o www-data -g www-data -m 644 "$(dirname "$0")/../sonde/"*.py "$SONDE/"
echo "Sonde eingerichtet: $SONDE (Browser: $SONDE/browsers)"
