#!/usr/bin/env bash
# ملفات الاختبار للجزء K من N (CI): توزيع متوازن بعدد الاختبارات في كل ملف، الأكبر أولًا إلى أخف جزء.
# الاستعمال: php artisan test $(.github/shard-tests.sh K N)
set -euo pipefail
k=$1 n=$2
find tests -name '*Test.php' | sort | while read -r f; do
  echo "$(grep -cE 'public function test|#\[Test\]' "$f" || true) $f"
done | sort -k1,1nr -k2,2 | awk -v n="$n" -v k="$k" '{
  m = 1
  for (i = 2; i <= n; i++) if (s[i] < s[m]) m = i
  s[m] += $1 + 1
  if (m == k) print $2
}'
