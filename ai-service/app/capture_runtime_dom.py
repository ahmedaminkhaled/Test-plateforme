"""Capture sanitized public DOM snapshots for the selected application under test."""

import argparse
import os
import re
from pathlib import Path
from urllib.parse import urljoin, urlparse

from selenium import webdriver
from selenium.webdriver.chrome.options import Options
from selenium.webdriver.support.ui import WebDriverWait

BASE_DIR = Path(__file__).resolve().parent.parent.parent
OUTPUT_DIR = BASE_DIR / "data" / "knowledge_base" / "runtime_dom"


def configured_paths(cli_paths: list[str]) -> list[str]:
    if cli_paths:
        return cli_paths
    configured = [part.strip() for part in os.getenv("CAPTURE_PATHS", "").split(",") if part.strip()]
    return configured or ["/", "/cart.html", "/prod.html?idp_=11"]


def safe_filename(path: str, index: int) -> str:
    label = re.sub(r"[^a-z0-9]+", "_", path.lower()).strip("_") or "home"
    return f"{index:02d}_{label}.md"


def capture(base_url: str, paths: list[str]) -> int:
    options = Options()
    options.add_argument("--headless=new")
    options.add_argument("--no-sandbox")
    options.add_argument("--disable-dev-shm-usage")
    options.add_argument("--window-size=1440,1000")
    OUTPUT_DIR.mkdir(parents=True, exist_ok=True)

    browser = webdriver.Chrome(options=options)
    try:
        for index, path in enumerate(paths, start=1):
            url = urljoin(base_url.rstrip("/") + "/", path.lstrip("/"))
            browser.get(url)
            WebDriverWait(browser, 15).until(lambda current: current.execute_script("return document.readyState") == "complete")
            browser.execute_script("return new Promise(resolve => setTimeout(resolve, 800));")

            snapshot = browser.execute_script("""
                const clean = document.documentElement.cloneNode(true);
                clean.querySelectorAll('script, style, noscript').forEach(node => node.remove());
                clean.querySelectorAll('input').forEach(node => {
                  node.removeAttribute('value');
                  if (node.type === 'password' || node.type === 'hidden') node.remove();
                });
                clean.querySelectorAll('textarea').forEach(node => node.textContent = '');
                return clean.outerHTML;
            """)
            controls = browser.execute_script("""
                return [...document.querySelectorAll('a, button, input, select, textarea')]
                  .filter(node => node.offsetParent !== null)
                  .map(node => ({
                    tag: node.tagName.toLowerCase(),
                    id: node.id || '',
                    name: node.name || '',
                    type: node.type || '',
                    text: (node.innerText || node.value || node.getAttribute('aria-label') || '').trim().replace(/\\s+/g, ' ').slice(0, 100),
                    href: node.getAttribute('href') || ''
                  }));
            """)
            rows = []
            for control in controls:
                selector = f"#{control['id']}" if control["id"] else control["tag"]
                if control["name"]:
                    selector += f"[name='{control['name']}']"
                rows.append(f"| {control['tag']} | `{selector}` | {control['type'] or '—'} | {control['text'] or control['href'] or '—'} |")

            output = OUTPUT_DIR / safe_filename(path, index)
            output.write_text(
                "# Runtime DOM snapshot\n\n"
                "> Captured from a public page. Use only for selector/navigation evidence; do not infer business requirements.\n\n"
                f"- URL: {browser.current_url}\n"
                f"- Title: {browser.title}\n\n"
                "## Interactive selector map\n\n"
                "| Tag | Selector | Type | Visible text / target |\n"
                "| --- | --- | --- | --- |\n"
                + "\n".join(rows)
                + "\n\n## Sanitized rendered HTML\n\n```html\n"
                + snapshot
                + "\n```\n",
                encoding="utf-8",
            )
            print(f"[+] Saved {output}")
    finally:
        browser.quit()
    return len(paths)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--path", action="append", default=[], help="Public path to capture; repeat for multiple paths.")
    args = parser.parse_args()
    target = os.getenv("BASE_URL", "").strip()
    parsed = urlparse(target)
    if parsed.scheme not in {"http", "https"} or not parsed.netloc:
        raise SystemExit("Set BASE_URL to an absolute public target URL before capture.")
    print(f"[+] Saved {capture(target, configured_paths(args.path))} sanitized runtime DOM snapshot(s).")
