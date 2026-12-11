#!/usr/bin/env python3
"""Fundaciones de EJEMPLO (ficticias) para enseñar el directorio y el mapa. Sólo en modo simulado.

Corre EN el servidor, como root (prende y borra un administrador temporal y marca las fundaciones):
    ssh fulldi 'python3 - https://codi.fulldi.com' < pruebas/ejemplos.py           # siembra (borra las anteriores)
    ssh fulldi 'python3 - https://codi.fulldi.com quitar' < pruebas/ejemplos.py    # sólo las borra

Todo pasa por la API real (registro, CLABE, inscripción, aprobación, proyectos y donativos
simulados). Después se marcan con `ejemplo = 1` y su punto del mapa. Las cuentas usan correos
@ejemplo.codi.test con contraseñas al azar que no se guardan. Con `ejemplo = 1` la fundación sólo
sale con Pey en simulado, nunca recibe con dinero real y no genera comisión.
"""
import http.cookiejar
import json
import random
import secrets
import subprocess
import sys
import urllib.request
import uuid

BASE = sys.argv[1] if len(sys.argv) > 1 else 'https://codi.fulldi.com'
QUITAR = len(sys.argv) > 2 and sys.argv[2] == 'quitar'
DOMINIO = '@ejemplo.codi.test'
FOTOS = '/srv/codi/dev/pruebas/ejemplos-fotos'   # generadas con Seedream 5.5 (fal), 1280x720
# Portada de cada fundación y de cada proyecto (por título), de FOTOS.
FOTO_FUNDACION = {'Comedor Manos Abiertas': 'comedor', 'Semillas de Lectura': 'biblioteca', 'Refugio Huellitas del Norte': 'refugio',
                  'Clínica Corazón Serrano': 'clinica', 'Manglares Vivos': 'manglar', 'Orquesta Infantil Barrio Alto': 'orquesta',
                  'Brigada Costera de Auxilio': 'brigada', 'Casa Nido para la Niñez': 'guarderia', 'Voces por la Inclusión': 'inclusion',
                  'Agua para la Sierra': 'agua', 'Banco de Alimentos Bajío Solidario': 'banco-alimentos', 'Tortugas del Pacífico': 'tortuga'}
FOTO_PROYECTO = {'Estufa industrial nueva': 'estufa', 'Biblioteca en Dzityá': 'biblioteca-nueva', 'Libros en maya': 'libros',
                 'Jornada de esterilización': 'esterilizacion', 'Llantas y servicio de la unidad móvil': 'unidad-movil',
                 'Vivero de 5,000 plántulas': 'vivero', 'Diez violines para el nuevo grupo': 'violin', 'Kits de emergencia para 200 familias': 'kits',
                 'Cocina nueva para la guardería': 'cocina', 'Intérprete de lengua de señas': 'interprete', 'Cisternas para tres escuelas': 'cisternas',
                 'Talleres de mantenimiento': 'talleres', 'Cámara de refrigeración': 'refrigeracion', 'Corral de incubación 2027': 'corral'}
random.seed(20261211)


def sql(q):
    r = subprocess.run(['sudo', '-u', 'codi', 'mysql', 'codi_dev', '-N', '-e', q], capture_output=True, text=True)
    if r.returncode:
        raise SystemExit('SQL falló: ' + r.stderr)
    return r.stdout.strip()


def modo_pey():
    r = subprocess.run(['sudo', '-u', 'codi', 'php', '-r',
                        'echo json_decode(file_get_contents("/srv/codi/privado/config.json"), true)["pey"]["modo"] ?? "simulado";'],
                       capture_output=True, text=True)
    return r.stdout.strip()


def quitar():
    ids = sql(f"SELECT DISTINCT c.id FROM cdi_cuentas c JOIN cdi_miembros m ON m.cuenta_id = c.id JOIN cdi_usuarios u ON u.id = m.usuario_id WHERE u.correo LIKE '%{DOMINIO}'").split()
    for i in ids:
        if i.isdigit():
            subprocess.run(['rm', '-rf', f'/srv/codi/archivos/{i}'])
    sql(f"""DELETE c FROM cdi_cuentas c JOIN cdi_miembros m ON m.cuenta_id = c.id JOIN cdi_usuarios u ON u.id = m.usuario_id WHERE u.correo LIKE '%{DOMINIO}';
            DELETE FROM cdi_usuarios WHERE correo LIKE '%{DOMINIO}';""")
    print(f'Quitadas {len(ids)} cuentas de ejemplo.')


