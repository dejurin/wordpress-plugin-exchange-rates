# Exchange Rates

[![WordPress.org version](https://img.shields.io/wordpress/plugin/v/exchange-rates?label=WordPress.org&logo=wordpress)](https://wordpress.org/plugins/exchange-rates/)
[![License: GPL-2.0-or-later](https://img.shields.io/badge/license-GPL--2.0--or--later-blue)](LICENSE)

Exchange Rates adds a currency converter, exchange-rate tables and price badges to WordPress. Use widgets or shortcodes to show rates and currency equivalents. Choose from more than 80 exchange-rate sources. WordPress schedules updates through CurrencyRate.Today without requiring an API key. Currency availability and update frequency depend on the selected source.

[WordPress.org](https://wordpress.org/plugins/exchange-rates/) · [Live demo](https://yuri.ws/wordpress-plugins/exchange-rates/) · [Video walkthrough](https://www.youtube.com/watch?v=FTxvE9oeDyU) · [Support forum](https://wordpress.org/support/plugin/exchange-rates/)

## Installation

In WordPress, open **Plugins → Add New Plugin**, search for **Exchange Rates**, then install and activate it. Alternatively, download the installable ZIP from [WordPress.org](https://wordpress.org/plugins/exchange-rates/) and upload it from **Plugins → Add New Plugin → Upload Plugin**. GitHub's source archive contains the whole mirror. Open **Settings → Exchange Rates** to select a data source and configure the displays.

Check [the published plugin readme](trunk/readme.txt) for WordPress and PHP requirements, the stable tag, the source catalog and the changelog.

## Shortcodes

Add these examples to a WordPress **Shortcode** block. The selected source must provide the currencies used in each example.

```text
[exchange-rates_currency-converter title="Currency converter" amount="100" from="USD" to="EUR"]
[exchange-rates_currency-table base_currency="USD" currency_list="EUR,GBP,JPY"]
[exchange-rates_badge amount="100" base_currency="USD" currency_list="EUR,GBP"]
```

## Run and test locally

Use a disposable WordPress installation. Copy the contents of `trunk/`, or of a selected `tags/<version>/` directory, into a new `wp-content/plugins/exchange-rates/` directory.

With Git, PHP and WP-CLI available, run these commands from the mirror root. Set `wp_root` to your disposable WordPress installation.

```sh
set -eu
wp_root=/absolute/path/to/disposable-wordpress
destination="$wp_root/wp-content/plugins/exchange-rates"
test -f "$wp_root/wp-config.php"
mkdir "$destination"
cp -R trunk/. "$destination/"
wp --path="$wp_root" plugin activate exchange-rates
find trunk -type f -name '*.php' -print0 | xargs -0 -n 1 php -l
```

Select a data source and update rates in the settings. Add all three shortcodes to a test page, verify that they render, change the converter amount and confirm that the displayed rate date reflects the selected source. Include the exact plugin version, WordPress/PHP versions and sanitized reproduction steps in any report.

## About this mirror

[WordPress.org SVN](https://plugins.svn.wordpress.org/exchange-rates/) is the source of published files. This repository mirrors the plugin's SVN tree, including `trunk/`, versioned copies in `tags/`, directory graphics in `assets/`, and `branches/` when present. Mirror commits record the source SVN revision. Annotated Git release tags identify stable versions mirrored since the workflow was established. Use the [WordPress.org changelog](https://wordpress.org/plugins/exchange-rates/#developers) for release notes.

For usage questions, use the [WordPress support forum](https://wordpress.org/support/plugin/exchange-rates/). Reproducible public bug reports can be filed in [GitHub Issues](https://github.com/dejurin/wordpress-plugin-exchange-rates/issues). [Help translate Exchange Rates](https://translate.wordpress.org/projects/wp-plugins/exchange-rates/).

## License

Exchange Rates is distributed under the GPL version 2 or later. See [LICENSE](LICENSE) and the bundled licenses in `trunk/vendor/`.
