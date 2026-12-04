#!/usr/bin/env python3
"""Open the owner capture dialog and run axe-core. Prints JSON to stdout."""

from __future__ import annotations

import json
import sys
from pathlib import Path

from playwright.sync_api import sync_playwright

base = sys.argv[1].rstrip("/")
cookie = sys.argv[2]
axe_path = Path(sys.argv[3])
shot_dir = Path(sys.argv[4]) if len(sys.argv) > 4 else None
axe_source = axe_path.read_text(encoding="utf-8")


def run() -> dict:
    with sync_playwright() as playwright:
        browser = playwright.chromium.launch(
            executable_path="/usr/bin/google-chrome",
            args=["--no-sandbox", "--disable-dev-shm-usage"],
        )
        context = browser.new_context(viewport={"width": 1280, "height": 800})
        context.add_cookies(
            [
                {
                    "name": "tylilo",
                    "value": cookie,
                    "url": base,
                    "httpOnly": True,
                    "sameSite": "Lax",
                }
            ]
        )
        page = context.new_page()
        page.goto(base + "/", wait_until="domcontentloaded", timeout=30000)
        page.wait_for_selector("[data-roadmap-capture-open]", timeout=15000)
        launcher = page.locator("[data-roadmap-capture-open]")
        launcher.wait_for(state="visible")
        if shot_dir is not None:
            shot_dir.mkdir(parents=True, exist_ok=True)
            page.screenshot(path=str(shot_dir / "capture-home-closed.png"), full_page=True)
        launcher.click()
        page.wait_for_selector("#roadmap-capture-dialog[open]")
        page.wait_for_timeout(200)
        if shot_dir is not None:
            page.screenshot(path=str(shot_dir / "capture-home-open.png"), full_page=True)
            page.screenshot(path=str(shot_dir / "capture-options-open.png"), full_page=False)
        page.add_script_tag(url=base + "/__axe.js")
        results = page.evaluate(
            """async () => {
              const out = await axe.run(document, { resultTypes: ["violations"] });
              return {
                violations: (out.violations || []).map((v) => ({
                  id: v.id,
                  impact: v.impact,
                  help: v.help,
                  nodes: (v.nodes || []).map((n) => n.target),
                })),
              };
            }"""
        )
        page.keyboard.press("Escape")
        page.wait_for_function("() => !document.getElementById('roadmap-capture-dialog').open")
        results["escape_closed"] = True
        results["focus_after_escape"] = page.evaluate(
            "() => document.activeElement && document.activeElement.getAttribute('data-roadmap-capture-open') !== null"
        )
        # Mobile viewport
        page.set_viewport_size({"width": 390, "height": 844})
        page.goto(base + "/inquiry", wait_until="domcontentloaded", timeout=30000)
        page.locator("[data-roadmap-capture-open]").click()
        page.wait_for_selector("#roadmap-capture-dialog[open]")
        if shot_dir is not None:
            page.screenshot(path=str(shot_dir / "capture-inquiry-mobile.png"), full_page=True)
        page.add_script_tag(url=base + "/__axe.js")
        mobile = page.evaluate(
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
        results["mobile_violations"] = mobile
        browser.close()
        return results


if __name__ == "__main__":
    json.dump(run(), sys.stdout)
    sys.stdout.write("\n")
