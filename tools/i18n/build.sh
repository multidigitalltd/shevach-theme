#!/usr/bin/env bash
# Regenerate .pot -> he_IL .po -> .mo + .l10n.php for the theme's two text domains:
# shevach-theme (languages/) and shevach-core, the built-in engine (languages/core/).
set -euo pipefail
cd "$(dirname "$0")/../.."
WP="wp --allow-root"
T=theme/shevach-theme
$WP i18n make-pot $T $T/languages/shevach-theme.pot --domain=shevach-theme --exclude=assets,core
$WP i18n make-pot $T/core $T/languages/core/shevach-core.pot --domain=shevach-core --exclude=assets
python3 tools/i18n/fill-he.py
for d in $T/languages $T/languages/core; do
  $WP i18n make-mo "$d"
  $WP i18n make-php "$d"
done
