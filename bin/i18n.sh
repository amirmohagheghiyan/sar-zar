#!/usr/bin/env bash
# Regenerates languages/sar-zar.pot and compiles every .po into .mo and script JSON files.
set -euo pipefail
cd "$(dirname "$0")/.."
WP="php -d memory_limit=1G vendor/wp-cli/wp-cli/php/boot-fs.php"
$WP i18n make-pot . languages/sar-zar.pot --slug=sar-zar --domain=sar-zar \
	--exclude=vendor,node_modules,tests,build,dist,bin \
	--headers='{"Report-Msgid-Bugs-To":"https://github.com/amirmohagheghiyan/sar-zar/issues"}'
if [ "${1:-}" = "--pot-only" ]; then exit 0; fi
rm -f languages/*.json
$WP i18n make-mo languages
$WP i18n make-json languages
ls -1 languages