class Cliente:
    def __init__(self):
        self.jar = http.cookiejar.CookieJar()
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))
        self.csrf = ''

    def __call__(self, ruta, datos=None):
        h = {'Origin': BASE, 'Content-Type': 'application/json'}
        if self.csrf:
            h['X-CSRF'] = self.csrf
        cuerpo = json.dumps(datos).encode() if datos is not None else None
        req = urllib.request.Request(BASE + '/api/' + ruta, data=cuerpo, headers=h, method='POST' if datos is not None else 'GET')
        try:
            with self.op.open(req, timeout=30) as r:
                return json.loads(r.read() or b'{}')
        except urllib.error.HTTPError as e:
            return json.loads(e.read() or b'{}') | {'_http': e.code}

    def foto(self, archivo, proyecto=''):
        """Sube una portada (cuerpo = la foto)."""
        with open(f'{FOTOS}/{archivo}.jpg', 'rb') as fh:
            datos = fh.read()
        h = {'Origin': BASE, 'Content-Type': 'image/jpeg', 'X-CSRF': self.csrf}
        req = urllib.request.Request(BASE + '/api/portada_subir.php' + (f'?proyecto={proyecto}' if proyecto else ''), data=datos, headers=h, method='POST')
        try:
            with self.op.open(req, timeout=60) as r:
                return json.loads(r.read() or b'{}')
        except urllib.error.HTTPError as e:
            return {'_http': e.code, 'error': e.read()[:200]}

    def alta(self, nombre):
        correo = f'{nombre}-{secrets.token_hex(4)}{DOMINIO}'
        self('registro.php', {'nombre': nombre, 'correo': correo, 'clave': secrets.token_urlsafe(18), 'canal': 'web'})
        self.csrf = self('yo.php').get('csrf', '')
        return correo


def rfc():
    return ''.join(random.choices('ABCDEFGHJKLMNPRSTUVWXYZ', k=3)) + '%02d%02d%02d' % (random.randint(5, 22), random.randint(1, 12), random.randint(1, 28)) + \
        ''.join(random.choices('ABCDEFGHJKLMNPRSTUVWXYZ0123456789', k=3))


def clabe():
    b = '012180' + ''.join(random.choice('0123456789') for _ in range(11))
    p = [3, 7, 1]
    s = sum((int(c) * p[i % 3]) % 10 for i, c in enumerate(b))
    return b + str((10 - s % 10) % 10)


