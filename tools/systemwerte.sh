#!/bin/bash
# Liest die Systemwerte eines Servers und gibt sie als JSON aus.
#
# Wird über SSH auf die Standardeingabe gegeben, damit auf den Servern nichts
# installiert werden muss:  ssh <host> bash -s < tools/systemwerte.sh
#
# Kommt ohne sudo aus — alles steht in /proc oder liefert df. Herkunft: Kuratoron Static tools/systemwerte.sh;
# hier liest die Verwaltungs-API (GET /api/v1/status) damit die Werte des Skaldwerk-Servers.
set -u

zahl() { printf '%s' "${1:-0}" | grep -oE '^[0-9]+([.][0-9]+)?' || printf '0'; }

CPU_MODELL=$(grep -m1 '^model name' /proc/cpuinfo 2>/dev/null | cut -d: -f2- | sed 's/^ *//; s/"/ /g')
[ -z "$CPU_MODELL" ] && CPU_MODELL=$(grep -m1 '^Model' /proc/cpuinfo 2>/dev/null | cut -d: -f2- | sed 's/^ *//')
KERNE=$(grep -c '^processor' /proc/cpuinfo 2>/dev/null || echo 0)

# Auf einer virtuellen Maschine sagt das CPU-Modell wenig ("Haswell, no TSX" ist
# ein Platzhalter von QEMU). Dann ist die Plattform die nützlichere Angabe.
VIRT=$(systemd-detect-virt 2>/dev/null || echo unbekannt)
[ -z "$VIRT" ] && VIRT=unbekannt
DMI_HERSTELLER=$(cat /sys/class/dmi/id/sys_vendor 2>/dev/null | tr -d '"\\')
DMI_PRODUKT=$(cat /sys/class/dmi/id/product_name 2>/dev/null | tr -d '"\\')
# Alle drei Mittelwerte: eine Minute, fünf, fünfzehn. Erst im Vergleich sieht
# man, ob eine Last gerade entsteht, anhält oder abklingt.
LOAD=$(cut -d' ' -f1 /proc/loadavg 2>/dev/null)
LOAD5=$(cut -d' ' -f2 /proc/loadavg 2>/dev/null)
LOAD15=$(cut -d' ' -f3 /proc/loadavg 2>/dev/null)

# Auslastung aus zwei Blicken auf /proc/stat: was zwischen beiden nicht
# untätig war, ist die Last.
lese_stat() { grep -m1 '^cpu ' /proc/stat | awk '{ges=0; for(i=2;i<=NF;i++) ges+=$i; print ges, $5+$6}'; }
A=$(lese_stat); sleep 1; B=$(lese_stat)
CPU_PROZENT=$(awk -v a="$A" -v b="$B" 'BEGIN {
    split(a, x, " "); split(b, y, " ");
    dg = y[1] - x[1]; di = y[2] - x[2];
    if (dg <= 0) { print 0 } else { printf "%.1f", (dg - di) * 100 / dg }
}')

RAM_GESAMT=$(awk '/^MemTotal:/ {print $2}' /proc/meminfo 2>/dev/null)
RAM_FREI=$(awk '/^MemAvailable:/ {print $2}' /proc/meminfo 2>/dev/null)
RAM_PROZENT=$(awk -v g="${RAM_GESAMT:-0}" -v f="${RAM_FREI:-0}" 'BEGIN { if (g<=0) print 0; else printf "%.1f", (g-f)*100/g }')

# Der Datenträger, auf dem das Wurzelverzeichnis liegt
LESE_DF=$(df -kP / 2>/dev/null | tail -1)
ST_GESAMT=$(printf '%s' "$LESE_DF" | awk '{print $2}')
ST_BENUTZT=$(printf '%s' "$LESE_DF" | awk '{print $3}')
ST_PROZENT=$(awk -v g="${ST_GESAMT:-0}" -v b="${ST_BENUTZT:-0}" 'BEGIN { if (g<=0) print 0; else printf "%.1f", b*100/g }')

LAUFZEIT=$(cut -d. -f1 /proc/uptime 2>/dev/null)

