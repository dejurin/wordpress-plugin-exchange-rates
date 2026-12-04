#!/usr/bin/env bash
set -euo pipefail
root=$(cd "$(dirname "$0")/../.." && pwd)
if [[ $# != 5 || ( "$1" != 'current' && "$1" != 'minimum' ) ]]; then
  echo 'Usage: run.sh current|minimum core.tar.gz baseline.zip candidate.zip new-output-directory' >&2
  exit 2
fi
kind=$1
mkdir "$5"
work=$(cd "$5" && pwd)
corepkg=$2
baseline=$3
candidate=$4
verify() {
  printf '%s  %s\n' "$1" "$2" | shasum -a 256 -c -
}
verify 270d95b6bc47c0f8b210e0f92a647f32180041ff6f6a108fac9f65f313796700 "$baseline"
verify f8aa247d110d6b5f0ad502b4123a10f7e224bcb8ae56d6988588578eede51224 "$candidate"
mkdir "$work/zips"
cp "$baseline" "$work/zips/exchange-rates.1.4.2.zip"
cp "$candidate" "$work/zips/exchange-rates.1.4.3.zip"
tar -xf "$corepkg" -C "$work"
export ER_RELEASE_CORE="$work/wordpress"
export ER_RELEASE_ZIPS="$work/zips"
export ER_RELEASE_PASSWORD="$(openssl rand -hex 18)"
case $kind in
  current) export ER_RELEASE_IMAGE='wordpress:cli-2.12.0-php8.3@sha256:36243da432a0f0a3b56dc3240ecee9b159108d71305e7c064d987a20a465bfde'; wpver=7.1.5 ;;
  minimum) export ER_RELEASE_IMAGE='exchange-rates-release-minimum:wp5.6-php5.6-20261015'; wpver=5.6 ;;
esac
cp "$root/tests/release-143/wp-config.php" "$ER_RELEASE_CORE/wp-config.php"
mkdir -p "$ER_RELEASE_CORE/wp-content/mu-plugins"
cp "$root/tests/http-fixture.php" "$ER_RELEASE_CORE/wp-content/mu-plugins/er-http-fixture.php"
project="er143-pcpfix-native-$kind-$(basename "$work" | tr -cd '0-9' | head -c 14)"
lab=(docker compose -p "$project" -f "$root/tests/release-143/compose.yaml")
wp() { "${lab[@]}" run -T --pull never --rm --no-deps cli "$@"; }
printf 'Project: %s\n' "$project"
"${lab[@]}" up --pull never -d --wait db
trap '"${lab[@]}" stop db' EXIT
wp --info
[[ $(wp core version) == "$wpver" ]]
install_core() { wp core install --url=http://exchange-rates.invalid --title='Isolated release check' --admin_user=localtester --admin_password="$(openssl rand -hex 22)" --admin_email=lab@example.invalid --skip-email; }
install_core
check_files() {
  python3 - "$work/zips/exchange-rates.$1.zip" "$ER_RELEASE_CORE/wp-content/plugins" <<'PY'
from pathlib import Path
import sys
from zipfile import ZipFile
zipname, root = sys.argv[1], Path(sys.argv[2])
with ZipFile(zipname) as z:
    entries = {x.filename: z.read(x) for x in z.infolist() if not x.is_dir()}
    actual = {p.relative_to(root).as_posix(): p.read_bytes() for p in (root / "exchange-rates").rglob("*") if p.is_file()}
    assert len(entries) == (1191 if zipname.endswith("1.4.3.zip") else 930) and entries == actual
    print("All %d installed files match the verified ZIP" % len(entries))
PY
}
version() { [[ $(wp plugin get exchange-rates --field=version) == "$1" ]]; wp plugin is-active exchange-rates; check_files "$1"; }
echo 'FRESH 1.4.3'
wp plugin install /packages/exchange-rates.1.4.3.zip --activate
version 1.4.3
wp eval-file /opt/tests/smoke.php
wp plugin deactivate exchange-rates
wp plugin delete exchange-rates
sed -i.bak "s/'wp_';/'upgrade_';/" "$ER_RELEASE_CORE/wp-config.php"
install_core
echo 'BASELINE 1.4.2'
wp plugin install /packages/exchange-rates.1.4.2.zip --activate
version 1.4.2
wp eval-file /opt/tests/table-isolation-wordpress.php seed
echo 'UPGRADE 1.4.2 -> 1.4.3'
wp plugin install /packages/exchange-rates.1.4.3.zip --force
version 1.4.3
wp eval-file /opt/tests/table-isolation-wordpress.php verify
wp eval-file /opt/tests/version-wordpress.php
for test in guarded-option concurrent-source deactivation-inflight deactivation-cancellation; do
  wp eval-file "/opt/tests/$test-wordpress.php"
done
echo 'ROLLBACK 1.4.3 -> 1.4.2'
wp plugin install /packages/exchange-rates.1.4.2.zip --force
version 1.4.2
wp eval-file /opt/tests/table-isolation-wordpress.php verify
wp eval-file /opt/tests/version-wordpress.php
echo "NATIVE RELEASE LIFECYCLE PASS: WordPress $wpver, $kind PHP image"
