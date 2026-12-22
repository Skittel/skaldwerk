#!/usr/bin/env python3
"""Skaldwerk-Sonde: Bildschirmaufnahme einer Vorschauseite für das KI-Werkzeug vorschau_ansehen (22.12.2026).

Aufruf:  aufnahme.py '<json>'
         {"url": "https://xxxx-xxxx-kennung.skaldwerk.site/index.html", "breite": 1366, "hoehe": 900,
          "scroll": 0, "ausgabe": "/pfad/bild.jpg", "sekunden": 40}
Ausgabe: eine JSON-Zeile auf stdout
         {"ok": true, "titel", "seitenhoehe", "breite", "hoehe", "scroll", "konsole": [...], "fehlgeschlagen": [...],
          "http_fehler": [...], "dauer"}   bzw.   {"ok": false, "fehler": "..."}

Sicherheit: Die Seite ist Kundencode und darf im Browser alles anfordern – deshalb werden Anfragen an private, lokale
oder nicht öffentliche Adressen abgebrochen (nur der Vorschauhost selbst ist immer erlaubt). Nur http(s).
Läuft als www-data im Sandkasten des KI-Workers (HOME=/var/lib/skaldwerk/sonde, Browser unter /opt/skaldwerk/sonde).
"""
import ipaddress
import json
import socket
import sys
import time
from urllib.parse import urlsplit

from playwright.sync_api import TimeoutError as PwTimeout
from playwright.sync_api import sync_playwright

_privat_cache = {}


def privat(host: str) -> bool:
    """True, wenn der Host nicht öffentlich ist (Loopback, LAN, Link-local, Metadaten-Adressen, lokale Namen)."""
    if host in _privat_cache:
        return _privat_cache[host]
    h = host.strip("[]").lower()
    erg = False
    try:
        erg = not ipaddress.ip_address(h).is_global
    except ValueError:
        if h in ("localhost",) or h.endswith((".local", ".internal", ".localhost")) or "." not in h:
            erg = True
        else:
            try:
                infos = socket.getaddrinfo(h, None)
                erg = any(not ipaddress.ip_address(i[4][0]).is_global for i in infos)
            except (socket.gaierror, ValueError):
                erg = False  # löst nicht auf – der Browser scheitert dann selbst
    _privat_cache[host] = erg
    return erg


def main() -> int:
    t0 = time.time()
    try:
        auftrag = json.loads(sys.argv[1])
        url = str(auftrag["url"])
        breite = max(320, min(1920, int(auftrag.get("breite", 1366))))
        hoehe = max(400, min(1600, int(auftrag.get("hoehe", 900))))
        scroll = max(0, min(100000, int(auftrag.get("scroll", 0))))
        ausgabe = str(auftrag["ausgabe"])
        sekunden = max(5, min(120, int(auftrag.get("sekunden", 40))))
    except (IndexError, KeyError, ValueError, TypeError) as e:
        print(json.dumps({"ok": False, "fehler": "Aufruf: " + str(e)}))
        return 2
    eigener = (urlsplit(url).hostname or "").lower()
    if urlsplit(url).scheme not in ("http", "https") or eigener == "":
        print(json.dumps({"ok": False, "fehler": "nur http(s)-Adressen"}))
        return 2

    konsole, fehlgeschlagen, http_fehler, blockiert = [], [], [], []

    def weiche(route, request):
        u = urlsplit(request.url)
        if u.scheme in ("data", "blob", "about"):
            return route.continue_()
        host = (u.hostname or "").lower()
        if u.scheme not in ("http", "https") or (host != eigener and privat(host)):
            if len(blockiert) < 20:
                blockiert.append(request.url[:160])
            return route.abort("blockedbyclient")
        return route.continue_()

    try:
        with sync_playwright() as p:
            browser = p.chromium.launch(headless=True, args=["--disable-dev-shm-usage"])
            ctx = browser.new_context(
                viewport={"width": breite, "height": hoehe}, locale="de-DE", device_scale_factor=1,
                is_mobile=breite < 600, has_touch=breite < 600,
                user_agent=("Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1"
                            if breite < 600 else None),
            )
            ctx.route("**/*", weiche)
            pg = ctx.new_page()
            pg.on("console", lambda m: konsole.append(m.text[:200]) if m.type == "error" and len(konsole) < 10 else None)
            pg.on("pageerror", lambda e: konsole.append("Skriptfehler: " + str(e)[:200]) if len(konsole) < 10 else None)
            pg.on("requestfailed", lambda r: fehlgeschlagen.append(r.url[:160]) if len(fehlgeschlagen) < 10 and r.url[:160] not in blockiert else None)
            pg.on("response", lambda r: http_fehler.append(f"{r.status} {r.url[:160]}") if r.status >= 400 and len(http_fehler) < 10 else None)
            try:
                antwort = pg.goto(url, wait_until="networkidle", timeout=max(1000, (sekunden - 5) * 1000))
            except PwTimeout:
                antwort = None
                konsole.append("Seite wurde nicht ruhig (networkidle), Aufnahme nach Ablauf der Wartezeit")
            if antwort is not None and antwort.status >= 400:
                print(json.dumps({"ok": False, "fehler": f"Vorschau antwortet mit HTTP {antwort.status}"}))
                browser.close()
                return 1
            try:
                pg.evaluate("() => document.fonts ? document.fonts.ready : null")
            except Exception:
                pass
            if scroll > 0:
                pg.evaluate("y => window.scrollTo(0, y)", scroll)
                pg.wait_for_timeout(900)
            else:
                pg.wait_for_timeout(400)
            info = pg.evaluate("""() => ({titel: document.title, seitenhoehe: Math.max(document.documentElement.scrollHeight, document.body ? document.body.scrollHeight : 0),
                scrollY: Math.round(window.scrollY), bilder: document.images.length, bilderGeladen: [...document.images].filter(i => i.complete && i.naturalWidth > 0).length})""")
            pg.screenshot(path=ausgabe, type="jpeg", quality=75)
            browser.close()
    except Exception as e:  # noqa: BLE001 – alles als Fehlertext an PHP
        print(json.dumps({"ok": False, "fehler": type(e).__name__ + ": " + str(e)[:300]}))
        return 1

    print(json.dumps({
        "ok": True, "titel": info.get("titel", ""), "seitenhoehe": int(info.get("seitenhoehe", 0)), "breite": breite, "hoehe": hoehe,
        "scroll": int(info.get("scrollY", scroll)), "bilder": int(info.get("bilder", 0)), "bilder_geladen": int(info.get("bilderGeladen", 0)),
        "konsole": konsole, "fehlgeschlagen": fehlgeschlagen, "http_fehler": http_fehler, "blockiert": blockiert,
        "dauer": round(time.time() - t0, 1),
    }, ensure_ascii=False))
    return 0


if __name__ == "__main__":
    sys.exit(main())
