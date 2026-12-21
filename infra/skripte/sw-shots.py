#!/usr/bin/env python3
"""Skaldwerk-Screenshots: meldet sich über eine Einmal-URL an und fotografiert Editor-Seiten.
Aufruf: sw-shots.py <job.json> <zielordner>; job: {"anmelden": url, "basis": "https://x.skaldwerk.site",
"seiten": [{"name":..., "pfad":..., "dunkel":bool, "warte":ms, "klick": selector, "maske": [css, ...]}], "viewport": {"width","height"}}
maske: Elemente (z. B. Vorschau-URLs, Token) werden vor der Aufnahme unkenntlich gemacht.
schritte: [{"art":"klick|frameklick|tippen|taste|js", "sel":..., "text":..., "taste":..., "code":..., "warte":ms}] vor der Aufnahme."""
import json, sys, time
from playwright.sync_api import sync_playwright

def main():
    job = json.load(open(sys.argv[1])); ziel = sys.argv[2]
    vp = job.get("viewport") or {"width": 1440, "height": 900}
    ergebnis = []
    with sync_playwright() as p:
        browser = p.chromium.launch(headless=True, args=["--disable-dev-shm-usage"])
        ctx = browser.new_context(viewport=vp, locale="de-DE", device_scale_factor=1)
        page = ctx.new_page()
        r = page.goto(job["anmelden"], wait_until="networkidle", timeout=30000)
        print("anmeldung", r.status if r else None, page.url, flush=True)
        cookies = ctx.cookies()
        for s in job["seiten"]:
            konsole = []
            c = ctx
            if s.get("dunkel"):
                c = browser.new_context(viewport=vp, locale="de-DE", color_scheme="dark"); c.add_cookies(cookies)
            pg = c.new_page()
            pg.on("console", lambda m: konsole.append(m.type + ": " + m.text) if m.type in ("error", "warning") else None)
            pg.on("pageerror", lambda e: konsole.append("pageerror: " + str(e)))
            pg.on("requestfailed", lambda rq: konsole.append("fehlgeschlagen: " + rq.url[:160] + " " + str(rq.failure)))
            pg.on("response", lambda rs: konsole.append(f"http {rs.status}: " + rs.url[:160]) if rs.status >= 400 else None)
            try:
                r = pg.goto(job["basis"] + s["pfad"], wait_until="networkidle", timeout=30000)
                status = r.status if r else 0
                if s.get("klick"):
                    pg.click(s["klick"], timeout=5000); pg.wait_for_load_state("networkidle"); pg.wait_for_timeout(600)
                pg.wait_for_timeout(int(s.get("warte", 800)))
                for st in s.get("schritte", []):
                    art = st.get("art")
                    if art == "klick": pg.click(st["sel"], timeout=8000)
                    elif art == "frameklick":
                        fr = pg.frame_locator(st.get("frame", "iframe")).first
                        fr.locator(st["sel"]).first.click(timeout=8000)
                    elif art == "tippen": pg.fill(st["sel"], st["text"])
                    elif art == "taste": pg.keyboard.press(st["taste"])
                    elif art == "js": pg.evaluate(st["code"])
                    pg.wait_for_timeout(int(st.get("warte", 500)))
                for sel in s.get("maske", []):
                    pg.evaluate("(sel) => document.querySelectorAll(sel).forEach(e => { e.style.filter = 'blur(7px)'; e.style.userSelect = 'none'; })", sel)
                art = job.get("format", "png")
                datei = f"{ziel}/{s['name']}.{art}"
                pg.screenshot(path=datei, full_page=bool(s.get("ganz")), type=art, **({"quality": int(job.get("qualitaet", 85))} if art == "jpeg" else {}))
                ergebnis.append({"name": s["name"], "pfad": s["pfad"], "status": status, "titel": pg.title(), "konsole": konsole[:10]})
                print(s["name"], status, pg.title(), "| konsole:", len(konsole), flush=True)
            except Exception as e:
                ergebnis.append({"name": s["name"], "pfad": s["pfad"], "fehler": str(e)[:300]}); print(s["name"], "FEHLER", str(e)[:200], flush=True)
            pg.close()
            if c is not ctx: c.close()
        browser.close()
    json.dump(ergebnis, open(f"{ziel}/ergebnis.json", "w"), ensure_ascii=False, indent=1)

main()
