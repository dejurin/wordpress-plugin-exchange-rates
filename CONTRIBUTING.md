# Development contract

This contract applies to all future repository and plugin development, including work by maintainers, contributors and automated agents. Changes must follow it. Any necessary exception must be explained in the pull request and accepted by the maintainer before merge.

## Language

- Use English for repository documentation, instructions, code comments, identifiers, diagnostics, test descriptions, commit messages, pull requests, maintainer-authored issues and release notes.
- Write the plugin's source UI strings in English and make them translatable through WordPress internationalization APIs using the literal `exchange-rates` text domain. Do not hardcode another language in PHP or JavaScript UI code.
- Preserve localization catalogs and translated content in their target languages. Keep placeholders, markup, context and plural forms correct; use locale-aware number and date formatting. English development does not mean disabling translations or forcing the site's locale to English.
- Preserve upstream licenses, third-party sources, historical commits and external data in their original form. Do not rewrite them just to satisfy the language rule. Test fixtures may contain non-English text when exercising localization or input handling.

## Scope and compatibility

- Develop the installable plugin only in `plugin/trunk/`. Keep development tooling, documentation, local WordPress and tests outside that directory. Do not add SVN `tags/`, another plugin source copy, WordPress core, database dumps, generated archives or secrets to Git.
- Inspect existing behavior and the affected code before editing. Describe the problem, intended behavior, compatibility risks and rollback. Keep changes small and avoid unrelated cleanup.
- Preserve the current namespace and PSR-4 structure. Keep `exchange-rates/Install.php` with its exact case, the `exchange-rates` slug and text domain, and existing public hooks, shortcode attributes, widget identifiers, option keys and stored data contracts. Changing an exposed contract requires a documented migration and compatibility tests.
- The current declared minimums are WordPress 5.6 and PHP 5.6. Use syntax and APIs available on those versions; native types must not raise the minimum implicitly. Use PHPDoc where newer type syntax is unavailable. A minimum-version change requires an explicit compatibility decision, matching metadata, documentation and CI updates.
- Keep the historical [1.3.2 baseline manifest](docs/baseline-1.3.2.json) immutable. Future plugin changes are expected to differ from it; never rewrite the manifest to hide differences.

### Backward compatibility at design time

- Before choosing or implementing a new approach, compare it with the latest public release and the current architecture. Identify what existing sites rely on and what would change, including affected rendering paths, asset loading and initialization, integrations, and saved content or data. Do not use an unreleased branch as the only baseline.
- Check the proposal against representative existing sites or faithful local fixtures before adopting it. Cover both the reported case and sites where the current release already behaves correctly. Include relevant themes, optimizers, browsers, and supported WordPress/PHP versions as appropriate; check saved widgets, shortcodes, blocks, settings, and upgrade behavior when affected. Do not change a live site to run this comparison.
- Record the baseline, affected contracts, expected differences, and remaining unknowns in the plan. If an approach breaks existing supported behavior or a material compatibility risk remains unverified, revise it or seek an explicit maintainer decision before adopting it. Repeat the relevant comparisons on the exact release artifact; a successful prototype is not release evidence.

## Production safety and regression prevention

The plugin is already in production, with approximately 800 active users reported by the maintainer. Protecting existing sites, saved content and settings takes precedence over implementation speed or cleanup. These requirements apply to fixes, refactoring and dependency changes as well as new features.

- Before changing behavior, identify affected public contracts and capture the existing supported behavior in tests. Every bug fix must include an automated regression test that demonstrates the defect before the fix and passes afterward, plus cases that protect adjacent valid behavior. When correcting an incorrect result, document the intended difference rather than preserving the defect as a compatibility requirement.
- Cover every behavior change with tests at the appropriate layer: focused tests for calculations, formatting and validation; isolated WordPress integration tests for settings, hooks, storage, HTTP and cron; and browser regression tests for changed interactive flows. Include failure paths and boundary cases, not only successful fixtures. Syntax checks and the existing smoke test alone are not sufficient regression coverage.
- Verify upgrades from the released plugin using representative existing options, widgets, shortcodes and cached rates in a disposable WordPress environment. Preserve user choices and content without requiring users to recreate widgets, resave settings or edit shortcodes. Keep fixtures synthetic or sanitized; never use production databases or credentials for these tests.
- Exercise affected behavior at the declared WordPress and PHP minimums and on representative current supported combinations. Include relevant locales, time zones, multiple widget or shortcode instances, denied permissions, unavailable providers and concurrent refreshes when the change affects those paths. Do not infer runtime compatibility from PHP syntax checks alone.
- Keep changes small and independently reviewable. Separate behavioral fixes from broad formatting, dependency upgrades and structural refactoring. Shared helpers must preserve existing callers' contracts, including defaults, accepted attributes and saved data.
- Prefer backward-compatible, additive storage changes. Any necessary migration must be repeatable, tested against existing data and accompanied by a verified recovery procedure. Check whether the previous plugin version can read the resulting data; a code revert alone is not a data rollback.
- Record regression, upgrade and compatibility results against the exact reviewed revision. Before a release is considered ready, validate the packaged ZIP on both a fresh installation and an upgrade from the released version, including rollback in the isolated environment. Missing, failing or unverified required checks block readiness; explicitly report coverage gaps and residual risks instead of claiming that regressions are impossible.

