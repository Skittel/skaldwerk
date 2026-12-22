#!/usr/bin/env python3
"""Skaldwerk-Sonde: Browser-Mitschnitt für die Website-Übernahme (Stufe 2, 22.12.2026).

Lädt eine Seite in Chromium, wartet auf Ruhe, scrollt sie bis unten durch (Lazy-Loading) und legt jede Antwort,
die der Browser dabei bekommt (GET, Status 200, keine HTML-Seite), als Datei im Ordner ab. Der Index kommt als JSON-Zeile.

Aufruf:  mitschnitt.py '<json>'
         {"url": "https://www.beispiel.de/", "ordner": "/var/lib/skaldwerk/sonde/mitschnitt/abc", "breite": 1366, "hoehe": 900,
          "sekunden": 60, "max_datei_bytes": 104857600}
Ausgabe: {"ok": true, "end_url", "antworten": [{"url", "end_url", "status", "typ", "art", "bytes", "datei"|null, "ausloeser": {"typ", "url"}|null}],
         ausloeser aus CDP Network.requestWillSent (initiator): typ parser|script|preload|other, url = Skript/Stylesheet, das die Anfrage auslöste
          "seitenhoehe", "konsole": [...], "dauer"}   bzw.   {"ok": false, "fehler": "..."}

Sicherheit: nur http(s); Anfragen an nicht öffentliche Adressen (Loopback, LAN, Link-local, Metadaten, lokale Namen)
werden abgebrochen. Läuft als www-data im Sandkasten des KI-Workers (HOME=/var/lib/skaldwerk/sonde).
"""
import ipaddress
import json
import os
import socket
import sys
import time
from urllib.parse import urlsplit

from playwright.sync_api import TimeoutError as PwTimeout
from playwright.sync_api import sync_playwright

UA = "Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36"
_privat_cache = {}


def privat(host: str) -> bool:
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
                erg = False
    _privat_cache[host] = erg
    return erg


