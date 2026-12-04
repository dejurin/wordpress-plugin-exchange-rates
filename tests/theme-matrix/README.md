# Exchange Rates 1.4.3 theme compatibility stand

This stand is local only. It renders a real plugin shortcode in a WordPress page and a native table widget in a 270 px container. The narrow container is intentional: some block and classic themes do not register a sidebar. The no-theme control still runs on real WordPress, with a minimal theme that loads no theme stylesheet. Real provider requests are blocked and the fixture returns two deterministic rate snapshots.

The [first](https://wordpress.org/themes/browse/popular/) [two pages](https://wordpress.org/themes/browse/popular/page/2/) of the Popular directory supplied 24 themes on 2026-12-04. The installed versions and official archive SHA-256 values are locked, plus Signify 2.5.1. Signify also runs with the exact global rule observed on the affected site, so future theme updates cannot remove the failing control. No theme ZIP is committed.

## Run locally

Requirements: Docker Compose v2, Python 3.12+, Node and the existing Playwright dependencies and browser binaries from `tests/browser`. Prepare assets before starting an isolated WordPress, and never point this at an existing site's volume or database.

1. Run `python3 tests/theme-matrix/prepare.py "$PWD/dist/theme-lab"`. Unpack the **official 1.4.2 ZIP** and the new release ZIP outside the checkout source tree, in separate folders. Keep their SHA-256 values.
2. Create a private env file under `dist/theme-lab/` with `ER_CORE` (absolute path to the prepared `wordpress/`), `ER_PACKAGE` (absolute path to the selected ZIP's unpacked `exchange-rates/`), `ER_DB_PASSWORD` (random and disposable), and `ER_LAB_SUBNET` (free private Docker subnet). Optional `ER_LAB_PORT` defaults to 19743. Both core and plugin mounts are read-only. The front end binds to loopback only. The lab gives WordPress a small writable uploads tmpfs for local theme assets. Inspiro uses the native WordPress filesystem API for its font cache; the standalone config provides standard file modes without opening network access or patching theme files.
3. Start the two services with `docker compose --env-file <env> -f tests/theme-matrix/compose.yaml up -d --wait db wordpress`. Use the matching Compose CLI service `run --rm --no-deps cli wp --allow-root …` to install core, activate the plugin, and create a published page containing `[er_theme_matrix]`. Use the bound loopback URL in `wp core install`; do not reuse other database volumes.
4. Run `python3 tests/theme-matrix/run.py <env> <page_id> 1.4.2 <red.jsonl> --only signify --red`. This command succeeds only if it **observes** the baseline failure. The same assertion set in green mode would reject the collapsed widths.
5. Set `ER_PACKAGE` in a second env file to the final ZIP's unpacked directory; recreate only the lab's WordPress service with `up -d --no-deps --force-recreate wordpress`. Run `python3 tests/theme-matrix/run.py <candidate-env> <page_id> 1.4.3 <matrix.jsonl>`. Each row verifies the actual active theme, installed plugin version and WordPress core. The default engines are Chromium and WebKit. `ER_ENGINES` can choose any subset of `chromium,webkit,firefox`.

The gate checks nonzero cell geometry, no overlap or numeric text escaping its cell, reachability of the last column (including RTL), no document-level horizontal overflow and recalculation after editing the base amount. Test viewport widths are 390 and 1280 px. A browser-launch or fixture failure is not a plugin pass. The report is written incrementally to a new path and the command exits nonzero if any theme fails. Stop only this stand with the same Compose file and env using `stop` if no longer needed; do not remove unrelated containers, networks or volumes.

## Extended matrix

The next 50 entries in WordPress.org Popular are pinned in `themes-extended.lock.json`. The extra parent dependencies are pinned separately and are not counted as test scenarios. For a replay, use `prepare.py <lab> --extended`, then add `--manifest tests/theme-matrix/themes-extended.lock.json` to the candidate run command. `prepare-extension.py` captures a new directory snapshot; it is not necessary for replaying the pinned list. Generate the cumulative report with `report-extension.py <lab> <report.md>`.

When a theme inserts its own scroll wrapper, the checker finds the actual scroll host and checks the last column within all clipping ancestors. If the strict document-overflow gate fails, run the affected case with `ER_THEME_PAGE_CONTROL=1` to compare the same page temporarily without both plugin tables. The control accepts only identical document widths; preserve the original failure and the qualified retest separately.

## 100-theme acceptance

The next 25 unique Popular themes (snapshot ranks 75–99) are pinned in
`themes-to-100.lock.json`. With Signify, this makes 100 real themes; the
no-CSS control is separate. Run `prepare.py <lab> --top100` and use the
same candidate command with `--manifest tests/theme-matrix/themes-to-100.lock.json`.
Parent themes are pinned, not counted separately, unless tested as a theme
in their own right. Shared pins must match in version, URL and SHA-256.

For screenshot evidence, activate the named theme on the disposable stand
and run `node tests/theme-matrix/screenshot.cjs <loopback-origin> <page-id> <slug> <plugin-version> chromium 390 ltr <existing-output-directory> article`.
Use `overflow` for the with/without-widget page comparison and `nested`
for the Customify scroll control. The screenshots show the actual browser
viewport; the JSON output also preserves measured geometry.
