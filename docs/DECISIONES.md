# Decisiones del producto

Cada decisión con **fecha** y quién la tomó. La más nueva manda; si reemplaza a otra, se dice
cuál. No se borran: se marcan como reemplazadas.

## 10 dic 2026 — La app nace con el motor de Sineki
Base lógica del motor v1.6: núcleo + segmentos en packs, todo en el binario y prendido desde el
servidor, local primero, roles por lista blanca, actualizaciones en seis capas.

## 10 dic 2026 — Fernando: «fondeadora» CoDi que reemplaza a Taro
- **Reemplaza a Taro** (Hackatón México 2026): «ya no será Taro». Taro no se borra; su servicio
  `taro-dev` se apaga y su código queda en `/srv/taro` y en `B:\Apps\HACKATON\taro`.
- **Web y app móvil**, montada en el server Ubuntu **fulldi** desde el primer día.

## 10 dic 2026 — Fernando: proveedor Pey
«Será con infra de Pey, ya me aprobaron la cuenta bancaria.» La API de Pey genera los mensajes
de cobro CoDi (QR y push) y avisa por webhook. Sin sandbox: se prueba en producción con $0.01.

## 10 dic 2026 — Fernando: cobros SIN custodia
Codi genera el cobro CoDi y concilia; **el dinero va directo del banco de quien paga a la CLABE
de la cuenta**. Codi no guarda saldos de nadie (el saldo que se ve es informativo: lo cobrado).
Por qué: custodiar fondos de usuarios es actividad de IFPE (Ley Fintech art. 22, sin umbral de
monto) y hacerlo sin autorización tiene pena de prisión (art. 124). Opciones descartadas por
ahora: fondear préstamos (crowdfunding/SOFOM) y monedero con saldo (IFPE o socio regulado).

## 10 dic 2026 — Fernando: nombre provisional «Codi» en codi.fulldi.com
«Fondeadora» es el nombre corto de una SOFIPO que ya participa en el SPEI: no se usa. El
nombre definitivo y el dominio los decide Fernando después. Ojo: «CoDi» es la marca de Banxico;
el nombre final no debe sugerir que la app es de Banxico ni una entidad autorizada
(Ley Fintech art. 129).

## 10 dic 2026 — Fernando: se reusa la llave de Pey de Taro
La llave y el secreto del webhook de Taro se movieron (sin imprimirlos) a la configuración
privada de Codi; `taro-dev` se apaga. **Codi arranca en modo simulado**: pasar a producción
(dinero real) lo autoriza Fernando, después de apuntar el webhook de esa llave en el portal de
Pey a `https://codi.fulldi.com/api/webhook_pey.php` y de la prueba de $0.01.
