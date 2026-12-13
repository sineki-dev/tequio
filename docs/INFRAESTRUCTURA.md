# Ficha de infraestructura de Codi

Protocolo vigente: `python B:/Apps/SINEKI/motor-apps/herramientas/entorno.py .` (ramales en
`motor.json → lanzamiento.entorno`). Esta ficha dice cómo está **hoy**; se mide, no se recuerda.

## Dónde vive (fulldi, Ubuntu 24.04, compartido)

| | |
|---|---|
| Máquina | `fulldi` (`ssh fulldi`), compartida con fulldi, sineki, fiskea, uno y taro. Tiene correo (mail.fulldi.com). Lee `/srv/fulldi/CLAUDE.md` antes de tocarla. |
| Usuario del sistema | `codi` (nologin, home `/srv/codi`, 750) |
| Código | `/srv/codi/dev` (root:codi; dirs 750/751, archivos 640; `web/` 755/644 para nginx). El pool lee, no escribe. |
| Repo | `/srv/codi/repos/codi.git` (bare, rama `dev`). Remoto local `servidor`. |
| Configuración privada | `/srv/codi/privado/config.json` (codi:codi 640): base, sal, `pey.modo`, llave y secreto de Pey. Nunca se imprime. `/srv/codi/.my.cnf` (600) para mysqldump. |
| Base | MariaDB 10.11 local, base `codi_dev`, usuario `codi@localhost` sólo con esa base. |
| PHP | pool `codi-dev` (`/etc/php/8.3/fpm/pool.d/codi-dev.conf`): usuario codi, open_basedir, sin exec, UTC. Errores en `/var/log/codi/php-error.log`. |
| nginx | `/etc/nginx/sites-available/codi-dev.conf` (fuente: `despliegue/nginx-codi-dev.conf`). Raíz `web/`; `/api/<ruta>.php` → `servidor/rutas/`. CSP, HSTS, sin enmarcar. |
| Certificado | Let's Encrypt `tequio.fulldi.com` y `codi.fulldi.com` (webroot, se renuevan con el timer de certbot). Desde el 12 dic 2026 la casa es tequio; codi sólo atiende `/api/` (webhook y apps ≤0.8) y redirige lo demás. |
| Tareas | `/etc/cron.d/codi` (fuente: `despliegue/cron-codi`): comisiones 07:05 UTC (`servidor/comisiones.php`: comisión del mes anterior y pausa por no pagar; marca `/var/log/codi/comisiones.ok`), poda 09:30 UTC, respaldo de la base 09:45 UTC (14 días en `/srv/codi/respaldos`). Marca de éxito: `/var/log/codi/limpiar.ok`. |
| Archivos | Evidencias en `/srv/codi/archivos/<cuenta>/` (750 codi; fuera de la web; las entrega `api/archivo.php`). Copia diaria `respaldos/archivos-AAAA-MM-DD.tar.gz` 09:50 UTC, 7 días. |
| Administradores | `sudo -u codi APP_CONFIG=/srv/codi/privado/config.json php /srv/codi/dev/servidor/admin.php <correo> [--quitar]` (la persona ya debe tener cuenta). |
| Pruebas | `ssh fulldi 'bash -s https://tequio.fulldi.com' < pruebas/recorrido.sh` y `… < pruebas/fundaciones.sh` (sólo en simulado: con Pey en producción se niegan a correr; crean y borran cuentas `@codi.test`). |
| Pey | Modo **`produccion`** desde el 12 dic 2026 (autorizó Fernando; respaldo de la configuración anterior en `privado/config.antes-produccion.json`). Llave y secreto movidos de Taro (10 dic 2026). Webhook en el portal: debe apuntar a `https://tequio.fulldi.com/api/webhook_pey.php` (lo cambia Fernando). Volver a simulado: `pey.modo` = `simulado` en la configuración privada. |

## App Android

| | |
|---|---|
| Herramientas | Java 21 (`openjdk-21-jdk-headless`, apt), SDK en `/opt/android-sdk` (cmdline-tools, platforms;android-36, build-tools;36.0.0, platform-tools; licencias del SDK aceptadas el 10 dic 2026), Gradle 8.11.1 en `/opt/gradle`. Instalado el 10 dic 2026 para Codi; los otros proyectos de la máquina no lo usan. |
| Compilar | `ssh fulldi bash /srv/codi/dev/despliegue/compilar-app.sh` (rama `dev` del repo del servidor, en `/srv/codi/compilar`, como `codi`; registro en `/srv/codi/compilar.log`) |
| Publicar | `… compilar-app.sh publicar` → `/srv/codi/apk/` (privado, 700) y luego `bash despliegue/publicar-bridge.sh` desde la PC → canal de DeviceBridge en devapps `/var/lib/devicebridge-apps/codi/` (`<sha12>-codi-<versión>-debug.apk` + `ultima.json`). Proyecto `codi` dado de alta en el gateway (10 dic 2026, sin server ni runner, como fiskea) y vinculado al Galaxy de Fernando. Nunca es descarga pública. Ambos pasos se niegan si versionCode no sube. |
| Firma | Llave de depuración de `codi` en `/srv/codi/.android/debug.keystore` (SHA-256 del certificado 5dc61352…4100ac). Copiarla fuera junto con los respaldos: si se pierde, los teléfonos no aceptan la actualización. |

## Publicar

```
git push servidor dev
ssh fulldi bash /srv/codi/dev/despliegue/desplegar.sh
```
El guion saca el código de la rama, aplica migraciones (con respaldo antes), copia en un paso,
pone dueños y permisos y recarga PHP. Si cambian `despliegue/nginx-*.conf` o `cron-codi`, se
copian a mano a `/etc` (con `nginx -t` antes de recargar).

## Prueba de punta a punta (modo simulado)

```
ssh fulldi 'bash -s https://tequio.fulldi.com' < pruebas/recorrido.sh
```

## Pendientes de entorno (protocolo 05)

- **T25 copia fuera de la máquina**: hoy los respaldos de la base viven en el mismo disco. No
  hay sistema de copia externa en fulldi. ⛔ Fernando (dónde y con qué llave).
- **T28 alguien se entera** si la poda o el respaldo no corren: hoy sólo queda la marca
  `limpiar.ok` y el registro. Pendiente de alerta.
- Cortafuegos, ssh y bloqueo de intentos son de la máquina (endurecida el 10 dic 2026); Codi no
  abrió puertos nuevos (sólo 80/443 de nginx, ya publicados).
