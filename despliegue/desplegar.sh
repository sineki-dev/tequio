#!/bin/bash
# Publica la rama dev de Codi en /srv/codi/dev (como root en fulldi):
#   bash /srv/codi/dev/despliegue/desplegar.sh
# 1) respaldo + migraciones (sólo agregan), 2) código, 3) dueños y permisos (el pool lee, no escribe).
set -euo pipefail
GIT=/srv/codi/repos/codi.git
DEST=/srv/codi/dev
RAMA=${1:-dev}
export APP_CONFIG=/srv/codi/privado/config.json

TMP=$(mktemp -d /srv/codi/tmp.desp.XXXXXX)
trap 'rm -rf "$TMP"' EXIT
git --git-dir="$GIT" archive "$RAMA" | tar -x -C "$TMP"
chown -R root:codi "$TMP"; find "$TMP" -type d -exec chmod 750 {} +; find "$TMP" -type f -exec chmod 640 {} +

# Migraciones primero, con el código nuevo pero antes de publicarlo (Q1, Q2). migrar.php respalda antes.
sudo -u codi -H APP_CONFIG=$APP_CONFIG php "$TMP/servidor/migrar.php" --aplicar

# Código: cambio en un solo paso.
rsync -a --delete --exclude privado "$TMP"/ "$DEST"/
# nginx (www-data) sólo atraviesa /srv/codi y /srv/codi/dev y lee web/ (pública). servidor/ y lo demás: sólo el pool codi.
chown root:codi "$DEST"; chmod 751 /srv/codi "$DEST"
find "$DEST/web" -type d -exec chmod 755 {} +; find "$DEST/web" -type f -exec chmod 644 {} +
git --git-dir="$GIT" rev-parse "$RAMA" > "$DEST/.version"; chmod 640 "$DEST/.version"; chown root:codi "$DEST/.version"
systemctl reload php8.3-fpm
echo "Publicado $(cat "$DEST/.version") de $RAMA"
