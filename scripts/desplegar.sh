#!/usr/bin/env bash
# Despliega el código del repositorio al servidor de REPAE (host "repae" de ~/.ssh/config).
#
# Uso:
#   scripts/desplegar.sh prueba       # copia de prueba: prueba.repae.org.py
#   scripts/desplegar.sh produccion   # sitio real: repae.org.py (pide confirmación)
#
# Copia cada carpeta de plugins/ a wp-content/plugins/ y, solo en prueba,
# entornos/prueba/mu-plugins/ a wp-content/mu-plugins/.
# Antes de tocar producción respalda la base de datos y los plugins en ~/respaldos.
set -euo pipefail

DESTINO="${1:-}"
HOST="${REPAE_SSH_HOST:-repae}"
RAIZ="$(cd "$(dirname "$0")/.." && pwd)"

case "$DESTINO" in
  prueba)     DOCROOT='prueba.repae.org.py' ;;
  produccion) DOCROOT='public_html' ;;
  *) echo "Uso: $0 prueba|produccion" >&2; exit 1 ;;
esac

# Verificación de sintaxis PHP antes de subir nada.
if command -v php >/dev/null 2>&1; then
  find "$RAIZ/plugins" "$RAIZ/entornos" -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null
fi

if [ "$DESTINO" = produccion ]; then
  read -r -p "Vas a desplegar en PRODUCCIÓN (repae.org.py). Escribí 'si' para seguir: " OK
  [ "$OK" = si ] || { echo "Cancelado."; exit 1; }
  ssh "$HOST" "set -e; F=\$(date +%F-%H%M); mkdir -p ~/respaldos; cd ~/$DOCROOT; \
    wp db export - --single-transaction 2>/dev/null | gzip > ~/respaldos/predeploy-db-\$F.sql.gz; \
    tar czf ~/respaldos/predeploy-plugins-\$F.tgz -C wp-content $(ls "$RAIZ/plugins" | sed 's|^|plugins/|' | tr '\n' ' ') 2>/dev/null || true"
  echo "Respaldo previo guardado en ~/respaldos del servidor."
fi

for P in "$RAIZ"/plugins/*/; do
  N="$(basename "$P")"
  echo "→ plugin $N"
  rsync -az --delete --exclude='*.bk' --exclude='*.bak' "$P" "$HOST:$DOCROOT/wp-content/plugins/$N/"
done

if [ "$DESTINO" = prueba ] && [ -d "$RAIZ/entornos/prueba/mu-plugins" ]; then
  echo "→ mu-plugins de prueba"
  ssh "$HOST" "mkdir -p $DOCROOT/wp-content/mu-plugins"
  rsync -az "$RAIZ/entornos/prueba/mu-plugins/" "$HOST:$DOCROOT/wp-content/mu-plugins/"
fi

ssh "$HOST" "cd ~/$DOCROOT && wp cache flush >/dev/null 2>&1 || true; wp plugin list --fields=name,status,version --format=table | grep -i repae || true"
echo "Listo: $DESTINO"
