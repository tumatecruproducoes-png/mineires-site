#!/usr/bin/env bash
# Uso: scripts/publicar.sh <pasta-do-plugin-ou-tema> <nova-versão>
# Ex.:  scripts/publicar.sh teste-mineires 1.22.1
# Troca a versão, faz o commit, cria a tag e envia. O GitHub monta a Release e os sites atualizam sozinhos.
set -euo pipefail
[ $# -eq 2 ] && [[ "$2" =~ ^[0-9]+\.[0-9]+(\.[0-9]+)?$ ]] || { echo "Uso: $0 <pasta> <versão, ex. 1.2.3>"; exit 1; }
cd "$(dirname "$0")/.."
PACOTE="$1"; VERSAO="$2"
if [ -d "plugins/$PACOTE" ]; then ARQ="plugins/$PACOTE/$PACOTE.php"; DIR="plugins/$PACOTE"
elif [ -d "themes/$PACOTE" ]; then ARQ="themes/$PACOTE/style.css"; DIR="themes/$PACOTE"
else echo "Não achei plugins/$PACOTE nem themes/$PACOTE"; exit 1; fi
[ -z "$(git status --porcelain -- . ':!'"$DIR")" ] || echo "Aviso: há mudanças em outras pastas; só $DIR entra neste commit."
ANTIGA=$(grep -m1 -iE '^[ */#]*Version:' "$ARQ" | sed -E 's/.*Version:[[:space:]]*//; s/[[:space:]\r]*$//')
[ "$ANTIGA" != "$VERSAO" ] || { echo "A versão $VERSAO já é a atual."; exit 1; }
sed -i -E "0,/(Version:[[:space:]]*)$ANTIGA/s//\1$VERSAO/" "$ARQ"
# a constante da versão (ex.: define( 'TM_VERSION', '1.21.0' ); ), se existir
sed -i -E "s/(define\( '[A-Z_]*VERSA?O?[A-Z_]*', ')$ANTIGA(' \);)/\1$VERSAO\2/" "$ARQ" || true
git add "$DIR"
git commit -m "$PACOTE $VERSAO"
git tag "$PACOTE-v$VERSAO"
git push origin HEAD "$PACOTE-v$VERSAO"
echo "Pronto: $PACOTE $VERSAO enviado. Acompanhe em Actions; em até 6 h os sites enxergam a atualização."