The [three-phase release acceptance contract](docs/acceptance/release-gates.md) is mandatory: accumulated regressions and native upgrade/rollback, strict existing-site visual compatibility, and an actual LocalWP check. Keep evidence tied to the reviewed artifact; unresolved required gates block readiness. Every release, including a hotfix, requires maintainer-reviewed before/after visual evidence from comparable existing-site scenarios. Verify that our widget is still present; a missing or replaced widget does not count as passing.

## WordPress conventions and maintainability

Use the [WordPress Coding Standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/) for new first-party PHP, JavaScript, CSS and HTML. Apply them to changed code without mass-formatting untouched imported files. Preserve existing class names, paths and public APIs where a mechanical naming change would break compatibility. The imported baseline is not certified as fully WPCS-compliant.

- Prefer WordPress hooks and core APIs for settings, options, metadata, HTTP, cron, caching, assets and translations. Do not introduce a parallel framework or a custom replacement without a concrete need.
- Keep functions and classes focused, names explicit and control flow readable. Share repeated business rules, validation and formatting when they have the same meaning. DRY does not justify a generic abstraction for unrelated behavior or a single speculative use case.
- Separate data retrieval, validation, calculation and rendering. Handle errors explicitly; do not suppress warnings or replace failures with plausible-looking results.
- Enqueue scripts and styles through WordPress with explicit dependencies and versions, and only on relevant pages. Preserve CSS scoping so plugin styles do not alter the editor, themes or other plugins.
- Keep activation and migration steps repeatable. Schedule cron events without duplicates and remove the plugin's scheduled work on deactivation. Do not delete user settings or content on deactivation; any uninstall data removal must be documented and intentional.
- Keep network and database work bounded. Use deliberate cache lifetimes and invalidation, avoid unnecessary autoloaded options, and account for concurrent updates. Do not add remote requests to every page render.
- Make UI changes keyboard accessible, with labels, visible focus and meaningful status/error feedback. Check the affected frontend, settings and widget screens, including translations and narrow layouts.

## Security boundaries