# nombre, causa, ciudad, estado, lat, lng, descripción, [(proyecto, descripción, meta en pesos, avance 0-1)]
FUNDACIONES = [
    ('Comedor Manos Abiertas', 'asistencia', 'Oaxaca de Juárez', 'Oaxaca', 17.0732, -96.7266,
     'Damos desayuno y comida caliente a 180 personas al día, sobre todo adultos mayores que viven solos y familias jornaleras. Cocinamos con productos de la Central de Abasto y voluntarias del barrio.',
     [('Estufa industrial nueva', 'La estufa actual tiene 14 años y dos quemadores rotos. Con una nueva cocinamos el doble en la mitad del tiempo.', 38000, .72)]),
    ('Semillas de Lectura', 'educacion', 'Mérida', 'Yucatán', 20.9674, -89.5926,
     'Bibliotecas comunitarias en comisarías de Mérida: libros en español y maya, círculos de lectura y tareas acompañadas por las tardes.',
     [('Biblioteca en Dzityá', 'Libreros, 600 libros, tapetes y una lámpara solar para abrir la biblioteca número 7.', 65000, .41),
      ('Libros en maya', 'Imprimir 1,000 ejemplares de cuentos bilingües escritos por niñas y niños de las comisarías.', 42000, .88)]),
    ('Refugio Huellitas del Norte', 'animales', 'Monterrey', 'Nuevo León', 25.6866, -100.3161,
     'Rescatamos perros y gatos de la calle, los esterilizamos, curamos y buscamos familia. Hoy cuidamos a 140 animales.',
     [('Jornada de esterilización', '300 esterilizaciones gratuitas en colonias del poniente con veterinarios voluntarios.', 90000, .55)]),
    ('Clínica Corazón Serrano', 'salud', 'Creel', 'Chihuahua', 27.7517, -107.6356,
     'Consulta médica y medicamentos para comunidades rarámuri de la sierra. Una unidad móvil sube cada semana a seis rancherías.',
     [('Llantas y servicio de la unidad móvil', 'Cuatro llantas todo terreno y el servicio mayor para no dejar de subir en invierno.', 48000, .93)]),
    ('Manglares Vivos', 'ambiente', 'La Paz', 'Baja California Sur', 24.1426, -110.3128,
     'Restauramos manglar en la bahía de La Paz con pescadores de la zona y escuelas: vivero, siembra y monitoreo.',
     [('Vivero de 5,000 plántulas', 'Malla sombra, bolsas, sustrato y el sueldo de dos viveristas durante seis meses.', 120000, .33)]),
    ('Orquesta Infantil Barrio Alto', 'cultura', 'Guadalajara', 'Jalisco', 20.6597, -103.3496,
     'Clases gratuitas de violín, chelo y percusión para 90 niñas y niños del oriente de Guadalajara, tres tardes por semana.',
     [('Diez violines para el nuevo grupo', 'Violines de estudio con estuche, arco y cuerdas de repuesto.', 56000, .64)]),
    ('Brigada Costera de Auxilio', 'desastres', 'Acapulco', 'Guerrero', 16.8531, -99.8237,
     'Voluntarias y voluntarios capacitados en primeros auxilios y rescate que responden en huracanes e inundaciones en la Costa Grande.',
     [('Kits de emergencia para 200 familias', 'Agua, linternas, botiquín, lonas y radio de pilas para colonias junto al río.', 160000, .78)]),
    ('Casa Nido para la Niñez', 'ninez', 'Puebla', 'Puebla', 19.0414, -98.2063,
     'Guardería y acompañamiento escolar para hijas e hijos de madres trabajadoras: comida, tareas y atención psicológica.',
     [('Cocina nueva para la guardería', 'Remodelar la cocina para cumplir con Protección Civil y dar de comer a 60 niños.', 85000, .22)]),
    ('Voces por la Inclusión', 'derechos', 'Ciudad de México', 'Ciudad de México', 19.4326, -99.1332,
     'Asesoría legal gratuita y talleres para personas con discapacidad y sus familias: escuela, empleo y trámites.',
     [('Intérprete de lengua de señas', 'Un año de intérprete en las asesorías de los sábados.', 72000, .47)]),
    ('Agua para la Sierra', 'comunidad', 'San Cristóbal de las Casas', 'Chiapas', 16.7370, -92.6376,
     'Sistemas de captación de lluvia y filtros para escuelas y familias de los Altos de Chiapas, construidos con la comunidad.',
     [('Cisternas para tres escuelas', 'Tres cisternas de 10,000 litros con canaletas y filtro.', 135000, .58),
      ('Talleres de mantenimiento', 'Capacitar a 40 personas para mantener los sistemas que ya existen.', 30000, 1.0)]),
    ('Banco de Alimentos Bajío Solidario', 'asistencia', 'León', 'Guanajuato', 21.1221, -101.6829,
     'Rescatamos alimento que se iba a tirar en mercados y empresas y lo repartimos en despensas a 900 familias al mes.',
     [('Cámara de refrigeración', 'Para rescatar fruta, verdura y lácteos sin que se echen a perder.', 210000, .36)]),
    ('Tortugas del Pacífico', 'ambiente', 'Mazatlán', 'Sinaloa', 23.2494, -106.4111,
     'Protegemos nidos de tortuga golfina en las playas del sur de Sinaloa y enseñamos a escuelas a cuidarlas.',
     [('Corral de incubación 2027', 'Malla, postes, termómetros y guardias nocturnos para la temporada de anidación.', 44000, .81)]),
]


