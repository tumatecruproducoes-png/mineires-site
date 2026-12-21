#!/usr/bin/env bash
# Uso: scripts/definir-repositorio.sh seu-usuario/nome-do-repositorio
# Troca o endereço do repositório no cabeçalho "Update URI" de todos os plugins e do tema.
set -euo pipefail
[ $# -eq 1 ] && [[ "$1" =~ ^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$ ]] || { echo "Uso: $0 usuario/repositorio"; exit 1; }
cd "$(dirname "$0")/.."
grep -rlE --exclude=atualizador-github.php 'Update URI:\s*https://github.com/' plugins themes | while read -r f; do
  sed -i -E "s#(Update URI:\s*)https://github.com/[^[:space:]]+#\1https://github.com/$1#" "$f"
  echo "ok  $f"
done