# Software-Stände (für ArgusControl, 21.11.2026): nur Ziffern und Punkte, damit
# das JSON unten sicher bleibt. Python: die Laufzeit des Kuratoron-Dienstes im
# venv, sonst das System-Python.
nurversion() { printf '%s' "$1" | grep -oE '[0-9]+(\.[0-9]+)+' | head -1; }
# Webserver nur, wenn der Dienst läuft (auf lb-de01 ist apache2 nur installiert, nicht aktiv)
V_NGINX=""; V_APACHE=""
systemctl is-active --quiet nginx 2>/dev/null && V_NGINX=$(nurversion "$(nginx -v 2>&1)")
systemctl is-active --quiet apache2 2>/dev/null && V_APACHE=$(nurversion "$(apache2 -v 2>/dev/null | head -1)")
V_PHP=$(nurversion "$(php -v 2>/dev/null | head -1)")
V_PY=""
for VENV in /opt/kuratoron-*/venv/bin/python; do
    [ -x "$VENV" ] && V_PY=$(nurversion "$("$VENV" --version 2>&1)") && break
done
[ -z "$V_PY" ] && V_PY=$(nurversion "$(python3 --version 2>&1)")
SOFTWARE=""
sw() { [ -z "$2" ] && return; SOFTWARE="${SOFTWARE:+$SOFTWARE,}\"$1\":\"$2\""; }
sw nginx "$V_NGINX"; sw apache2 "$V_APACHE"; sw php "$V_PHP"; sw python "$V_PY"

# Adressen je Schnittstelle: trägt eine Schnittstelle eine private Adresse
# (10/8, 172.16/12, 192.168/16 oder ULA fc00::/7), zählt alles darauf als LAN;
# der Rest ist öffentlich. So landen auch die IONOS-Cubes mit DHCP-IPv4 richtig.
OEFF4=""; OEFF6=""; LAN=""
anhaengen() { eval "cur=\$$1"; [ -z "$2" ] && return; eval "$1=\"\${cur:+\$cur, }$2\""; }
for IF in $(ls /sys/class/net 2>/dev/null | grep -v '^lo$'); do
    V4S=$(ip -o -4 addr show dev "$IF" scope global 2>/dev/null | awk '{print $4}' | cut -d/ -f1)
    V6S=$(ip -o -6 addr show dev "$IF" scope global 2>/dev/null | awk '{print $4}' | cut -d/ -f1)
    IST_LAN=0
    for a in $V4S; do case "$a" in 10.*|192.168.*|172.1[6-9].*|172.2[0-9].*|172.3[01].*) IST_LAN=1;; esac; done
    for a in $V6S; do case "$a" in f[cdFD]*) IST_LAN=1;; esac; done
    if [ "$IST_LAN" = 1 ]; then
        for a in $V4S $V6S; do anhaengen LAN "$a"; done
    else
        for a in $V4S; do anhaengen OEFF4 "$a"; done
        for a in $V6S; do anhaengen OEFF6 "$a"; done
    fi
done

printf '{'
printf '"cpuModell":"%s",' "$(printf '%s' "$CPU_MODELL" | tr -d '"\\')"
printf '"virtualisierung":"%s",' "$VIRT"
printf '"plattformHersteller":"%s",' "${DMI_HERSTELLER:-}"
printf '"plattformProdukt":"%s",' "${DMI_PRODUKT:-}"
printf '"kerne":%s,' "$(zahl "$KERNE")"
printf '"load":%s,' "$(zahl "$LOAD")"
printf '"load5":%s,' "$(zahl "$LOAD5")"
printf '"load15":%s,' "$(zahl "$LOAD15")"
printf '"cpuProzent":%s,' "$(zahl "$CPU_PROZENT")"
printf '"ramGesamtKb":%s,' "$(zahl "$RAM_GESAMT")"
printf '"ramProzent":%s,' "$(zahl "$RAM_PROZENT")"
printf '"speicherGesamtKb":%s,' "$(zahl "$ST_GESAMT")"
printf '"speicherProzent":%s,' "$(zahl "$ST_PROZENT")"
printf '"ipv4":"%s",' "$OEFF4"
printf '"ipv6":"%s",' "$OEFF6"
printf '"lan":"%s",' "$LAN"
printf '"laufzeitSekunden":%s,' "$(zahl "$LAUFZEIT")"
printf '"software":{%s}' "$SOFTWARE"
printf '}\n'
