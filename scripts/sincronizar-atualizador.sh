#!/usr/bin/env bash
# Copia shared/atualizador-github.php para dentro de cada plugin e tema (rode depois de mexer nele).
set -euo pipefail
cd "$(dirname "$0")/.."
for d in plugins/* themes/*; do [ -d "$d" ] && cp shared/atualizador-github.php "$d/atualizador-github.php" && echo "ok  $d"; done
