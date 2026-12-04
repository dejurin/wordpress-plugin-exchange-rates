#!/usr/bin/env python3
"""Prepare the local WordPress core and pinned themes; never mutate a live site."""
from concurrent.futures import ThreadPoolExecutor
from hashlib import sha256
import json
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tarfile
from zipfile import ZipFile

here = Path(__file__).resolve().parent
lab = Path(sys.argv[1]).resolve()
lab.mkdir(parents=True, exist_ok=True)

def fetch(url, path, digest):
    if not path.exists():
        partial = path.with_suffix(path.suffix + '.part')
        subprocess.run(['curl', '-fsSL', '--max-time', '60', '--retry', '1', url, '-o', str(partial)], check=True)
        if sha256(partial.read_bytes()).hexdigest() != digest:
            raise ValueError('Download checksum mismatch: ' + url)
        partial.rename(path)
    if sha256(path.read_bytes()).hexdigest() != digest:
        raise ValueError('Cached file checksum mismatch: ' + url)

core = lab / 'wordpress-7.1.5.tar.gz'
fetch('https://wordpress.org/wordpress-7.1.5.tar.gz', core, '053857d980eaee8702c617c685948becb9be2523ba0dcbc98e4dbb2300367c79')
with tarfile.open(core) as t:
    t.extractall(lab, filter='data')
wp = lab / 'wordpress'
shutil.copy2(here / 'wp-config.php', wp / 'wp-config.php')
(wp / 'wp-content/plugins/exchange-rates').mkdir(exist_ok=True)
(wp / 'wp-content/uploads').mkdir(exist_ok=True)
mu = wp / 'wp-content/mu-plugins'
mu.mkdir(exist_ok=True)
for name in ['er-theme-lab.php', 'er-http-fixture.php']:
    (mu / name).touch()
themes = wp / 'wp-content/themes'
shutil.copytree(here / 'no-theme', themes / 'er-no-theme', dirs_exist_ok=True)

def install(row):
    slug, version = row['slug'], row['version']
    path = lab / (slug + '.zip')
    fetch(row['url'], path, row['sha256'])
    with ZipFile(path) as z:
        for i in z.infolist():
            p = Path(i.filename)
            if p.is_absolute() or '..' in p.parts or not p.parts or p.parts[0] != slug or (i.external_attr >> 16) & 0o170000 == 0o120000:
                raise ValueError('Unexpected ZIP path: ' + i.filename)
        css = z.read(slug + '/style.css').decode('utf8', errors='replace')
        m = re.search(r'^[ \t/*#@]*Version:[ \t]*(\S+)', css, re.M | re.I)
        if not m or m[1] != version:
            raise ValueError('Unexpected version: ' + slug)
        z.extractall(themes)

locks = ['themes.lock.json']
if {'--extended', '--top100'} & set(sys.argv[2:]):
    locks.extend(['themes-extended.lock.json', 'themes-extended-dependencies.lock.json'])
if '--top100' in sys.argv[2:]:
    locks.extend(['themes-to-100.lock.json', 'themes-to-100-dependencies.lock.json'])
rows = [entry for lock in locks for entry in json.loads((here / lock).read_text())]
unique = {entry['slug']:entry for entry in rows}
for entry in rows:
    if any(entry[k] != unique[entry['slug']][k] for k in ('version', 'sha256', 'url')):
        raise ValueError('Conflicting pins between lockfiles: ' + entry['slug'])
with ThreadPoolExecutor(max_workers=5) as pool:
    list(pool.map(install, unique.values()))
print(f'Prepared WordPress 7.1.5, {len(unique)} official themes including dependencies, and the no-theme-CSS control.')
