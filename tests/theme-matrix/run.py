#!/usr/bin/env python3
"""Activate pinned themes only in the dedicated WordPress Compose project."""
from pathlib import Path
import argparse
import json
import os
import subprocess

p = argparse.ArgumentParser()
p.add_argument("environment", type=Path)
p.add_argument("page")
p.add_argument("version")
p.add_argument("report", type=Path)
p.add_argument("--only")
p.add_argument("--manifest", type=Path, help="Run exactly the themes in a supplied lockfile.")
p.add_argument("--wp-version", default="7.1.5", help="Expected WordPress core version.")
p.add_argument("--red", action="store_true")
a = p.parse_args()
here = Path(__file__).resolve().parent
compose = ["docker", "compose", "-f", str(here / "compose.yaml"), "--env-file", str(a.environment.resolve())]
if a.red and (a.only != "signify" or a.version != "1.4.2"):
    p.error("--red requires --only signify on version 1.4.2")
with open(a.manifest or (here / "themes.lock.json")) as f:
    themes = json.load(f)
if not a.manifest:
    themes.append({"slug":"er-no-theme","version":"1.0.0"})
if a.only:
    themes = [x for x in themes if x["slug"] == a.only]
if not themes:
    p.error("No matching themes")
origin = "http://127.0.0.1:" + os.environ.get("ER_LAB_PORT", "19743")
bad = False
with a.report.open("x") as output:
    for theme in themes:
        slug = theme["slug"]
        try:
            # One shell reduces Docker launches; arguments are pinned manifest entries.
            cli = subprocess.run(compose + ["run", "--rm", "--no-deps", "--entrypoint", "sh", "cli", "-ec",
                'wp --allow-root theme activate "$1"; wp --allow-root theme get "$1" --field=version; wp --allow-root plugin get exchange-rates --field=version; wp --allow-root core version', "theme-check", slug],
                capture_output=True, text=True, timeout=75, check=True)
            if cli.stdout.splitlines()[-3:] != [theme["version"], a.version, a.wp_version]:
                raise ValueError("unexpected installed version: " + cli.stdout)
            child = subprocess.run(["node", str(here / "check.cjs"), origin, a.page, slug, a.version, "red" if a.red else "green"],
                capture_output=True, text=True, timeout=150)
            result = json.loads(child.stdout)
            ok = child.returncode == 0
            result.update(theme_version=theme["version"], pass_=ok)
        except (ValueError, subprocess.SubprocessError) as e:
            result = {"theme":slug,"pass_":False,"error":str(e),"diagnostic":getattr(e,"stderr","")}
            ok = False
        output.write(json.dumps(result) + "\n")
        output.flush()
        print(slug, "PASS" if ok else "FAIL", flush=True)
        bad |= not ok
raise SystemExit(int(bad))
