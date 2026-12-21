#!/usr/bin/env bash
# Smaller Ploni web fonts: only the characters the site uses (Latin, Hebrew with points, ₪,
# punctuation, arrows) and the OpenType features it needs. 83KB -> 25KB per weight.
#
# ONLY after the foundry (alefalefalef) confirms in writing that the licence allows subsetting.
# The font files are the client's licensed copies: never commit them to the repository.
#
# Usage: tools/fonts/subset.sh <folder with ploni-*-aaa.woff2> <output folder>
# Needs:  pip install fonttools brotli
# Then upload the four ploni-*-aaa-web.woff2 files next to the originals (wp-content/uploads/2026/01/)
# and switch shevach_theme_fonts() in theme/shevach-theme/inc/assets.php to the -web names.
set -euo pipefail
SRC="${1:?folder with the original woff2 files}"
OUT="${2:?output folder}"
mkdir -p "$OUT"
UNICODES="U+0020-007E,U+00A0-00FF,U+0590-05FF,U+FB1D-FB4F,U+2010-2027,U+20AA,U+2122,U+2190-2193"
for weight in regular medium demibold bold; do
  pyftsubset "$SRC/ploni-$weight-aaa.woff2" \
    --unicodes="$UNICODES" \
    --layout-features='kern,liga,mark,mkmk,ccmp,locl,calt' \
    --flavor=woff2 \
    --output-file="$OUT/ploni-$weight-aaa-web.woff2"
  printf '%-10s %6d -> %6d bytes\n' "$weight" "$(wc -c <"$SRC/ploni-$weight-aaa.woff2")" "$(wc -c <"$OUT/ploni-$weight-aaa-web.woff2")"
done
