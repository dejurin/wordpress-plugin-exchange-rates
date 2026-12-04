#!/usr/bin/env python3
"""Capture the next 50 WordPress.org Popular themes, pin and unpack official archives."""
from concurrent.futures import ThreadPoolExecutor
from hashlib import sha256
from html.parser import HTMLParser
from pathlib import Path
from urllib.parse import urlencode, urlsplit
from zipfile import ZipFile
import json
import re
import subprocess
import sys

lab = Path(sys.argv[1]).resolve()
out = lab / "extended"
out.mkdir(parents=True, exist_ok=True)
themes = lab / "wordpress/wp-content/themes"
here = Path(__file__).resolve().parent
original = {r["slug"] for r in json.loads((here/"themes.lock.json").read_text())}

def get(url, target, limit=25):
    subprocess.run(["curl", "-fsSL", "--max-time", str(limit), "--retry", "1", url, "-o", str(target)], check=True)

class Catalog(HTMLParser):
    def __init__(self):
        super().__init__()
        self.slugs = []
    def handle_starttag(self, tag, attrs):
        values = dict(attrs)
        u = urlsplit(values.get("href", ""))
        parts = u.path.strip("/").split("/")
        if tag == "a" and u.netloc in ("", "wordpress.org") and len(parts) == 2 and parts[0] == "themes":
            slug = parts[1]
            if re.fullmatch(r"[a-z0-9-]+", slug) and slug not in {"upload","commercial","getting-started","browse","tags"} and slug not in self.slugs:
                self.slugs.append(slug)

selected = []
seen = set(original)
for page in range(3, 10):
    if len(selected) == 50: break
    target = out / f"popular-{page}.html"
    if not target.exists():
        get(f"https://wordpress.org/themes/browse/popular/page/{page}/", target)
    html = Catalog()
    html.feed(target.read_text())
    if len(html.slugs) != 12:
        raise ValueError(f"Unrecognized catalog page {page}: {html.slugs}")
    for offset, slug in enumerate(html.slugs, 1):
        if slug in seen: continue
        seen.add(slug)
        selected.append((12*(page-1)+offset, slug))
        if len(selected) == 50: break
assert len(selected) == 50

def archive(slug):
    meta = out / f"{slug}.metadata.json"
    if not meta.exists():
        get("https://api.wordpress.org/themes/info/1.2/?" + urlencode({"action":"theme_information","request[slug]":slug,"request[fields][versions]":"false"}), meta)
    data = json.loads(meta.read_text())
    version = data["version"]
    url = f"https://downloads.wordpress.org/theme/{slug}.{version}.zip"
    if data["slug"] != slug or data["download_link"] != url or not re.fullmatch(r"[0-9A-Za-z.-]+", version):
        raise ValueError(f"Unexpected theme archive metadata for {slug}")
    path = out / (slug + ".zip")
    if not path.exists():
        partial = path.with_suffix(".zip.part")
        get(url, partial, 35)
        partial.rename(path)
    with ZipFile(path) as z:
        for member in z.infolist():
            entry = Path(member.filename)
            if entry.is_absolute() or ".." in entry.parts or not entry.parts or entry.parts[0] != slug or ((member.external_attr >> 16) & 0o170000) == 0o120000:
                raise ValueError(f"Unexpected archive path for {slug}: {member.filename}")
        css = z.read(slug + "/style.css")[:8192].decode("utf-8", errors="replace")
        v = re.search(r"^[ \t/*#@]*Version:[ \t]*(\S+)", css, re.M|re.I)
        parent = re.search(r"^[ \t/*#@]*Template:[ \t]*([a-z0-9-]+)[ \t\r]*$", css, re.M|re.I)
        if not v or v[1] != version:
            raise ValueError(f"Theme file version mismatch for {slug}")
        z.extractall(themes)
    return {"slug":slug,"version":version,"sha256":sha256(path.read_bytes()).hexdigest(),"url":url,"parent":parent[1] if parent else None}

def one(rank_slug):
    rank,slug = rank_slug
    row = {"rank":rank, **archive(slug)}
    print(rank, slug, row["version"], flush=True)
    return row

with ThreadPoolExecutor(max_workers=6) as pool:
    pinned = list(pool.map(one, selected))
for parent in sorted({x["parent"] for x in pinned if x["parent"]} - {x["slug"] for x in pinned} - original):
    info = archive(parent)
    print("parent dependency", info["slug"], info["version"], flush=True)
    (out / f"parent-{parent}.json").write_text(json.dumps(info, indent=2) + "\n")
(here/"themes-extended.lock.json").write_text(json.dumps(pinned, indent=2) + "\n")