def main():
    if modo_pey() != 'simulado':
        raise SystemExit('Pey no está en modo simulado: las fundaciones de ejemplo sólo se siembran sin dinero real.')
    quitar()
    if QUITAR:
        return
    sql("DELETE FROM cdi_limites WHERE clave LIKE 'registro:%' OR clave LIKE 'donar:%'")
    admin = Cliente()
    correo_admin = admin.alta('admin')
    subprocess.run(['sudo', '-u', 'codi', 'env', 'APP_CONFIG=/srv/codi/privado/config.json', 'php', '/srv/codi/dev/servidor/admin.php', correo_admin],
                   check=True, capture_output=True)
    publico = Cliente()
    for nombre, causa, ciudad, estado, lat, lng, desc, proyectos in FUNDACIONES:
        sql("DELETE FROM cdi_limites WHERE clave LIKE 'registro:%' OR clave LIKE 'donar:%'")
        f = Cliente()
        f.alta('fundacion')
        razon = nombre + ' (ficticia), A.C.'
        r = f('fundacion.php', {'nombre': nombre, 'razon_social': razon, 'rfc': rfc(), 'causa': causa, 'ciudad': ciudad,
                                'estado_mx': estado, 'descripcion': 'Fundación ficticia de ejemplo. ' + desc})
        slug = r['fundacion']['slug']
        f('banco.php', {'uid': str(uuid.uuid4()), 'clabe': clabe(), 'titular': razon, 'tipo': 'BUSINESS'})
        f('simular_pago.php', {'activar_bancos': True})
        ui = str(uuid.uuid4())
        f('cuota_pagar.php', {'uid': ui, 'inscripcion': True})
        f('simular_pago.php', {'uid': ui})
        r = admin('admin_fundaciones.php', {'slug': slug, 'accion': 'aprobar', 'donataria_sat': True})
        if nombre in FOTO_FUNDACION:
            r = f.foto(FOTO_FUNDACION[nombre])
            if 'portada' not in r: print('   portada falló:', r)
        sql(f"UPDATE cdi_fundaciones SET ejemplo = 1, lat = {lat:.5f}, lng = {lng:.5f} WHERE slug = '{slug}'")
        donar = lambda monto, proyecto='': (lambda u: (publico('donar.php', {'slug': slug, 'proyecto': proyecto, 'uid': u, 'tipo': 'qr', 'monto_centavos': monto}),
                                                       f('simular_pago.php', {'uid': u})))(str(uuid.uuid4()))
        for _ in range(random.randint(2, 6)):   # donativos a la fundación en general
            donar(random.choice([10000, 20000, 20000, 50000, 100000, 25000]))
        for titulo, pdesc, meta, avance in proyectos:
            r = f('proyectos.php', {'accion': 'crear', 'uid': str(uuid.uuid4()), 'titulo': titulo, 'descripcion': pdesc, 'meta_centavos': meta * 100})
            ps = next(p['slug'] for p in r['proyectos'] if p['titulo'] == titulo)
            if titulo in FOTO_PROYECTO:
                rf = f.foto(FOTO_PROYECTO[titulo], ps)
                if 'portada' not in rf: print('   portada falló:', rf)
            falta = int(meta * 100 * avance)
            while falta > 0:
                sql("DELETE FROM cdi_limites WHERE clave LIKE 'donar:%'")
                m = min(falta, random.choice([20000, 50000, 50000, 100000, 200000, 500000]))
                donar(m, ps)
                falta -= m
        print(f'  {nombre} ({ciudad}) → /f/{slug}  {r.get("_http", "")}')
    # El administrador temporal no se queda.
    sql(f"""DELETE c FROM cdi_cuentas c JOIN cdi_miembros m ON m.cuenta_id = c.id JOIN cdi_usuarios u ON u.id = m.usuario_id WHERE u.correo = '{correo_admin}';
            DELETE FROM cdi_usuarios WHERE correo = '{correo_admin}';""")
    print(f'{len(FUNDACIONES)} fundaciones de ejemplo sembradas.')


main()
