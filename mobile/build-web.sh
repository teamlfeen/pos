#!/bin/sh
# يبني نسخة الويب من تطبيق الموظف ويضعها في public/staff (تُفتح من /staff/ على سيرفر الكاشير)
set -e
cd "$(dirname "$0")"
FLUTTER="${FLUTTER:-flutter}"
"$FLUTTER" build web --release --base-href /staff/ --no-web-resources-cdn --pwa-strategy=none --no-wasm-dry-run
rm -rf ../public/staff
cp -R build/web ../public/staff
echo "✓ public/staff"
