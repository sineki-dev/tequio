#!/bin/bash
# Compila la app Android de Codi EN fulldi (como root; compila el usuario codi):
#   bash /srv/codi/dev/despliegue/compilar-app.sh            compila la rama dev
#   bash /srv/codi/dev/despliegue/compilar-app.sh publicar   además la deja en https://codi.fulldi.com/descargas/
# Sólo compila lo que ya está en el repo del servidor (nunca una copia local).
# Firma: llave de depuración propia y estable en /srv/codi/.android (siempre la misma, motor §4);
# la de producción/tienda se decide al lanzar. Publicar se niega si versionCode no sube.
set -euo pipefail
GIT=/srv/codi/repos/codi.git
OBRA=/srv/codi/compilar
APK=/srv/codi/apk
RAMA=dev
export ANDROID_HOME=/opt/android-sdk
export JAVA_HOME=/usr/lib/jvm/java-21-openjdk-amd64

rm -rf "$OBRA"; install -d -o codi -g codi -m 750 "$OBRA" "$APK"
git --git-dir="$GIT" archive "$RAMA" | sudo -u codi tar -x -C "$OBRA"
COMMIT=$(git --git-dir="$GIT" rev-parse --short "$RAMA")
CODIGO=$(grep -oP 'versionCode\s*=\s*\K\d+' "$OBRA/app/build.gradle.kts")
NOMBRE=$(grep -oP 'versionName\s*=\s*"\K[^"]+' "$OBRA/app/build.gradle.kts")
MANO=$(grep -oP 'const val CODIGO = \K\d+' "$OBRA/app/src/main/java/com/cadpel/codi/Api.kt")
[ "$CODIGO" = "$MANO" ] || { echo "ALTO: versionCode $CODIGO y BuildConfigVersion.CODIGO $MANO no coinciden (ACT-07)"; exit 1; }

cd "$OBRA"
sudo -u codi -H env ANDROID_HOME=$ANDROID_HOME JAVA_HOME=$JAVA_HOME GRADLE_USER_HOME=/srv/codi/.gradle \
  /opt/gradle/gradle-8.11.1/bin/gradle --no-daemon -q :app:assembleDebug > /srv/codi/compilar.log 2>&1 \
  || { tail -60 /srv/codi/compilar.log; exit 1; }
SALIDA="$OBRA/app/build/outputs/apk/debug/app-debug.apk"
echo "Compilado: versionCode $CODIGO ($NOMBRE), commit $COMMIT, $(du -h "$SALIDA" | cut -f1)"

if [ "${1:-}" = "publicar" ]; then
  ANTERIOR=$(python3 -c "import json;print(json.load(open('$APK/ultima.json'))['versionCode'])" 2>/dev/null || echo 0)
  [ "$CODIGO" -gt "$ANTERIOR" ] || { echo "ALTO: versionCode $CODIGO no sube (publicada: $ANTERIOR)"; exit 1; }
  DEST="codi-$NOMBRE-$CODIGO.apk"
  install -o root -g www-data -m 644 "$SALIDA" "$APK/$DEST"
  printf '{"versionCode": %s, "versionName": "%s", "apk": "/descargas/%s", "commit": "%s", "sha256": "%s"}\n' \
    "$CODIGO" "$NOMBRE" "$DEST" "$COMMIT" "$(sha256sum "$APK/$DEST" | cut -d" " -f1)" > "$APK/ultima.json"
  chown root:www-data "$APK/ultima.json"; chmod 644 "$APK/ultima.json"; chmod 755 "$APK"; chown root:www-data "$APK"
  echo "Publicado: https://codi.fulldi.com/descargas/$DEST"
fi
