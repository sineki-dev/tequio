#!/bin/bash
# Recorrido de fundaciones en MODO SIMULADO (sin dinero real). Corre EN el servidor, como root,
# porque prende un administrador de prueba, adelanta fechas y corre el guion de comisiones:
#   ssh fulldi 'bash -s https://tequio.fulldi.com' < pruebas/fundaciones.sh
# Crea cuentas @codi.test con contraseñas al azar y las BORRA al terminar (no quedan en el directorio).
set -uo pipefail
BASE=${1:-https://tequio.fulldi.com}
# Con Pey en producción estas pruebas generarían cobros reales: se niegan a correr.
if ! curl -s "$BASE/api/directorio.php" | grep -q '"pey_modo":"simulado"'; then echo "El entorno no está en modo simulado: no corro pruebas que cobran."; exit 1; fi
TMP=$(mktemp -d)
SQL() { sudo -u codi mysql codi_dev -N -e "$1"; }
limpiar() {
  SQL "DELETE FROM cdi_campanas WHERE titulo LIKE 'Prueba automática%'"
  for id in $(SQL "SELECT c.id FROM cdi_cuentas c JOIN cdi_miembros m ON m.cuenta_id = c.id JOIN cdi_usuarios u ON u.id = m.usuario_id WHERE u.correo LIKE '%@codi.test'"); do
    [[ "$id" =~ ^[0-9]+$ ]] && rm -rf "/srv/codi/archivos/$id"
  done
  SQL "DELETE c FROM cdi_cuentas c JOIN cdi_miembros m ON m.cuenta_id = c.id JOIN cdi_usuarios u ON u.id = m.usuario_id WHERE u.correo LIKE '%@codi.test';
       DELETE FROM cdi_usuarios WHERE correo LIKE '%@codi.test';"
  rm -rf "$TMP"
}
trap limpiar EXIT
# Corre desde el mismo servidor: su IP choca con el límite de 5 registros por hora. Se libera sólo el de registro.
sudo -u codi mysql codi_dev -N -e "DELETE FROM cdi_limites WHERE clave LIKE 'registro:%' OR clave LIKE 'donar:%'"
FALLAS=0
ok()   { echo "  ok   $1"; }
mal()  { echo "  MAL  $1"; FALLAS=$((FALLAS+1)); }
campo() { python3 -c "import sys,json; d=json.load(sys.stdin); print(eval('d'+sys.argv[1]))" "$1" 2>/dev/null; }
uuid() { python3 -c 'import uuid; print(uuid.uuid4())'; }
clave() { python3 -c 'import secrets; print(secrets.token_urlsafe(18))'; }
rfc() { python3 -c 'import random,string; print("".join(random.choices("ABCDEFGHJKLMNPRSTUVWXYZ",k=3))+"%06d"%random.randint(0,999999)+"".join(random.choices(string.ascii_uppercase+string.digits,k=3)))'; }
clabe() { python3 -c '
import random; b="012180"+"".join(random.choice("0123456789") for _ in range(11)); p=[3,7,1]
s=sum((int(c)*p[i%3])%10 for i,c in enumerate(b)); print(b+str((10-s%10)%10))'; }
# alta <nombre-de-jar> → deja la sesión en el jar y el CSRF en $TMP/<jar>.csrf
alta() {
  local J=$TMP/$1 C="f-$1-$(date +%s)-$RANDOM@codi.test"
  curl -s -c "$J" -H "Origin: $BASE" -H 'Content-Type: application/json' -X POST "$BASE/api/registro.php" \
    -d "{\"nombre\":\"Prueba\",\"correo\":\"$C\",\"clave\":\"$(clave)\",\"canal\":\"web\"}" > /dev/null
  curl -s -b "$J" "$BASE/api/yo.php" | campo "['csrf']" > "$J.csrf"
  echo "$C"
}
w() { local J=$TMP/$1; shift; curl -s -b "$J" -c "$J" -H "Origin: $BASE" -H 'Content-Type: application/json' -H "X-CSRF: $(cat "$J.csrf")" "$@"; }
pub() { curl -s -H "Origin: $BASE" -H 'Content-Type: application/json' "$@"; }

echo "1. Alta de la fundación"
CF=$(alta f)
R=$(w f -X POST "$BASE/api/banco.php" -d "{\"uid\":\"$(uuid)\",\"clabe\":\"$(clabe)\",\"titular\":\"X\"}")
[ "$(echo "$R" | campo "['ok']")" = "False" ] && ok "CLABE antes del perfil → rechazada" || mal "CLABE sin perfil: $R"
R=$(w f -X POST "$BASE/api/fundacion.php" -d '{"nombre":"Casa Prueba","razon_social":"Casa Prueba AC","rfc":"XAXX010101000","descripcion":"Una descripción suficientemente larga para pasar la validación."}')
[ "$(echo "$R" | campo "['ok']")" = "False" ] && ok "RFC de persona física → rechazado" || mal "RFC físico aceptado: $R"
RFC=$(rfc)
R=$(w f -X POST "$BASE/api/fundacion.php" -d "{\"nombre\":\"Casa Ñandú de Prueba\",\"razon_social\":\"Casa Ñandú de Prueba, A.C.\",\"rfc\":\"$RFC\",\"causa\":\"ninez\",\"ciudad\":\"Puebla\",\"estado_mx\":\"Puebla\",\"descripcion\":\"Fundación de prueba del recorrido automático: se borra al terminar.\"}")
SLUG=$(echo "$R" | campo "['fundacion']['slug']")
[ "$(echo "$R" | campo "['fundacion']['estado']")" = "registro" ] && ok "perfil guardado (slug $SLUG)" || mal "perfil: $R"
R=$(w f -X POST "$BASE/api/cuota_pagar.php" -d "{\"uid\":\"$(uuid)\",\"inscripcion\":true}")
[ "$(echo "$R" | campo "['ok']")" = "False" ] && ok "inscripción sin CLABE → rechazada" || mal "inscripción sin CLABE: $R"
R=$(w f -X POST "$BASE/api/banco.php" -d "{\"uid\":\"$(uuid)\",\"clabe\":\"$(clabe)\",\"titular\":\"Casa Ñandú de Prueba, A.C.\",\"tipo\":\"PERSON\"}")
[ "$(echo "$R" | campo "['cuenta_banco']['estado']")" = "PENDING" ] && ok "CLABE registrada" || mal "CLABE: $R"
[ "$(SQL "SELECT tipo FROM cdi_cuentas_banco b JOIN cdi_fundaciones f ON f.cuenta_id=b.cuenta_id WHERE f.slug='$SLUG'")" = "BUSINESS" ] && ok "CLABE forzada a persona moral" || mal "CLABE no quedó BUSINESS"
w f -X POST "$BASE/api/simular_pago.php" -d '{"activar_bancos":true}' > /dev/null
R=$(pub "$BASE/api/directorio.php?slug=$SLUG")
[ "$(echo "$R" | campo "['ok']")" = "False" ] && ok "sin aprobar no sale en el directorio" || mal "sale sin aprobar: $R"

echo "2. Inscripción de \$1,500 a la cuenta de Codi"
UI=$(uuid)
R=$(w f -X POST "$BASE/api/cuota_pagar.php" -d "{\"uid\":\"$UI\",\"inscripcion\":true}")
[ "$(echo "$R" | campo "['cobro']['monto_centavos']")" = "150000" ] && [ "$(echo "$R" | campo "['cobro']['proposito']")" = "cuota" ] && ok "QR de inscripción \$1,500" || mal "inscripción: $R"
[ "$(SQL "SELECT COALESCE(cuenta_banco_id,'nulo') FROM cdi_cobros WHERE uid='$UI'")" = "nulo" ] && ok "la inscripción no va a la CLABE de la fundación" || mal "inscripción apuntó a la CLABE de la fundación"
R=$(w f -X POST "$BASE/api/simular_pago.php" -d "{\"uid\":\"$UI\"}")
[ "$(echo "$R" | campo "['aviso']['respuesta']['resultado']")" = "pagado" ] && ok "inscripción pagada" || mal "pago inscripción: $R"
R=$(w f "$BASE/api/fundacion.php")
[ "$(echo "$R" | campo "['fundacion']['estado']")" = "en_revision" ] && ok "pasa sola a revisión" || mal "estado tras pagar: $R"
R=$(w f -X POST "$BASE/api/cuota_pagar.php" -d "{\"uid\":\"$(uuid)\",\"inscripcion\":true}")
[ "$(echo "$R" | campo "['ok']")" = "False" ] && ok "no se cobra dos veces la inscripción" || mal "segunda inscripción: $R"
R=$(w f -X POST "$BASE/api/fundacion.php" -d "{\"nombre\":\"Casa Ñandú de Prueba\",\"razon_social\":\"Otra razón social\",\"rfc\":\"$RFC\",\"causa\":\"ninez\",\"descripcion\":\"Fundación de prueba del recorrido automático: se borra al terminar.\"}")
[ "$(echo "$R" | campo "['fundacion']['razon_social']")" = "Casa Ñandú de Prueba, A.C." ] && ok "en revisión no cambia la razón social" || mal "cambió razón social: $R"

echo "3. Aprobación (sólo administrador)"
CODIGO=$(w f -o /dev/null -w '%{http_code}' "$BASE/api/admin_fundaciones.php")
[ "$CODIGO" = "404" ] && ok "quien no es admin no ve la ruta (404)" || mal "no admin dio $CODIGO"
CA=$(alta a)
sudo -u codi APP_CONFIG=/srv/codi/privado/config.json php /srv/codi/dev/servidor/admin.php "$CA" > /dev/null
R=$(w a "$BASE/api/admin_fundaciones.php?estado=en_revision")
echo "$R" | campo "['fundaciones']" | grep -q "$SLUG" && ok "admin ve la fundación en revisión" || mal "lista admin: $R"
R=$(w a -X POST "$BASE/api/admin_fundaciones.php" -d "{\"slug\":\"$SLUG\",\"accion\":\"aprobar\"}")
[ "$(echo "$R" | campo "['ok']")" = "False" ] && ok "aprobar sin confirmar donataria SAT → no" || mal "aprobó sin SAT: $R"
R=$(w a -X POST "$BASE/api/admin_fundaciones.php" -d "{\"slug\":\"$SLUG\",\"accion\":\"correccion\"}")
[ "$(echo "$R" | campo "['ok']")" = "False" ] && ok "corrección sin motivo → no" || mal "corrección sin motivo: $R"
w a -X POST "$BASE/api/admin_fundaciones.php" -d "{\"slug\":\"$SLUG\",\"accion\":\"correccion\",\"motivo\":\"Falta la descripción de qué hacen con los donativos\"}" > /dev/null
R=$(w f "$BASE/api/fundacion.php")
[ "$(echo "$R" | campo "['fundacion']['estado']")" = "correccion" ] && [ -n "$(echo "$R" | campo "['fundacion']['motivo']")" ] && ok "la fundación ve la corrección y su motivo" || mal "corrección: $R"
w f -X POST "$BASE/api/fundacion.php" -d '{"accion":"enviar"}' > /dev/null
R=$(w a -X POST "$BASE/api/admin_fundaciones.php" -d "{\"slug\":\"$SLUG\",\"accion\":\"aprobar\",\"donataria_sat\":true}")
[ "$(echo "$R" | campo "['estado']")" = "aprobada" ] && ok "reenviada sin pagar otra vez y aprobada" || mal "aprobar: $R"

echo "4. Directorio y donativo público (sin cuenta)"
R=$(pub "$BASE/api/directorio.php?q=%C3%91and%C3%BA")
echo "$R" | campo "['fundaciones']" | grep -q "$SLUG" && ok "sale en el directorio (búsqueda con acentos)" || mal "directorio: $R"
echo "$R" | grep -qi "clabe\|correo\|@codi.test" && mal "el directorio filtra datos privados" || ok "sin CLABE ni correo en el directorio"
UD=$(uuid)
R=$(pub -X POST "$BASE/api/donar.php" -d "{\"slug\":\"$SLUG\",\"uid\":\"$UD\",\"tipo\":\"qr\",\"monto_centavos\":20000}")
[ "$(echo "$R" | campo "['donativo']['estado']")" = "pendiente" ] && ok "QR de donativo \$200" || mal "donar: $R"
CODIGO=$(curl -s -o /dev/null -w '%{http_code}' -H "Origin: https://malo.example" -H 'Content-Type: application/json' -X POST "$BASE/api/donar.php" -d "{\"slug\":\"$SLUG\",\"uid\":\"$(uuid)\",\"monto_centavos\":100}")
[ "$CODIGO" = "403" ] && ok "donar desde otro sitio → 403" || mal "otro origen dio $CODIGO"
R=$(pub -X POST "$BASE/api/donar.php" -d "{\"slug\":\"$SLUG\",\"uid\":\"$UI\",\"tipo\":\"qr\",\"monto_centavos\":100}")
[ "$(echo "$R" | campo "['ok']")" = "False" ] && ok "no se puede leer un cobro de cuota por donar.php" || mal "fuga de cuota: $R"
w f -X POST "$BASE/api/simular_pago.php" -d "{\"uid\":\"$UD\"}" > /dev/null
R=$(pub "$BASE/api/donar.php?slug=$SLUG&uid=$UD")
[ "$(echo "$R" | campo "['donativo']['estado']")" = "pagado" ] && ok "quien dona ve que llegó" || mal "estado donativo: $R"
R=$(w f "$BASE/api/cobros.php")
[ "$(echo "$R" | campo "['cobrado_centavos']")" = "20000" ] && ok "la fundación ve \$200 recibidos (sin contar la inscripción)" || mal "cobros fundación: $R"

echo "5. Comisión mensual del 1% y pausa"
SQL "UPDATE cdi_pagos pg JOIN cdi_cobros c ON c.id=pg.cobro_id SET pg.pagado_en = UTC_TIMESTAMP() - INTERVAL 1 MONTH WHERE c.uid='$UD'"
sudo -u codi APP_CONFIG=/srv/codi/privado/config.json php /srv/codi/dev/servidor/comisiones.php > /dev/null
sudo -u codi APP_CONFIG=/srv/codi/privado/config.json php /srv/codi/dev/servidor/comisiones.php > /dev/null
R=$(w f "$BASE/api/fundacion.php")
COM=$(echo "$R" | python3 -c "import sys,json; c=[c for c in json.load(sys.stdin)['cuotas'] if c['tipo']=='comision']; print(len(c), c[0]['monto_centavos'] if c else 0, c[0]['id'] if c else 0)")
read -r N MONTO CUOTA <<< "$COM"
[ "$N" = "1" ] && [ "$MONTO" = "200" ] && ok "comisión \$2.00 (1% de \$200), una sola aunque corra dos veces" || mal "comisión: $COM"
SQL "UPDATE cdi_cuotas SET vence_en = UTC_TIMESTAMP() - INTERVAL 1 HOUR WHERE id=$CUOTA"
sudo -u codi APP_CONFIG=/srv/codi/privado/config.json php /srv/codi/dev/servidor/comisiones.php > /dev/null
R=$(pub "$BASE/api/directorio.php?slug=$SLUG")
[ "$(echo "$R" | campo "['fundacion']['puede_donar']")" = "False" ] && ok "a los 10 días sin pagar: botón de donar pausado" || mal "pausa: $R"
R=$(pub -X POST "$BASE/api/donar.php" -d "{\"slug\":\"$SLUG\",\"uid\":\"$(uuid)\",\"tipo\":\"qr\",\"monto_centavos\":5000}")
[ "$(echo "$R" | campo "['ok']")" = "False" ] && ok "pausada no recibe donativos nuevos" || mal "donó pausada: $R"
UC=$(uuid)
w f -X POST "$BASE/api/cuota_pagar.php" -d "{\"uid\":\"$UC\",\"cuota\":$CUOTA}" > /dev/null
w f -X POST "$BASE/api/simular_pago.php" -d "{\"uid\":\"$UC\"}" > /dev/null
R=$(pub "$BASE/api/directorio.php?slug=$SLUG")
[ "$(echo "$R" | campo "['fundacion']['puede_donar']")" = "True" ] && ok "al pagar la comisión vuelve sola" || mal "reanudar: $R"

echo "6. Proyectos con meta, evidencias y declaración"
R=$(w f -X POST "$BASE/api/proyectos.php" -d "{\"accion\":\"crear\",\"uid\":\"$(uuid)\",\"titulo\":\"Techo nuevo del comedor\",\"descripcion\":\"Cambiar la lámina del comedor antes de lluvias: material, mano de obra y flete.\",\"meta_centavos\":5000000}")
PS=$(echo "$R" | campo "['proyectos'][0]['slug']")
[ "$PS" = "techo-nuevo-del-comedor" ] && ok "proyecto creado (meta \$50,000)" || mal "proyecto: $R"
UP=$(uuid)
pub -X POST "$BASE/api/donar.php" -d "{\"slug\":\"$SLUG\",\"proyecto\":\"$PS\",\"uid\":\"$UP\",\"tipo\":\"qr\",\"monto_centavos\":1250000}" > /dev/null
w f -X POST "$BASE/api/simular_pago.php" -d "{\"uid\":\"$UP\"}" > /dev/null
R=$(pub "$BASE/api/directorio.php?slug=$SLUG&proyecto=$PS")
[ "$(echo "$R" | campo "['proyecto']['recibido_centavos']")" = "1250000" ] && [ "$(echo "$R" | campo "['proyecto']['avance']")" = "25" ] && ok "donativo al proyecto: \$12,500 = 25% de la meta" || mal "avance: $R"
[ "$(SQL "SELECT COALESCE(cuenta_banco_id,0) > 0 FROM cdi_cobros WHERE uid='$UP'")" = "1" ] && ok "el donativo del proyecto va a la CLABE de la fundación" || mal "donativo de proyecto sin CLABE de la fundación"
CODIGO=$(w f -o /dev/null -w '%{http_code}' -X POST "$BASE/api/declaracion.php" -d "{\"uid\":\"$(uuid)\",\"proyecto\":\"$PS\",\"nombre\":\"Prueba Representante\",\"cargo\":\"Presidenta\",\"ejercido_centavos\":1000000,\"acepto\":true}")
[ "$CODIGO" = "409" ] && ok "no se firma la declaración sin evidencias" || mal "declaró sin evidencias ($CODIGO)"
php8.3 -r '$i=imagecreatetruecolor(3000,1500); imagefill($i,0,0,imagecolorallocate($i,200,120,40)); imagejpeg($i, "php://stdout", 95);' > $TMP/foto.jpg
UE=$(uuid)
R=$(curl -s -b "$TMP/f" -H "Origin: $BASE" -H "X-CSRF: $(cat $TMP/f.csrf)" -H 'Content-Type: image/jpeg' --data-binary @$TMP/foto.jpg \
  "$BASE/api/evidencia_subir.php?uid=$UE&tipo=foto&proyecto=$PS&titulo=L%C3%A1mina%20instalada")
URL=$(echo "$R" | campo "['evidencia']['archivo']")
[ -n "$URL" ] && [ "$URL" != "None" ] && ok "foto subida" || mal "foto: $R"
curl -s -D $TMP/cab -o $TMP/bajada.jpg "$BASE$URL"
python3 -c "import struct,sys; d=open(sys.argv[1],'rb').read(); i=d.find(b'\xff\xc0'); h,w=struct.unpack('>HH',d[i+5:i+9]); print(w,h)" $TMP/bajada.jpg | grep -q "^2000 1000$" && ok "foto reducida a 2000 px y vuelta a codificar (sin metadatos)" || mal "foto no reducida"
grep -qi "sandbox" $TMP/cab && grep -qi "nosniff" $TMP/cab && ok "archivo servido con sandbox y nosniff" || mal "cabeceras: $(cat $TMP/cab)"
printf '%%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%%%EOF\n' > $TMP/factura.pdf
R=$(curl -s -b "$TMP/f" -H "Origin: $BASE" -H "X-CSRF: $(cat $TMP/f.csrf)" -H 'Content-Type: application/pdf' --data-binary @$TMP/factura.pdf \
  "$BASE/api/evidencia_subir.php?uid=$(uuid)&tipo=factura&proyecto=$PS&titulo=Factura%20l%C3%A1mina&gasto_centavos=980000&fecha_gasto=2026-12-01")
[ "$(echo "$R" | campo "['evidencia']['es_pdf']")" = "True" ] && ok "factura PDF con monto" || mal "pdf: $R"
curl -s -D - -o /dev/null "$BASE$(echo "$R" | campo "['evidencia']['archivo']")" | grep -qi "attachment" && ok "el PDF se entrega como descarga" || mal "PDF en línea"
echo '<script>alert(1)</script>' > $TMP/malo.html
R=$(curl -s -b "$TMP/f" -H "Origin: $BASE" -H "X-CSRF: $(cat $TMP/f.csrf)" -H 'Content-Type: image/jpeg' --data-binary @$TMP/malo.html "$BASE/api/evidencia_subir.php?uid=$(uuid)&tipo=foto&titulo=x")
[ "$(echo "$R" | campo "['ok']")" = "False" ] && ok "HTML disfrazado de foto → rechazado" || mal "aceptó HTML: $R"
head -c 13000000 /dev/zero > $TMP/grande.bin
CODIGO=$(curl -s -o /dev/null -w '%{http_code}' -b "$TMP/f" -H "Origin: $BASE" -H "X-CSRF: $(cat $TMP/f.csrf)" -H 'Content-Type: application/pdf' --data-binary @$TMP/grande.bin "$BASE/api/evidencia_subir.php?uid=$(uuid)&tipo=documento&titulo=x")
[ "$CODIGO" = "413" ] && ok "archivo de 13 MB → 413" || mal "grande dio $CODIGO"
python3 -c 'print("{\"accion\":\"guardar\",\"x\":\"" + "a"*300000 + "\"}")' > $TMP/grande.json
CODIGO=$(w f -o /dev/null -w '%{http_code}' -X POST "$BASE/api/fundacion.php" --data-binary @$TMP/grande.json)
[ "$CODIGO" = "413" ] && ok "las demás rutas siguen en 256 KB" || mal "ruta normal aceptó 300 KB ($CODIGO)"
R=$(w f -X POST "$BASE/api/evidencia.php" -d "{\"accion\":\"video\",\"uid\":\"$(uuid)\",\"proyecto\":\"$PS\",\"titulo\":\"Recorrido de la obra\",\"url\":\"https://www.youtube.com/watch?v=abc123\"}")
[ "$(echo "$R" | campo "['evidencia']['tipo']")" = "video" ] && ok "video enlazado" || mal "video: $R"
R=$(w f -X POST "$BASE/api/evidencia.php" -d "{\"accion\":\"video\",\"uid\":\"$(uuid)\",\"titulo\":\"x\",\"url\":\"javascript:alert(1)\"}")
[ "$(echo "$R" | campo "['ok']")" = "False" ] && ok "enlace javascript: → rechazado" || mal "aceptó javascript: $R"
R=$(w f -X POST "$BASE/api/evidencia.php" -d "{\"accion\":\"retirar\",\"uid\":\"$UE\",\"motivo\":\"Salía la cara de un niño\"}")
[ "$(echo "$R" | campo "['evidencia']['estado']")" = "retirada" ] && [ "$(echo "$R" | campo "['evidencia']['archivo']")" = "None" ] && ok "retirar: queda visible como retirada, sin archivo" || mal "retirar: $R"
[ "$(curl -s -o /dev/null -w '%{http_code}' "$BASE$URL")" = "404" ] && ok "el archivo retirado ya no se entrega" || mal "archivo retirado sigue público"
R=$(w f -X POST "$BASE/api/declaracion.php" -d "{\"uid\":\"$(uuid)\",\"proyecto\":\"$PS\",\"nombre\":\"Prueba Representante\",\"cargo\":\"Presidenta\",\"ejercido_centavos\":980000,\"acepto\":true}")
[ "$(echo "$R" | campo "['declaraciones'][0]['recibido_centavos']")" = "1250000" ] && [ "$(echo "$R" | campo "['declaraciones'][0]['evidencias_n']")" = "2" ] && ok "declaración firmada: fija recibido y 2 evidencias vigentes" || mal "declaración: $R"
R=$(pub "$BASE/api/directorio.php?slug=$SLUG&proyecto=$PS")
N=$(echo "$R" | python3 -c "import sys,json; p=json.load(sys.stdin)['proyecto']; print(len(p['evidencias']), len(p['declaraciones']), p['gasto_comprobado_centavos'])")
[ "$N" = "3 1 980000" ] && ok "el público ve 3 evidencias (una retirada), la declaración y \$9,800 comprobados" || mal "público: $N"
w f -X POST "$BASE/api/proyectos.php" -d "{\"accion\":\"cerrar\",\"slug\":\"$PS\"}" > /dev/null
R=$(pub -X POST "$BASE/api/donar.php" -d "{\"slug\":\"$SLUG\",\"proyecto\":\"$PS\",\"uid\":\"$(uuid)\",\"tipo\":\"qr\",\"monto_centavos\":100}")
[ "$(echo "$R" | campo "['ok']")" = "False" ] && ok "proyecto cerrado no recibe" || mal "cerrado recibió: $R"
R=$(w f -X POST "$BASE/api/proyectos.php" -d "{\"accion\":\"crear\",\"uid\":\"$(uuid)\",\"titulo\":\"Segundo\",\"descripcion\":\"Otro proyecto de prueba con descripción suficientemente larga.\",\"meta_centavos\":200000}")
P2=$(echo "$R" | campo "['proyectos'][0]['slug']")
UP2=$(uuid); pub -X POST "$BASE/api/donar.php" -d "{\"slug\":\"$SLUG\",\"proyecto\":\"$P2\",\"uid\":\"$UP2\",\"tipo\":\"qr\",\"monto_centavos\":5000}" > /dev/null
w f -X POST "$BASE/api/simular_pago.php" -d "{\"uid\":\"$UP2\"}" > /dev/null
w f -X POST "$BASE/api/proyectos.php" -d "{\"accion\":\"cerrar\",\"slug\":\"$P2\"}" > /dev/null
SQL "UPDATE cdi_proyectos SET cerrado_en = UTC_TIMESTAMP() - INTERVAL 61 DAY WHERE slug='$P2'"
R=$(w f -X POST "$BASE/api/proyectos.php" -d "{\"accion\":\"crear\",\"uid\":\"$(uuid)\",\"titulo\":\"Tercero\",\"descripcion\":\"Otro proyecto de prueba con descripción suficientemente larga.\",\"meta_centavos\":200000}")
[ "$(echo "$R" | campo "['ok']")" = "False" ] && ok "sin rendir cuentas a los 60 días no se abre otro proyecto" || mal "abrió sin rendir: $R"
R=$(pub "$BASE/api/directorio.php?slug=$SLUG")
echo "$R" | python3 -c "import sys,json; print([p['rendicion_pendiente'] for p in json.load(sys.stdin)['proyectos'] if p['slug']=='$P2'])" | grep -q True && ok "el público ve «rendición pendiente»" || mal "sin aviso público de rendición"
R=$(w a -X POST "$BASE/api/admin_fundaciones.php" -d "{\"slug\":\"$SLUG\",\"accion\":\"ocultar_proyecto\",\"proyecto\":\"$P2\",\"motivo\":\"Prueba\"}")
[ "$(echo "$R" | campo "['hecho']")" = "ocultar_proyecto" ] && ok "el administrador oculta un proyecto con motivo" || mal "ocultar: $R"

echo "7. Campañas especiales (emergencias y eventos)"
CODIGO=$(w f -o /dev/null -w '%{http_code}' "$BASE/api/admin_campanas.php")
[ "$CODIGO" = "404" ] && ok "una fundación no ve la administración de campañas" || mal "admin_campanas para no admin: $CODIGO"
R=$(w a -X POST "$BASE/api/admin_campanas.php" -d '{"accion":"crear","tipo":"emergencia","titulo":"Prueba automática: sismo","zona":"Oaxaca","descripcion":"Campaña creada por la prueba automática; se borra al terminar la prueba.","sin_comision":true}')
CS=$(echo "$R" | python3 -c "import sys,json; print([c['slug'] for c in json.load(sys.stdin)['campanas'] if c['titulo']=='Prueba automática: sismo'][0])" 2>/dev/null)
[ -n "$CS" ] && ok "el administrador crea la campaña" || mal "crear campaña: $R"
R=$(w a -X POST "$BASE/api/admin_campanas.php" -d "{\"accion\":\"enlace\",\"slug\":\"$CS\",\"nombre\":\"Malo\",\"url\":\"javascript:alert(1)\"}")
[ "$(echo "$R" | campo "['ok']")" = "False" ] && ok "enlace oficial que no es https → rechazado" || mal "aceptó enlace malo: $R"
w a -X POST "$BASE/api/admin_campanas.php" -d "{\"accion\":\"enlace\",\"slug\":\"$CS\",\"nombre\":\"Fondo de ejemplo\",\"url\":\"https://example.org/donar\"}" > /dev/null
CUENTA=$(SQL "SELECT cuenta_id FROM cdi_fundaciones WHERE slug='$SLUG'")
MES=$(TZ=America/Mexico_City date +%Y-%m)
recibido_mes() { sudo -u codi APP_CONFIG=/srv/codi/privado/config.json php -r 'require "/srv/codi/dev/servidor/fundaciones.php"; echo fundacion_recibido_mes(base_datos(), (int)$argv[1], $argv[2]);' "$CUENTA" "$MES"; }
ANTES=$(recibido_mes)
R=$(w f -X POST "$BASE/api/proyectos.php" -d "{\"accion\":\"crear\",\"uid\":\"$(uuid)\",\"titulo\":\"Víveres para el sismo\",\"descripcion\":\"Agua, comida y cobijas para las familias afectadas por el sismo de prueba.\",\"meta_centavos\":300000,\"campana\":\"$CS\"}")
PC=$(echo "$R" | python3 -c "import sys,json; print([p['slug'] for p in json.load(sys.stdin)['proyectos'] if p['campana'] and p['campana']['slug']=='$CS'][0])" 2>/dev/null)
[ -n "$PC" ] && ok "la fundación suma un proyecto a la campaña" || mal "sumar proyecto: $R"
UCA=$(uuid); pub -X POST "$BASE/api/donar.php" -d "{\"slug\":\"$SLUG\",\"proyecto\":\"$PC\",\"uid\":\"$UCA\",\"tipo\":\"qr\",\"monto_centavos\":10000}" > /dev/null
w f -X POST "$BASE/api/simular_pago.php" -d "{\"uid\":\"$UCA\"}" > /dev/null
R=$(pub "$BASE/api/campanas.php?slug=$CS")
N=$(echo "$R" | python3 -c "import sys,json; c=json.load(sys.stdin)['campana']; print(c['recibido_centavos'], c['fundaciones'], len(c['proyectos']), len(c['enlaces']))")
[ "$N" = "10000 1 1 1" ] && ok "página pública: \$100 a 1 fundación, su proyecto y 1 fondo oficial" || mal "campaña pública: $N"
[ "$(SQL "SELECT COALESCE(cuenta_banco_id,0) > 0 FROM cdi_cobros WHERE uid='$UCA'")" = "1" ] && ok "el donativo de campaña va a la CLABE de la fundación" || mal "donativo de campaña sin CLABE"
[[ "$ANTES" =~ ^[1-9][0-9]*$ ]] && [ "$(recibido_mes)" = "$ANTES" ] && ok "campaña sin comisión: ese donativo no paga el 1%" || mal "cuenta para comisión: antes $ANTES, después $(recibido_mes)"
[ "$(pub "$BASE/api/campanas.php" | python3 -c "import sys,json; print(any(c['slug']=='$CS' for c in json.load(sys.stdin)['campanas']))")" = "True" ] && ok "aparece en la portada" || mal "no aparece en la lista"
R=$(w a -X POST "$BASE/api/admin_campanas.php" -d "{\"accion\":\"quitar_proyecto\",\"slug\":\"$CS\",\"fundacion\":\"$SLUG\",\"proyecto\":\"$PC\",\"motivo\":\"Prueba\"}")
[ "$(pub "$BASE/api/campanas.php?slug=$CS" | campo "['campana']['fundaciones']")" = "0" ] && ok "el administrador saca un proyecto con motivo" || mal "quitar proyecto: $R"
w a -X POST "$BASE/api/admin_campanas.php" -d "{\"accion\":\"cerrar\",\"slug\":\"$CS\"}" > /dev/null
R=$(w f -X POST "$BASE/api/proyectos.php" -d "{\"accion\":\"crear\",\"uid\":\"$(uuid)\",\"titulo\":\"Tarde\",\"descripcion\":\"Proyecto que llega tarde a una campaña ya cerrada para la prueba.\",\"meta_centavos\":300000,\"campana\":\"$CS\"}")
[ "$(echo "$R" | campo "['ok']")" = "False" ] && ok "campaña cerrada no acepta proyectos" || mal "cerrada aceptó: $R"
w a -X POST "$BASE/api/admin_campanas.php" -d "{\"accion\":\"ocultar\",\"slug\":\"$CS\"}" > /dev/null
[ "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/api/campanas.php?slug=$CS")" = "404" ] && ok "campaña oculta → 404" || mal "oculta visible"

echo
[ $FALLAS = 0 ] && echo "TODO BIEN" || { echo "$FALLAS FALLA(S)"; exit 1; }
