#!/usr/bin/env python3
"""Skaldwerk-Sonde: Vergleich Original ↔ Kopie für das KI-Werkzeug vorschau_vergleichen (Stufe 2, 22.12.2026).

Lädt beide Seiten in Chromium (gleicher Viewport, gleiche Scrollposition), misst Kennzahlen, nimmt beide auf und
vergleicht die Pixel. Schreibt ein Vergleichsbild (links Original, rechts Kopie, abweichende Pixel rot) als JPEG.

Aufruf:  vergleich.py '<json>'
         {"original": "https://www.beispiel.de/", "kopie": "https://xxxx-xxxx-kennung.skaldwerk.site/index.html",
          "breite": 1366, "hoehe": 900, "scroll": 0, "ausgabe": "/pfad/vergleich.jpg", "sekunden": 60}
Ausgabe: {"ok": true, "original": {...}, "kopie": {...}, "pixel": {"abweichend_prozent", "bbox"}|"text", "dauer"}

Sicherheit: nur http(s); Anfragen an nicht öffentliche Adressen werden abgebrochen (der Kopie-Host ist erlaubt).
"""
import io
import ipaddress
import json
import socket
import sys
import time
from urllib.parse import urlsplit

from playwright.sync_api import TimeoutError as PwTimeout
from playwright.sync_api import sync_playwright

UA = "Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36"
UA_MOBIL = "Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1"
_privat_cache = {}

JS = """() => { const cs = getComputedStyle(document.body); const imgs = [...document.images];
  const bgs = [...document.querySelectorAll("*")].map(e => getComputedStyle(e).backgroundImage).filter(b => b && b !== "none");
  return {titel: document.title, schrift: cs.fontFamily, textfarbe: cs.color, hintergrund: cs.backgroundColor,
    bilder: imgs.length, bilder_geladen: imgs.filter(i => i.complete && i.naturalWidth > 0).length, hintergrundbilder: bgs.length,
    stylesheets: document.styleSheets.length, css_regeln: [...document.styleSheets].reduce((n, s) => { try { return n + s.cssRules.length } catch (e) { return n } }, 0),
    h1: ((document.querySelector("h1") || {}).textContent || "").trim().slice(0, 80),
    seitenhoehe: Math.max(document.documentElement.scrollHeight, document.body ? document.body.scrollHeight : 0), elemente: document.getElementsByTagName("*").length,
    fonts_geladen: [...document.fonts].filter(f => f.status === "loaded").length, fonts_fehler: [...document.fonts].filter(f => f.status === "error").length} }"""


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


def aufnehmen(browser, url: str, breite: int, hoehe: int, scroll: int, sekunden: int, erlaubt: str):
    mobil = breite < 600
    ctx = browser.new_context(viewport={"width": breite, "height": hoehe}, locale="de-DE", device_scale_factor=1,
                              is_mobile=mobil, has_touch=mobil, user_agent=UA_MOBIL if mobil else UA)
    konsole, fails, http = [], [], []

    def weiche(route, request):
        u = urlsplit(request.url)
        if u.scheme in ("data", "blob", "about"):
            return route.continue_()
        host = (u.hostname or "").lower()
        if u.scheme not in ("http", "https") or (host != erlaubt and privat(host)):
            return route.abort("blockedbyclient")
        return route.continue_()

    ctx.route("**/*", weiche)
    pg = ctx.new_page()
    pg.on("console", lambda m: konsole.append(m.text[:160]) if m.type == "error" and len(konsole) < 8 else None)
    pg.on("requestfailed", lambda r: fails.append(r.url[:140]) if len(fails) < 8 else None)
    pg.on("response", lambda r: http.append(f"{r.status} {r.url[:140]}") if r.status >= 400 and len(http) < 8 else None)
    try:
        pg.goto(url, wait_until="networkidle", timeout=max(5000, (sekunden - 10) * 1000))
    except PwTimeout:
        konsole.append("networkidle nicht erreicht, Aufnahme nach Wartezeit")
    try:
        pg.evaluate("() => document.fonts ? document.fonts.ready : null")
    except Exception:
        pass
    if scroll > 0:
        pg.evaluate("y => window.scrollTo(0, y)", scroll)
        pg.wait_for_timeout(1200)
    else:
        pg.wait_for_timeout(600)
    info = pg.evaluate(JS)
    info["konsole"], info["fehlgeschlagen"], info["http_fehler"] = konsole, fails, http
    bild = pg.screenshot(type="png")
    ctx.close()
    return info, bild


