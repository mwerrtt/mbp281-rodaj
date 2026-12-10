#!/usr/bin/env bash
# Rodaj — projeyi XAMPP (macOS) htdocs altındaki rodaj klasörüne kopyalar.
#
# macOS'ta Apache "daemon" kullanıcısıyla çalışır ve genellikle Masaüstü
# klasörüne erişemez; bu yüzden sembolik bağ yerine kopya kullanılır.
#
#   bash araclar/xampp-senkron.sh            → kodu kopyalar, mevcut XAMPP verisini korur
#   bash araclar/xampp-senkron.sh --veri     → XAMPP'taki veriyi projedeki demo verisiyle değiştirir
#
# Yalnızca aşağıdaki sabit hedefe yazar.
set -euo pipefail

KOK="$(cd "$(dirname "$0")/.." && pwd)"
HEDEF="/Applications/XAMPP/htdocs/rodaj"

if [[ ! -d "/Applications/XAMPP/htdocs" ]]; then
  echo "XAMPP htdocs klasörü bulunamadı." >&2
  exit 1
fi
mkdir -p "$HEDEF"

# Kod ve varlıklar. Çalışma anındaki veri dosyaları (--delete dahil) korunur.
rsync -a --delete \
  --exclude '.git/' \
  --exclude 'node_modules/' \
  --exclude '.playwright-mcp/' \
  --exclude 'testler/cikti/' \
  --exclude 'arsiv/' \
  --exclude '/araclar/katalog/onbellek/' \
  --exclude '/data/fotograflar/' \
  --exclude '.DS_Store' \
  --exclude '/data/*.json' \
  --exclude '/data/.kilit' \
  --exclude '/data/.rodaj-*' \
  "$KOK/" "$HEDEF/"

# Apache (daemon) data/ klasörüne yazabilmeli: atomik yazma (geçici dosya + rename)
# için klasörün yazılabilir olması gerekir. Bu izin yalnızca yerel geliştirme kopyası içindir.
chmod 0777 "$HEDEF/data"
mkdir -p "$HEDEF/data/fotograflar"
if [[ -O "$HEDEF/data/fotograflar" ]]; then chmod 0777 "$HEDEF/data/fotograflar"; fi

for dosya in bakim.json kullanicilar.json; do
  if [[ "${1:-}" == "--veri" || ! -f "$HEDEF/data/$dosya" ]]; then
    # Apache yazdıktan sonra dosyanın sahibi "daemon" olur. Üzerine yazmak yerine
    # geçici dosyaya kopyalayıp yer değiştirmek, sahiplikten bağımsız çalışır.
    cp "$KOK/data/$dosya" "$HEDEF/data/.senkron-$dosya"
    mv -f "$HEDEF/data/.senkron-$dosya" "$HEDEF/data/$dosya"
    echo "Veri kopyalandı: data/$dosya"
  fi
done

# Demo verisi araç fotoğrafına adıyla bağlıdır; veri kopyalanınca fotoğraf da kopyalanır.
if [[ "${1:-}" == "--veri" && -d "$KOK/data/fotograflar" ]]; then
  for f in "$HEDEF/data/fotograflar/"*.jpg; do [[ -O "$f" ]] && rm -f "$f"; done
  cp "$KOK/data/fotograflar/"*.jpg "$HEDEF/data/fotograflar/" 2>/dev/null || true
  chmod 0666 "$HEDEF/data/fotograflar/"*.jpg 2>/dev/null || true
fi

# Yalnızca bu kullanıcıya ait dosyaların izni değiştirilebilir; daemon'a ait
# dosyalar zaten Apache tarafından yazılabilir durumdadır.
for f in "$HEDEF/data/"*.json; do
  if [[ -O "$f" ]]; then chmod 0666 "$f"; fi
done

echo "Senkron tamam: $HEDEF  →  http://localhost/rodaj/"
