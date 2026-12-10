#!/bin/bash
# Manda la última versión compilada en fulldi al canal privado de DeviceBridge (devapps), igual que
# las demás apps. Se corre desde la PC (tiene llave a los dos servidores):
#   bash despliegue/publicar-bridge.sh
# Antes: en fulldi `bash /srv/codi/dev/despliegue/compilar-app.sh publicar`.
# El canal es /var/lib/devicebridge-apps/codi/ (750 devicebridge): <sha12>-codi-<versión>-debug.apk +
# ultima.json. El gateway sólo lo entrega a un teléfono vinculado al proyecto `codi`. Nunca es descarga pública.
set -euo pipefail
TMP=$(mktemp -d); trap 'rm -rf "$TMP"' EXIT
scp -q fulldi:/srv/codi/apk/ultima.json "$TMP/ultima.json"
ARCH=$(python -c "import json,sys;print(json.load(open(sys.argv[1]))['apk'].split('/')[-1])" "$TMP/ultima.json")
VER=$(python -c "import json,sys;d=json.load(open(sys.argv[1]));print(d['versionName'],d['versionCode'],d['sha256'])" "$TMP/ultima.json")
read -r NOMBRE CODIGO SHA <<< "$VER"
scp -q "fulldi:/srv/codi/apk/$ARCH" "$TMP/app.apk"
[ "$(sha256sum "$TMP/app.apk" | cut -d' ' -f1)" = "$SHA" ] || { echo "ALTO: la huella no coincide con la de fulldi"; exit 1; }
scp -q "$TMP/app.apk" devapps-root:/tmp/codi-subida.apk
ssh devapps-root "set -e; D=/var/lib/devicebridge-apps/codi; A=/tmp/codi-subida.apk
  PREV=\$(python3 -c \"import json;print(json.load(open('\$D/ultima.json'))['versionCode'])\" 2>/dev/null || echo 0)
  [ $CODIGO -gt \$PREV ] || { echo 'ALTO: versionCode $CODIGO no sube (canal: '\$PREV')'; rm -f \$A; exit 1; }
  N=${SHA:0:12}-codi-$NOMBRE-debug.apk
  install -d -m 750 -o devicebridge -g devicebridge \$D
  install -m 640 -o devicebridge -g devicebridge \$A \$D/\$N; rm -f \$A
  printf '{\n  \"paquete\": \"com.cadpel.codi\",\n  \"version\": \"%s\",\n  \"versionCode\": %s,\n  \"archivo\": \"%s\",\n  \"sha256\": \"%s\",\n  \"publicadoEn\": \"%s\"\n}\n' $NOMBRE $CODIGO \$N $SHA \$(date -u +%FT%TZ) > /tmp/codi-ultima.json
  install -m 640 -o devicebridge -g devicebridge /tmp/codi-ultima.json \$D/ultima.json; rm -f /tmp/codi-ultima.json
  echo Publicado en DeviceBridge: \$N"
