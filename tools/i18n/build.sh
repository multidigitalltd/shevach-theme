#!/usr/bin/env bash
# Regenerate .pot -> he_IL .po -> .mo + .l10n.php for the theme and plugin.
set -euo pipefail
cd "$(dirname "$0")/../.."
WP="wp --allow-root"
$WP i18n make-pot theme/shevach-theme theme/shevach-theme/languages/shevach-theme.pot --domain=shevach-theme --exclude=assets
$WP i18n make-pot plugin/shevach-core plugin/shevach-core/languages/shevach-core.pot --domain=shevach-core --exclude=assets
python3 tools/i18n/fill-he.py
for d in theme/shevach-theme/languages plugin/shevach-core/languages; do
  $WP i18n make-mo "$d"
  $WP i18n make-php "$d"
done