Follow the [WordPress security guidance](https://developer.wordpress.org/apis/security/). Treat request parameters, shortcode attributes, stored values and remote responses as untrusted.

- Validate expected types, ranges and allowed values at entry points. Unslash WordPress request input before appropriate sanitization. Reject invalid data instead of silently coercing it into a valid-looking value.
- Escape output at the point of use for its HTML, attribute, URL or JavaScript context. Use a deliberate `wp_kses()` allowlist when HTML is needed; use WordPress JSON encoding for structured data.
- Check capabilities with `current_user_can()` before privileged reads or writes. Protect state-changing browser requests against CSRF using the appropriate nonce checks. [Nonces do not grant permissions](https://developer.wordpress.org/apis/security/nonces/); `is_admin()` also does not establish authorization. REST routes need an explicit permission callback, and AJAX handlers need appropriate access checks.
- Prefer core storage APIs. When SQL is necessary, use `$wpdb->prepare()` for values and allowlist any dynamic identifiers or sort clauses; never interpolate untrusted SQL fragments. Keep APIs compatible with the declared WordPress minimum.
- Use the WordPress HTTP API with TLS verification enabled and bounded timeouts, redirects and response sizes. Validate status codes and response structure, and handle `WP_Error`. Constrain destinations; use safe HTTP APIs for configurable URLs and prevent access to private/internal targets.
- Do not expose secrets, credentials, personal data or raw remote payloads in logs, HTML, fixtures, CI output or public issues. Do not add tracking, remote executable code or undocumented external requests. Document external services and data sent to them, following the [Plugin Directory guidelines](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/).

## Exchange-rate data

- Preserve source identity, base/quote direction, nominal units, timestamps and freshness. Preserve buy/sell and deal distinctions whenever supplied. Document any conversion or normalization and test it with known inputs.
- Reject malformed, non-finite or invalid rates; guard division by zero and unknown currencies. Define calculation precision and round for display deliberately.
- Never silently invert a pair, substitute a source, fill a missing rate with zero or fabricate a successful update. If retaining previously valid data after a failed refresh, preserve its original timestamp and make stale/error status explicit.
- Keep synthetic rates confined to the isolated test environment. Fixture success does not prove that a live provider is reachable or correct.

## Dependencies and licensing

Keep GPLv2-or-later compatibility and all third-party notices. The shipped `plugin/trunk/vendor/` is part of the plugin; do not edit generated or vendored files as a routine fix. Dependency changes must be intentional, reproducible and reviewed for compatibility, security and licensing. Do not run `composer update` as a packaging step. See [release procedures](docs/release.md) for the imported dependency constraints.

## Validation and review

Use a focused branch and pull request. Explain the concrete behavior change, affected contracts, verification results, limitations and rollback. Update the relevant English documentation in the same change. Do not claim a check passed without running it against the reviewed revision.

For plugin or packaging changes, run:

```sh
python3 scripts/plugin.py check
python3 scripts/plugin.py lint
python3 scripts/plugin.py package
```

Run the [isolated WordPress smoke](docs/development.md#isolated-smoke-with-synthetic-rates) when runtime behavior or its environment changes. Add focused regression coverage for bugs and new behavior, especially rejected input, denied access, failed providers and existing saved settings. For UI changes, also verify the affected flow in a browser. Documentation-only changes need link, command and consistency review; they do not require new runtime tests.

The existing CI checks PHP syntax, formatting, payload and percentage regressions across its PHP matrix, packaging and one WordPress/PHP runtime combination, including manual-update cooldown and persistence integration tests and Chromium regressions for table amount isolation, settings label associations, administrative JavaScript interactions and the manual-update button. It does **not** currently run PHPCS/WPCS, a full security audit or every supported runtime version. Review applicable standards manually until dedicated tooling is added. Introduce such tooling in a scoped change with explicit legacy exclusions; do not mask failures with blanket suppressions. Passing CI is required before merge but does not establish full compatibility or authorize publication.

Use [WordPress internationalization guidance](https://developer.wordpress.org/plugins/internationalization/how-to-internationalize-your-plugin/) when changing strings. Preserve placeholder and markup parity, add translator context where needed, and avoid concatenated sentence fragments.

## Operations and release boundary

### One local development checkout

Use only the canonical Exchange Rates checkout at
`/Users/yy/dev/wordpress-plugin-exchange-rates`. Keep releases and feature work as
branches in that repository; switch branches in place. Do not create or
register duplicate Git clones or linked worktrees for new tasks unless the
maintainer explicitly authorizes an exception. Preserve uncommitted and
untracked work before switching, and confirm which version is active in
GitHub Desktop.

Keep investigation scripts, screenshots and package fixtures under the
canonical checkout, outside `plugin/trunk/`, in a locally ignored directory.
A disposable test installation or a frozen demo runtime may contain packaged
files, but must not be a separate development repository or be registered in
GitHub Desktop. An inventory is not permission to delete remote branches or
modify a live WordPress installation.


WordPress.org SVN is strictly read-only in this workflow. Reads, exports and comparisons are allowed; commits, imports, tag creation, deletion and other remote writes are not. Publication requires a separate explicit authorization and a reviewed artifact; a GitHub merge or CI success is not that authorization. Do not add SVN credentials or automatic publishing to CI.

Keep local credentials in the ignored `wordpress/.env`; never print them. Preserve ordinary development volumes and unrelated containers. Destructive cleanup or data migration requires a clearly stated target, impact and recovery path within the authorized task. CI may remove only its own disposable environment.

Follow [release and rollback procedures](docs/release.md#release-and-rollback). Revert repository changes through a reviewed PR; do not rewrite shared history. A repository rollback does not revert installed plugins, site data or a WordPress.org release.
