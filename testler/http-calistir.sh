#!/usr/bin/env bash
# Rodaj — HTTP testlerini izole bir kopyada çalıştırır.
# Projenin geçici bir kopyasını oluşturur, sentetik demo verisini yeniden üretir,
# PHP yerleşik sunucusunu yalnızca 127.0.0.1 üzerinde başlatır ve testleri koşar.
# Gerçek data/ klasörüne dokunmaz.
#
#   bash testler/http-calistir.sh [php-ikili-yolu]
set -euo pipefail

KOK="$(cd "$(dirname "$0")/.." && pwd)"
PHP_IKILI="${1:-php}"
PORT="${RODAJ_TEST_PORT:-8765}"
GECICI="$(mktemp -d "${TMPDIR:-/tmp}/rodaj-http-XXXXXX")"

temizle() {
  [[ -n "${SUNUCU_PID:-}" ]] && kill "$SUNUCU_PID" 2>/dev/null || true
  rm -rf "$GECICI"
}
trap temizle EXIT

rsync -a --exclude node_modules --exclude .playwright-mcp --exclude arsiv --exclude testler/cikti \
  --exclude 'data/*.json' --exclude 'data/fotograflar' "$KOK/" "$GECICI/"
"$PHP_IKILI" "$GECICI/araclar/demo-veri-olustur.php" >/dev/null

"$PHP_IKILI" -d upload_max_filesize=8M -d post_max_size=10M -S "127.0.0.1:$PORT" -t "$GECICI" "$GECICI/router.php" >"$GECICI/sunucu.log" 2>&1 &
SUNUCU_PID=$!
for _ in $(seq 1 50); do
  curl -s -o /dev/null "http://127.0.0.1:$PORT/giris.php" && break
  sleep 0.1
done

echo "Sunucu: $("$PHP_IKILI" -r 'echo PHP_VERSION;') yerleşik sunucu, http://127.0.0.1:$PORT/"
php "$KOK/testler/http-test.php" "http://127.0.0.1:$PORT/"