def main() -> int:
    t0 = time.time()
    try:
        a = json.loads(sys.argv[1])
        url = str(a["url"])
        ordner = str(a["ordner"])
        breite = max(320, min(1920, int(a.get("breite", 1366))))
        hoehe = max(400, min(1600, int(a.get("hoehe", 900))))
        sekunden = max(10, min(300, int(a.get("sekunden", 60))))
        max_bytes = max(1024, int(a.get("max_datei_bytes", 100 * 1024 * 1024)))
    except (IndexError, KeyError, ValueError, TypeError) as e:
        print(json.dumps({"ok": False, "fehler": "Aufruf: " + str(e)}))
        return 2
    if urlsplit(url).scheme not in ("http", "https") or not urlsplit(url).hostname:
        print(json.dumps({"ok": False, "fehler": "nur http(s)-Adressen"}))
        return 2
    os.makedirs(ordner, exist_ok=True)

    antworten, konsole = [], []
    gesamt = [0]
    ausloeser = {}

    def merken(ev):
        try:
            ini = ev.get("initiator") or {}
            u = ini.get("url") or ""
            if not u:
                frames = ((ini.get("stack") or {}).get("callFrames") or [])
                if frames:
                    u = frames[0].get("url") or ""
            ausloeser.setdefault(ev["request"]["url"], {"typ": str(ini.get("type", "")), "url": u[:500]})
        except Exception:
            pass

    def weiche(route, request):
        u = urlsplit(request.url)
        if u.scheme in ("data", "blob", "about"):
            return route.continue_()
        host = (u.hostname or "").lower()
        if u.scheme not in ("http", "https") or privat(host):
            return route.abort("blockedbyclient")
        # Seiten (auch iframes) und alles außer GET lässt der Browser selbst laden – Weiterleitungen bleiben so echt
        if request.method != "GET" or request.resource_type == "document":
            return route.continue_()
        try:
            resp = route.fetch(timeout=20000)
        except Exception as e:  # noqa: BLE001
            try:
                return route.abort("failed")
            finally:
                antworten.append({"url": request.url[:2000], "end_url": "", "status": 0, "typ": "", "art": request.resource_type, "bytes": 0, "datei": None, "fehler": str(e)[:120]})
        typ = (resp.headers.get("content-type") or "").split(";")[0].strip().lower()
        e = {"url": request.url[:2000], "end_url": resp.url[:2000], "status": resp.status, "typ": typ, "art": request.resource_type, "bytes": 0, "datei": None}
        if resp.status == 200 and typ not in ("text/html", "application/xhtml+xml"):
            try:
                body = resp.body()
                e["bytes"] = len(body)
                if len(body) <= max_bytes and len(antworten) < 3000 and gesamt[0] + len(body) <= 400 * 1024 * 1024:
                    pfad = os.path.join(ordner, f"{len(antworten)}.bin")
                    with open(pfad, "wb") as f:
                        f.write(body)
                    e["datei"] = pfad
                    gesamt[0] += len(body)
                else:
                    e["zu_gross"] = True
            except Exception as ex:  # noqa: BLE001
                e["fehler"] = str(ex)[:120]
        antworten.append(e)
        return route.fulfill(response=resp)

    end_url, seitenhoehe = url, 0
    try:
        with sync_playwright() as p:
            browser = p.chromium.launch(headless=True, args=["--disable-dev-shm-usage"])
            ctx = browser.new_context(viewport={"width": breite, "height": hoehe}, locale="de-DE", user_agent=UA, device_scale_factor=1)
            ctx.route("**/*", weiche)
            pg = ctx.new_page()
            try:
                cdp = ctx.new_cdp_session(pg)
                cdp.send("Network.enable")
                cdp.on("Network.requestWillBeSent", merken)
            except Exception:
                pass  # ohne CDP fehlt nur der Auslöser
            pg.on("console", lambda m: konsole.append(m.text[:200]) if m.type == "error" and len(konsole) < 10 else None)
            try:
                antwort = pg.goto(url, wait_until="networkidle", timeout=max(5000, (sekunden - 20) * 1000))
            except PwTimeout:
                antwort = None
                konsole.append("networkidle nicht erreicht, weiter nach Wartezeit")
            if antwort is not None and antwort.status >= 400:
                browser.close()
                print(json.dumps({"ok": False, "fehler": f"Seite antwortet im Browser mit HTTP {antwort.status}"}))
                return 1
            end_url = pg.url
            try:
                pg.evaluate("() => document.fonts ? document.fonts.ready : null")
            except Exception:
                pass
            # Durchscrollen, damit Lazy-Loading und Scroll-Effekte ihre Dateien anfordern
            y, schritte = 0, 0
            h = int(pg.evaluate("Math.max(document.documentElement.scrollHeight, document.body ? document.body.scrollHeight : 0)"))
            while y < h and schritte < 120 and time.time() - t0 < sekunden - 8:
                y += int(hoehe * 0.8)
                pg.evaluate("y => window.scrollTo(0, y)", y)
                pg.wait_for_timeout(220)
                h = int(pg.evaluate("Math.max(document.documentElement.scrollHeight, document.body ? document.body.scrollHeight : 0)"))
                schritte += 1
            seitenhoehe = h
            pg.wait_for_timeout(1200)
            try:
                pg.wait_for_load_state("networkidle", timeout=4000)
            except PwTimeout:
                pass
            pg.evaluate("window.scrollTo(0, 0)")
            pg.wait_for_timeout(300)
            browser.close()
    except Exception as e:  # noqa: BLE001
        print(json.dumps({"ok": False, "fehler": type(e).__name__ + ": " + str(e)[:300], "antworten": antworten}, ensure_ascii=False))
        return 1

    for a in antworten:
        a["ausloeser"] = ausloeser.get(a["url"])
    print(json.dumps({"ok": True, "end_url": end_url, "antworten": antworten, "seitenhoehe": seitenhoehe, "konsole": konsole, "dauer": round(time.time() - t0, 1)}, ensure_ascii=False))
    return 0


if __name__ == "__main__":
    sys.exit(main())
