#!/usr/bin/env python3
"""Cuenta de DEMOSTRACIÓN para presentar Tequio: una fundación ficticia con sus proyectos, donativos
simulados, evidencias y declaración, a la que se entra con un correo y contraseña fijos.

Corre EN el servidor, como root, sólo con Pey en modo simulado (reusa las piezas de ejemplos.py):
    ssh fulldi 'python3 - https://tequio.fulldi.com' < pruebas/demo.py > credenciales-demo.txt
Imprime el correo y la contraseña (guárdalos fuera del repo). Cada corrida borra la demo anterior y la
vuelve a sembrar con una contraseña nueva. La fundación queda con `ejemplo = 1`: se ve marcada como
ficticia y nunca recibe dinero real.
"""
import secrets
import uuid

CORREO = 'demo@demo.codi.test'
FUNDACION = ('Fundación Raíces Comunitarias', 'comunidad', 'Oaxaca de Juárez', 'Oaxaca', 17.0606, -96.7253,
             'Acompañamos a comunidades de los Valles Centrales a resolver lo que les hace falta: agua, cocina y espacios '
             'para la niñez, con tequio y cuentas claras.')
PROYECTOS = [  # título, descripción, meta en pesos, avance, foto de portada, evidencia (foto, título, concepto, parte)
    ('Cocina comunitaria en San Martín', 'Estufa industrial, tarja y mesas para la cocina donde comen 80 niñas y niños.', 38000, .72,
     'estufa', ('ev-estufa', 'La estufa nueva ya funciona', 'Estufa industrial de 6 quemadores', .9)),
    ('Tinacos para la escuela de Teotitlán', 'Dos tinacos de 2,500 litros y su instalación para que no falte agua en la primaria.', 26000, .45,
     'cisternas', ('ev-cisternas', 'Llegaron los tinacos', 'Tinacos de 2,500 litros', .6)),
]

src = open('/srv/codi/dev/pruebas/ejemplos.py', encoding='utf-8').read().replace('\nmain()\n', '\n')
exec(compile(src, 'ejemplos.py', 'exec'))   # Cliente, sql, modo_pey, rfc, clabe, pdf_ficticio, FOTOS, BASE
random.seed()   # ejemplos.py fija la semilla: aquí el RFC y la CLABE no deben repetir los de los ejemplos


def demo():
    if modo_pey() != 'simulado':
        raise SystemExit('Pey no está en modo simulado: la demo sólo se siembra sin dinero real.')
    sql(f"""DELETE c FROM cdi_cuentas c JOIN cdi_miembros m ON m.cuenta_id = c.id JOIN cdi_usuarios u ON u.id = m.usuario_id WHERE u.correo = '{CORREO}';
            DELETE FROM cdi_usuarios WHERE correo = '{CORREO}';""")
    sql("DELETE FROM cdi_limites WHERE clave LIKE 'registro:%' OR clave LIKE 'donar:%' OR clave LIKE 'entrar:%'")
    admin = Cliente()
    correo_admin = admin.alta('admin')
    subprocess.run(['sudo', '-u', 'codi', 'env', 'APP_CONFIG=/srv/codi/privado/config.json', 'php', '/srv/codi/dev/servidor/admin.php', correo_admin],
                   check=True, capture_output=True)
    clave = secrets.token_urlsafe(9)
    f = Cliente()
    r = f('registro.php', {'nombre': 'Laura Méndez (demo)', 'correo': CORREO, 'clave': clave, 'canal': 'web'})
    if r.get('_http'):
        raise SystemExit(f'registro falló: {r}')
    f.csrf = f('yo.php').get('csrf', '')
    nombre, causa, ciudad, estado, lat, lng, desc = FUNDACION
    razon = nombre + ' (ficticia), A.C.'
    r = f('fundacion.php', {'nombre': nombre, 'razon_social': razon, 'rfc': rfc(), 'causa': causa, 'ciudad': ciudad,
                            'estado_mx': estado, 'descripcion': 'Fundación ficticia para la demostración. ' + desc})
    if 'fundacion' not in r:
        raise SystemExit(f'perfil falló: {r}')
    slug = r['fundacion']['slug']
    f('banco.php', {'uid': str(uuid.uuid4()), 'clabe': clabe(), 'titular': razon, 'tipo': 'BUSINESS'})
    f('simular_pago.php', {'activar_bancos': True})
    ui = str(uuid.uuid4())
    f('cuota_pagar.php', {'uid': ui, 'inscripcion': True})
    f('simular_pago.php', {'uid': ui})
    admin('admin_fundaciones.php', {'slug': slug, 'accion': 'aprobar', 'donataria_sat': True})
    f.foto('agua')
    sql(f"UPDATE cdi_fundaciones SET ejemplo = 1, lat = {lat:.5f}, lng = {lng:.5f} WHERE slug = '{slug}'")
    publico = Cliente()

    def donar(monto, proyecto=''):
        sql("DELETE FROM cdi_limites WHERE clave LIKE 'donar:%'")
        u = str(uuid.uuid4())
        publico('donar.php', {'slug': slug, 'proyecto': proyecto, 'uid': u, 'tipo': 'qr', 'monto_centavos': monto})
        f('simular_pago.php', {'uid': u})

    for m in (20000, 50000, 10000, 100000):
        donar(m)
    for titulo, pdesc, meta, avance, portada, (foto, tfoto, concepto, parte) in PROYECTOS:
        r = f('proyectos.php', {'accion': 'crear', 'uid': str(uuid.uuid4()), 'titulo': titulo, 'descripcion': pdesc, 'meta_centavos': meta * 100})
        ps = next(p['slug'] for p in r['proyectos'] if p['titulo'] == titulo)
        f.foto(portada, ps)
        falta = int(meta * 100 * avance)
        for m in [500000, 200000, 100000, 50000, 50000, 20000] * 10:
            if falta <= 0:
                break
            donar(min(m, falta), ps)
            falta -= m
        with open(f'{FOTOS}/{foto}.jpg', 'rb') as fh:
            f.evidencia(fh.read(), 'image/jpeg', tipo='foto', proyecto=ps, titulo=tfoto)
        gasto = int(meta * 100 * avance * parte) // 100 * 100
        f.evidencia(pdf_ficticio(concepto, gasto / 100), 'application/pdf', tipo='factura', proyecto=ps,
                    titulo=f'Factura de ejemplo: {concepto}', gasto_centavos=gasto, fecha_gasto='2026-12-05')
        if avance > .5:
            f('declaracion.php', {'uid': str(uuid.uuid4()), 'proyecto': ps, 'nombre': 'Laura Méndez Ruiz (ficticia)', 'cargo': 'Presidenta',
                                  'ejercido_centavos': gasto, 'comentario': 'Declaración de demostración.', 'acepto': True})
    sql(f"""DELETE c FROM cdi_cuentas c JOIN cdi_miembros m ON m.cuenta_id = c.id JOIN cdi_usuarios u ON u.id = m.usuario_id WHERE u.correo = '{correo_admin}';
            DELETE FROM cdi_usuarios WHERE correo = '{correo_admin}';""")
    print('Cuenta de demostración de Tequio (fundación ficticia, sólo modo simulado)')
    print(f'Entrar en: {BASE}/entrar')
    print(f'Correo: {CORREO}')
    print(f'Contraseña: {clave}')
    print(f'Página pública: {BASE}/f/{slug}')


demo()
