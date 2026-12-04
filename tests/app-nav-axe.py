#!/usr/bin/env python3
"""Open admin and client menus at desktop and mobile widths; run axe; save screenshots."""

from __future__ import annotations

import json
import sys
from pathlib import Path

from playwright.sync_api import sync_playwright

base = sys.argv[1].rstrip("/")
admin_cookie = sys.argv[2]
client_cookie = sys.argv[3]
axe_path = Path(sys.argv[4])
shot_dir = Path(sys.argv[5])
shot_dir.mkdir(parents=True, exist_ok=True)

# typilo typo typilo
basic_user = "ryan"
basic_password = "preview-test"


def axe_violations(page):
    page.add_script_tag(url=base + "/__axe.js")
    return page.evaluate(
        """async () => {
          const out = await axe.run(document, { resultTypes: ["violations"] });
          return (out.violations || []).map((v) => ({
            id: v.id,
            impact: v.impact,
            help: v.help,
            nodes: (v.nodes || []).map((n) => n.target),
          }));
        }"""
    )


def run() -> dict:
    with sync_playwright() as playwright:
        browser = playwright.chromium.launch(
            executable_path="/usr/bin/google-chrome",
            args=["--no-sandbox", "--disable-dev-shm-usage"],
        )
        context = browser.new_context(
            viewport={"width": 1280, "height": 800},
            http_credentials={"username": basic_user, "password": basic_password},
        )
        context.add_cookies([{"name": "tylilo", "value": admin_cookie, "url": base, "httpOnly": True, "sameSite": "Lax"}])
        page = context.new_page()
        results = {"violations": []}

        page.goto(base + "/admin/", wait_until="domcontentloaded", timeout=30000)
        page.wait_for_selector("[data-app-nav-panel]", timeout=15000)
        page.evaluate("() => { try { localStorage.setItem('tylilo-admin-sidebar', 'expanded'); document.documentElement.setAttribute('data-nav-state', 'expanded'); document.documentElement.classList.add('nav-anim'); } catch (e) {} }")
        page.wait_for_timeout(200)
        page.screenshot(path=str(shot_dir / "menus-admin-expanded.png"), full_page=False)
        results["admin_expanded"] = axe_violations(page)

        page.locator("[data-app-nav-collapse]").click()
        page.wait_for_function("() => document.documentElement.getAttribute('data-nav-state') === 'collapsed'")
        page.wait_for_timeout(200)
        page.screenshot(path=str(shot_dir / "menus-admin-collapsed.png"), full_page=False)
        results["admin_collapsed"] = axe_violations(page)

        context.close()
        context = browser.new_context(viewport={"width": 1280, "height": 800})
        page = context.new_page()
        context.add_cookies([{"name": "tylilo_client", "value": client_cookie, "url": base, "httpOnly": True, "sameSite": "Lax"}])
        page.goto(base + "/client/", wait_until="domcontentloaded", timeout=30000)
        page.wait_for_selector("[data-app-nav-panel]", timeout=15000)
        page.evaluate("() => { try { localStorage.setItem('tylilo-client-sidebar', 'expanded'); document.documentElement.setAttribute('data-nav-state', 'expanded'); document.documentElement.classList.add('nav-anim'); } catch (e) {} }")
        page.wait_for_timeout(200)
        page.screenshot(path=str(shot_dir / "menus-client-expanded.png"), full_page=False)
        results["client_expanded"] = axe_violations(page)

        page.locator("[data-app-nav-collapse]").click()
        page.wait_for_function("() => document.documentElement.getAttribute('data-nav-state') === 'collapsed'")
        page.wait_for_timeout(200)
        page.screenshot(path=str(shot_dir / "menus-client-collapsed.png"), full_page=False)
        results["client_collapsed"] = axe_violations(page)

        page.set_viewport_size({"width": 390, "height": 844})
        page.evaluate("() => { try { localStorage.setItem('tylilo-client-sidebar', 'expanded'); document.documentElement.setAttribute('data-nav-state', 'expanded'); } catch (e) {} }")
        page.goto(base + "/client/", wait_until="domcontentloaded", timeout=30000)
        page.wait_for_selector("#client-menu-toggle", timeout=15000)
        page.wait_for_timeout(200)
        page.screenshot(path=str(shot_dir / "menus-client-mobile-closed.png"), full_page=False)
        results["client_mobile_closed"] = axe_violations(page)

        page.locator("#client-menu-toggle").click()
        page.wait_for_selector("#client-menu-panel.is-open", timeout=5000)
        page.wait_for_timeout(200)
        page.screenshot(path=str(shot_dir / "menus-client-mobile-open.png"), full_page=False)
        results["client_mobile_open"] = axe_violations(page)

        page.keyboard.press("Escape")
        page.wait_for_function("() => document.getElementById('client-menu-toggle').getAttribute('aria-expanded') === 'false'")
        results["escape_closed"] = True
        results["focus_after_escape"] = page.evaluate(
            "() => document.activeElement && document.activeElement.id === 'client-menu-toggle'"
        )

        browser.close()
        # Flatten violations
        all_v = []
        for key, val in list(results.items()):
            if isinstance(val, list):
                for v in val:
                    all_v.append({"page": key, **v})
        results["violations"] = all_v
        return results


if __name__ == "__main__":
    json.dump(run(), sys.stdout)
    sys.stdout.write("\n")