def main() -> int:
    t0 = time.time()
    try:
        a = json.loads(sys.argv[1])
        original, kopie, ausgabe = str(a["original"]), str(a["kopie"]), str(a["ausgabe"])
        breite = max(320, min(1920, int(a.get("breite", 1366))))
        hoehe = max(400, min(1600, int(a.get("hoehe", 900))))
        scroll = max(0, min(100000, int(a.get("scroll", 0))))
        sekunden = max(10, min(180, int(a.get("sekunden", 60))))
    except (IndexError, KeyError, ValueError, TypeError) as e:
        print(json.dumps({"ok": False, "fehler": "Aufruf: " + str(e)}))
        return 2
    for u in (original, kopie):
        if urlsplit(u).scheme not in ("http", "https") or not urlsplit(u).hostname:
            print(json.dumps({"ok": False, "fehler": "nur http(s)-Adressen: " + u[:80]}))
            return 2
    erlaubt = (urlsplit(kopie).hostname or "").lower()
    try:
        with sync_playwright() as p:
            browser = p.chromium.launch(headless=True, args=["--disable-dev-shm-usage"])
            je = max(10, sekunden // 2)
            o_info, o_bild = aufnehmen(browser, original, breite, hoehe, scroll, je, erlaubt)
            k_info, k_bild = aufnehmen(browser, kopie, breite, hoehe, scroll, je, erlaubt)
            browser.close()
    except Exception as e:  # noqa: BLE001
        print(json.dumps({"ok": False, "fehler": type(e).__name__ + ": " + str(e)[:300]}, ensure_ascii=False))
        return 1

    pixel = "kein Pixelvergleich"
    try:
        from PIL import Image, ImageChops, ImageDraw
        o = Image.open(io.BytesIO(o_bild)).convert("RGB")
        k = Image.open(io.BytesIO(k_bild)).convert("RGB")
        if o.size != k.size:
            pixel = f"Aufnahmen verschieden groß ({o.size[0]}×{o.size[1]} / {k.size[0]}×{k.size[1]})"
        else:
            maske = ImageChops.difference(o, k).convert("L").point(lambda v: 255 if v > 24 else 0)
            n = sum(1 for v in maske.getdata() if v)
            pixel = {"abweichend_prozent": round(100.0 * n / (o.size[0] * o.size[1]), 2), "bbox": maske.getbbox()}
            rot = Image.new("RGB", k.size, (220, 30, 30))
            k_markiert = Image.composite(Image.blend(k, rot, 0.55), k, maske)
        # Vergleichsbild: links Original, rechts Kopie (markiert), schmaler Trennstreifen
        kb = k_markiert if isinstance(pixel, dict) else k
        w = o.size[0] + 8 + kb.size[0]
        h = max(o.size[1], kb.size[1])
        bild = Image.new("RGB", (w, h), (255, 255, 255))
        bild.paste(o, (0, 0))
        ImageDraw.Draw(bild).rectangle([o.size[0], 0, o.size[0] + 7, h], fill=(40, 40, 40))
        bild.paste(kb, (o.size[0] + 8, 0))
        bild.save(ausgabe, "JPEG", quality=72)
    except Exception as e:  # noqa: BLE001
        pixel = "kein Pixelvergleich: " + str(e)[:120]
        try:
            with open(ausgabe, "wb") as f:
                f.write(k_bild)
        except Exception:
            pass

    print(json.dumps({"ok": True, "original": o_info, "kopie": k_info, "pixel": pixel, "breite": breite, "hoehe": hoehe, "scroll": scroll, "dauer": round(time.time() - t0, 1)}, ensure_ascii=False))
    return 0


if __name__ == "__main__":
    sys.exit(main())
