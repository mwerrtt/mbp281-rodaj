#!/bin/bash
set -euo pipefail
cd "$HOME/Desktop/Rodaj"
BASE="$(cd "$(dirname "$0")" && pwd)"
mkdir -p docs
if [ -e docs/TEKNIK.md ]; then echo 'docs/TEKNIK.md zaten var; üzerine yazılmadı.'; exit 1; fi
# Önceki README tamamen korunur; taşınan göreli bağlantılar düzeltilir.
python3 - "$BASE" <<'PY'
from pathlib import Path
import re,sys
root=Path.cwd(); base=Path(sys.argv[1]); old=(root/'README.md').read_text()
old=re.sub(r'\]\((?!https?://|#|/|\.\./)([^)]+)\)', r'](../\1)', old)
(root/'docs/TEKNIK.md').write_text(old)
(root/'README.md').write_text((base/'README.md').read_text())
PY
python3 "$BASE/rodaj_kapak.py" --repo "$PWD"
git add README.md docs/TEKNIK.md docs/rodaj-kapak.svg
git diff --cached --stat
echo 'Kontrol sonrası: git commit -m "Rodaj README tasarımını yenile" && git push origin main'
