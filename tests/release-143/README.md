# Native Exchange Rates 1.4.3 package acceptance

Run on a disposable Mac/Docker environment only. The script requires the
exact public 1.4.2 and reviewed 1.4.3 ZIPs. It creates a dedicated Compose
project, a new volume, an internal Docker network, and no public port.
It does not connect to external providers. The two WordPress installations
for the clean and upgrade paths use separate table prefixes.

```sh
ER_RELEASE_SUBNET=<unused-private-subnet> bash tests/release-143/run.sh \
  current /path/to/wordpress-7.1.5.tar.gz /path/to/official-1.4.2.zip \
  dist/exchange-rates.1.4.3.zip dist/new-test-directory
```

Use `minimum` with the official WordPress 5.6 tarball and the local
`exchange-rates-release-minimum:wp5.6-php5.6-20261015` image. The script
uses the native WordPress upgrader through WP-CLI. It verifies all 930
files after each installation, checks active state and plugin version,
and verifies saved settings, cached synthetic rates, a widget and three
pages without reseeding between upgrade and rollback. The fresh path
runs the existing synthetic smoke. The script stops its own database
and does not remove any unrelated volumes or containers.
