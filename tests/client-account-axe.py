#!/usr/bin/env python3
"""Open client Account settings, Ask us, and admin Client requests; run axe; save screenshots."""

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


def prep_client(page):
    page.evaluate(
        """() => {
          try {
            localStorage.setItem('tylilo-client-sidebar', 'expanded');
            document.documentElement.setAttribute('data-nav-state', 'expanded');
            document.documentElement.classList.add('nav-anim');
          } catch (e) {}
        }"""
    )


def prep_admin(page):
    page.evaluate(
        """() => {
          try {
            localStorage.setItem('tylilo-admin-sidebar', 'expanded');
            document.documentElement.setAttribute('data-nav-state', 'expanded');
            document.documentElement.classList.add('nav-anim');
          } catch (e) {}
        }"""
    )


def run() -> dict:
    with sync_playwright() as playwright:
        browser = playwright.chromium.launch(
            executable_path="/usr/bin/google-chrome",
            args=["--no-sandbox", "--disable-dev-shm-usage"],
        )
        results = {"violations": []}

        context = browser.new_context(viewport={"width": 1280, "height": 900})
        context.add_cookies(
            [{"name": "tylilo_client", "value": client_cookie, "url": base, "httpOnly": True, "sameSite": "Lax"}]
        )
        page = context.new_page()
        page.goto(base + "/client/account.php", wait_until="domcontentloaded", timeout=30000)
        page.wait_for_selector("[data-app-nav-panel]", timeout=15000)
        prep_client(page)
        page.wait_for_timeout(200)
        page.screenshot(path=str(shot_dir / "account-settings-desktop.png"), full_page=True)
        results["settings_desktop"] = axe_violations(page)

        page.set_viewport_size({"width": 390, "height": 844})
        page.goto(base + "/client/account.php", wait_until="domcontentloaded", timeout=30000)
        page.wait_for_selector("#client-menu-toggle", timeout=15000)
        page.wait_for_timeout(200)
        page.screenshot(path=str(shot_dir / "account-settings-mobile.png"), full_page=True)
        results["settings_mobile"] = axe_violations(page)

        page.set_viewport_size({"width": 1280, "height": 900})
        page.goto(base + "/client/request.php", wait_until="domcontentloaded", timeout=30000)
        page.wait_for_selector("[data-app-nav-panel]", timeout=15000)
        prep_client(page)
        page.wait_for_timeout(200)
        page.screenshot(path=str(shot_dir / "account-request-desktop.png"), full_page=True)
        results["request_desktop"] = axe_violations(page)

        page.set_viewport_size({"width": 390, "height": 844})
        page.goto(base + "/client/request.php", wait_until="domcontentloaded", timeout=30000)
        page.wait_for_selector("#client-menu-toggle", timeout=15000)
        page.wait_for_timeout(200)
        page.screenshot(path=str(shot_dir / "account-request-mobile.png"), full_page=True)
        results["request_mobile"] = axe_violations(page)
        context.close()

        context = browser.new_context(
            viewport={"width": 1280, "height": 900},
            http_credentials={"username": basic_user, "password": basic_password},
        )
        context.add_cookies(
            [{"name": "tylilo", "value": admin_cookie, "url": base, "httpOnly": True, "sameSite": "Lax"}]
        )
        page = context.new_page()
        page.goto(base + "/admin/client-requests.php", wait_until="domcontentloaded", timeout=30000)
        page.wait_for_selector("[data-app-nav-panel]", timeout=15000)
        prep_admin(page)
        page.wait_for_timeout(200)
        page.screenshot(path=str(shot_dir / "account-admin-list-desktop.png"), full_page=True)
        results["admin_list_desktop"] = axe_violations(page)

        page.set_viewport_size({"width": 390, "height": 844})
        page.goto(base + "/admin/client-requests.php", wait_until="domcontentloaded", timeout=30000)
        page.wait_for_timeout(200)
        page.screenshot(path=str(shot_dir / "account-admin-list-mobile.png"), full_page=True)
        results["admin_list_mobile"] = axe_violations(page)

        browser.close()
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
