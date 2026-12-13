'use strict';
// Web de Tequio: directorio público de fundaciones, página para donar y panel de la fundación.
// Habla sólo con /api/*.php; la sesión va en cookie HttpOnly y cada POST con sesión lleva X-CSRF.
// El servidor autoriza todo: esta pantalla sólo esconde.
(() => {
  // Tema: claro por omisión; el oscuro se recuerda en este navegador si la persona lo elige.
  function ponerTema(t) {
    if (t === 'oscuro') document.documentElement.dataset.tema = 'oscuro'; else delete document.documentElement.dataset.tema;
    const b = document.getElementById('btn-tema');
    if (b) { b.textContent = t === 'oscuro' ? '☀' : '☾'; b.setAttribute('aria-label', t === 'oscuro' ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro'); }
  }
  let tema = ''; try { tema = localStorage.getItem('codi-tema') || ''; } catch (_) {}
  ponerTema(tema);
  document.getElementById('btn-tema')?.addEventListener('click', () => {
    tema = tema === 'oscuro' ? '' : 'oscuro'; ponerTema(tema);
    try { if (tema) localStorage.setItem('codi-tema', tema); else localStorage.removeItem('codi-tema'); } catch (_) {}
  });
  // Fundación ficticia de demostración: con Pey en producción su CLABE es la del desarrollador.
  const DEMO_SLUG = 'fundacion-raices-comunitarias';
  const $ = (s) => document.querySelector(s);
  const $$ = (s) => [...document.querySelectorAll(s)];
  const estado = { csrf: '', yo: null, causas: {}, sondeos: {} };
  const pesos = (c) => '$' + (c / 100).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const uid = () => crypto.randomUUID();
  const nombresEstado = { creando: 'Generando…', pendiente: 'Esperando el pago', pagado: 'Recibido', vencido: 'Venció', fallido: 'No se pudo generar', cancelado: 'Cancelado' };
  const fecha = (iso) => iso ? new Date(iso.replace(' ', 'T')).toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' }) : '';
  const el = (tag, props = {}, ...hijos) => { const e = Object.assign(document.createElement(tag), props); e.append(...hijos); return e; };

  function avisar(texto, error = false) {
    const m = $('#mensaje'); m.textContent = texto; m.className = 'mensaje' + (error ? ' error' : ''); m.hidden = false;
    clearTimeout(avisar.t); avisar.t = setTimeout(() => { m.hidden = true; }, 5000);
  }

  async function api(ruta, datos, metodo) {
    const opciones = { method: metodo || (datos ? 'POST' : 'GET'), headers: {}, credentials: 'same-origin' };
    if (datos) { opciones.headers['Content-Type'] = 'application/json'; opciones.body = JSON.stringify(datos); }
    if (opciones.method !== 'GET' && estado.csrf) opciones.headers['X-CSRF'] = estado.csrf;
    const r = await fetch('/api/' + ruta, opciones);
    let j = {}; try { j = await r.json(); } catch (_) {}
    if (r.status === 401 && !/^(login|yo)\.php/.test(ruta)) { estado.yo = null; ir('/entrar'); throw new Error(j.error || 'Entra otra vez.'); }
    if (!r.ok || j.ok === false) throw new Error(j.error || 'Algo falló. Intenta otra vez.');
    return j;
  }

  function centavos(texto) {
    const limpio = String(texto || '').replace(/[$,\s]/g, '');
    if (limpio === '') return 0;
    if (!/^\d+(\.\d{1,2})?$/.test(limpio)) return NaN;
    const [e, d = ''] = limpio.split('.'); return Number(e) * 100 + Number((d + '00').slice(0, 2));
  }
  function enviando(form, si) { for (const b of form.querySelectorAll('button')) b.disabled = si; }
  function pararSondeo(k) { clearInterval(estado.sondeos[k]); delete estado.sondeos[k]; }

  function pintarQR(cont, c) {
    cont.textContent = '';
    if (c.tipo === 'qr' && c.qr_imagen) {
      cont.append(el('img', { alt: 'Código QR de CoDi', src: /^(data:|https:)/.test(c.qr_imagen) ? c.qr_imagen : 'data:image/png;base64,' + c.qr_imagen }));
    } else if (c.tipo === 'qr' && c.qr_texto) {
      // Sin imagen de Pey (o en simulado): se dibuja aquí el QR con el texto CoDi.
      const caja = el('div', { className: 'qr-dibujo' }); cont.append(caja);
      if (window.QRCode) new window.QRCode(caja, { text: c.qr_texto, width: 220, height: 220, correctLevel: window.QRCode.CorrectLevel.M });
      else caja.append(el('pre', { textContent: c.qr_texto }));
      if (c.modo === 'simulado') cont.append(el('p', { className: 'suave chico', textContent: 'QR de prueba: no mueve dinero real.' }));
    } else if (c.tipo === 'push') {
      cont.append(el('p', { textContent: `Te llegó una solicitud de cobro CoDi al celular ••${c.telefono_ult4}. Ábrela en la app de tu banco y autoriza.` }));
    }
  }

  // ---------- Navegación: /  ·  /f/<slug>  ·  /entrar  ·  /panel ----------
  function ir(ruta, sinHistoria) {
    if (!sinHistoria && location.pathname !== ruta) history.pushState(null, '', ruta);
    for (const k of Object.keys(estado.sondeos)) pararSondeo(k);
    const [, primero, segundo] = location.pathname.split('/');
    const vista = primero === 'f' && segundo ? 'fundacion' : primero === 'c' && segundo ? 'campana' : primero === 'entrar' ? 'entrar' : primero === 'panel' ? 'panel' : 'directorio';
    for (const v of ['directorio', 'campana', 'fundacion', 'entrar', 'panel']) $('#v-' + v).hidden = v !== vista;
    $('#btn-entrar').hidden = !!estado.yo || vista === 'entrar';
    $('#btn-panel').hidden = !estado.yo || vista === 'panel';
    $('#btn-salir').hidden = !estado.yo;
    if (vista === 'directorio') { cargarDirectorio(); cargarCampanas(); }
    if (vista === 'campana') cargarCampana(decodeURIComponent(segundo));
    if (vista === 'fundacion') cargarFundacionPublica(decodeURIComponent(segundo), location.pathname.split('/')[3] ? decodeURIComponent(location.pathname.split('/')[3]) : '');
    if (vista === 'panel') { if (!estado.yo) return ir('/entrar'); pestana('fundacion'); }
    window.scrollTo(0, 0);
  }
  window.addEventListener('popstate', () => ir(location.pathname, true));
  document.addEventListener('click', (ev) => {
    const a = ev.target.closest('a[href^="/"]');
    if (a && !a.target && !a.href.includes('/api/')) { ev.preventDefault(); ir(new URL(a.href).pathname); }
  });

  // ---------- Directorio ----------
  function llenarCausas(sel, causas, primera) {
    sel.textContent = '';
    if (primera) sel.append(el('option', { value: '', textContent: primera }));
    for (const [k, v] of Object.entries(causas)) sel.append(el('option', { value: k, textContent: v }));
  }
  // Color por causa: el mismo en la tarjeta y en el punto del mapa.
  const COLORES = { asistencia: '#e07a2f', salud: '#d63b4f', educacion: '#2f6fd6', ninez: '#c84fb0', ambiente: '#2e9b5a', animales: '#a0662f',
    cultura: '#7a4fd6', desastres: '#c2410c', derechos: '#0f8f8f', comunidad: '#b08900', otra: '#6b7280' };
  // Centro aproximado de cada estado: si la fundación no tiene punto propio, se pinta ahí.
  const CENTROS = { 'Aguascalientes': [21.88, -102.29], 'Baja California': [30.84, -115.28], 'Baja California Sur': [25.0, -111.67], 'Campeche': [19.0, -90.37],
    'Chiapas': [16.75, -92.64], 'Chihuahua': [28.63, -106.07], 'Ciudad de México': [19.43, -99.13], 'Coahuila': [27.06, -101.71], 'Colima': [19.24, -103.72],
    'Durango': [24.56, -104.66], 'Estado de México': [19.35, -99.63], 'México': [19.35, -99.63], 'Guanajuato': [21.02, -101.26], 'Guerrero': [17.55, -99.5],
    'Hidalgo': [20.09, -98.76], 'Jalisco': [20.66, -103.35], 'Michoacán': [19.57, -101.71], 'Morelos': [18.68, -99.1], 'Nayarit': [21.75, -104.85],
    'Nuevo León': [25.69, -100.32], 'Oaxaca': [17.07, -96.73], 'Puebla': [19.04, -98.21], 'Querétaro': [20.59, -100.39], 'Quintana Roo': [19.18, -88.48],
    'San Luis Potosí': [22.16, -100.98], 'Sinaloa': [25.17, -107.48], 'Sonora': [29.07, -110.96], 'Tabasco': [17.99, -92.93], 'Tamaulipas': [24.27, -98.84],
    'Tlaxcala': [19.32, -98.24], 'Veracruz': [19.17, -96.13], 'Yucatán': [20.97, -89.62], 'Zacatecas': [22.77, -102.58] };
  const sinAcentos = (t) => String(t || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
  function puntoDe(fu, i) {
    if (fu.lat !== null && fu.lng !== null && fu.lat !== undefined) return [fu.lat, fu.lng];
    const clave = Object.keys(CENTROS).find((k) => sinAcentos(k) === sinAcentos(fu.estado_mx));
    if (!clave) return null;
    const [la, lo] = CENTROS[clave];
    return [la + ((i * 37) % 9 - 4) * 0.04, lo + ((i * 53) % 9 - 4) * 0.04];   // separa un poco las del mismo estado
  }
  const mapa = { m: null, capa: null, fondo: null, puntos: {} };
  function fondoMapa() {
    // Mosaicos de OpenStreetMap (en oscuro se invierten por CSS). Para mucho tráfico hará falta un proveedor propio.
    mapa.fondo = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 18, attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>' }).addTo(mapa.m);
  }
  function pintarMapa(lista) {
    const caja = $('#d-mapa');
    if (typeof L === 'undefined') { caja.hidden = true; return; }   // sin la librería, sólo la lista
    if (!mapa.m) {
      mapa.m = L.map(caja, { scrollWheelZoom: false, zoomSnap: 0.5 }).setView([23.6, -102.5], 4.5);
      fondoMapa();
      mapa.capa = L.layerGroup().addTo(mapa.m);
    }
    mapa.capa.clearLayers(); mapa.puntos = {};
    const limites = [];
    lista.forEach((fu, i) => {
      const p = puntoDe(fu, i); if (!p) return;
      const color = COLORES[fu.causa] || COLORES.otra;
      const pop = el('div', { className: 'pop' },
        el('span', { className: 'suave chico', textContent: fu.causa_nombre + (fu.ciudad ? ' · ' + fu.ciudad : '') }),
        el('b', { textContent: fu.nombre }),
        el('a', { href: '/f/' + fu.slug, className: 'boton-falso', textContent: fu.puede_donar ? 'Ver y donar' : 'Ver' }));
      const m = L.circleMarker(p, { radius: 9, color: '#fff', weight: 2, fillColor: color, fillOpacity: 0.95 }).bindPopup(pop, { closeButton: false }).bindTooltip(fu.nombre);
      m.addTo(mapa.capa); mapa.puntos[fu.slug] = m; limites.push(p);
    });
    caja.hidden = false;
    setTimeout(() => {
      mapa.m.invalidateSize();
      if (limites.length > 1) mapa.m.fitBounds(limites, { padding: [30, 30], maxZoom: 9 });
      else if (limites.length === 1) mapa.m.setView(limites[0], 9);
      else mapa.m.setView([23.6, -102.5], 4.5);
    }, 0);
  }
  function resaltar(slug, si) {
    const m = mapa.puntos[slug]; if (!m) return;
    m.setStyle({ radius: si ? 13 : 9, weight: si ? 3 : 2 }); if (si) m.bringToFront();
  }
  // Tarjeta de proyecto estilo fondeo: foto, fundación, meta y avance.
  function tarjetaProyecto(pr, fu) {
    const color = COLORES[fu.causa] || 'var(--marca)';
    const foto = pr.portada || fu.portada;
    const cab = foto ? el('img', { className: 'foto', src: foto, alt: '', loading: 'lazy' }) : el('div', { className: 'foto sin-foto' });
    const restante = pr.meta_centavos - pr.recibido_centavos;
    const a = el('a', { href: `/f/${fu.slug}/${pr.slug}`, className: 'tarjeta proyecto' }, cab,
      el('div', { className: 'cuerpo' },
        el('span', { className: 'suave chico', textContent: fu.nombre + (fu.ciudad ? ' · ' + fu.ciudad : '') }),
        el('h3', { textContent: pr.titulo }),
        el('div', { className: 'avance grande' }, el('span')),
        el('div', { className: 'cifras' },
          el('span', {}, el('b', { textContent: pesos(pr.recibido_centavos).replace(/\.00$/, '') }), el('small', { textContent: ' de ' + pesos(pr.meta_centavos).replace(/\.00$/, '') })),
          el('b', { className: 'porcentaje', textContent: pr.avance + '%' })),
        el('span', { className: 'suave chico', textContent: `${pr.donativos} donativo(s)` + (pr.avance >= 100 ? ' · ¡Meta alcanzada!' : restante > 0 ? ` · faltan ${pesos(restante).replace(/\.00$/, '')}` : '') }),
        el('span', { className: 'pie-tarjeta' }, el('span', { className: 'marcas' }, ...([]), ...(fu.ejemplo ? [el('span', { className: 'insignia ejemplo', textContent: 'Ejemplo' })] : [])),
          el('span', { className: pr.puede_donar ? 'boton-falso' : 'suave chico', textContent: pr.puede_donar ? 'Donar →' : 'Ver cuentas' }))));
    a.querySelector('.avance span').style.width = Math.min(100, pr.avance) + '%';
    a.style.setProperty('--causa', color);
    return a;
  }
  // La foto se achica en el navegador (lado ≤ 1600 px, menos de 240 KB) y el servidor la vuelve a codificar sin metadatos.
  async function achicarFoto(archivo) {
    const bmp = await createImageBitmap(archivo);
    let lado = 1600, q = 0.85, blob = null;
    for (let i = 0; i < 10; i++) {
      const f = Math.min(1, lado / Math.max(bmp.width, bmp.height));
      const c = el('canvas', { width: Math.round(bmp.width * f), height: Math.round(bmp.height * f) });
      c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
      blob = await new Promise((ok) => c.toBlob(ok, 'image/jpeg', q));
      if (blob && blob.size < 240 * 1024) return blob;
      if (q > 0.6) q -= 0.1; else lado = Math.round(lado * 0.8);
    }
    return blob;
  }
  function controlPortada(actual, proyecto, listo) {
    const vista = el('img', { className: 'foto-portada chica', alt: '', hidden: !actual }); if (actual) vista.src = actual;
    const entrada = el('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp' });
    const etiqueta = el('label', { className: 'chico' }, actual ? 'Cambiar la foto' : 'Subir foto de portada', entrada);
    entrada.addEventListener('change', async () => {
      const f = entrada.files[0]; if (!f) return;
      etiqueta.classList.add('cargando');
      try {
        const cuerpo = await achicarFoto(f);
        const resp = await fetch('/api/portada_subir.php' + (proyecto ? '?proyecto=' + encodeURIComponent(proyecto) : ''),
          { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'image/jpeg', 'X-CSRF': estado.csrf }, body: cuerpo });
        const j = await resp.json().catch(() => ({}));
        if (!resp.ok || j.ok === false) throw new Error(j.error || 'No se pudo subir la foto.');
        vista.src = j.portada; vista.hidden = false; avisar('Foto guardada'); if (listo) listo(j.portada);
      } catch (e) { avisar(e.message || 'No se pudo leer la foto.', true); } finally { etiqueta.classList.remove('cargando'); entrada.value = ''; }
    });
    return el('div', { className: 'control-portada' }, vista, etiqueta);
  }
  async function cargarDirectorio() {
    const f = new FormData($('#f-buscar'));
    const q = new URLSearchParams([...f].filter(([, v]) => v)).toString();
    try {
      const r = await api('directorio.php' + (q ? '?' + q : ''));
      if (!Object.keys(estado.causas).length) { estado.causas = r.causas; llenarCausas($('#f-buscar [name=causa]'), r.causas, 'Todas las causas'); }
      estado.pey_modo = r.pey_modo; $('#modo').hidden = r.pey_modo !== 'simulado';
      const lista = $('#d-lista'); lista.textContent = '';
      for (const fu of r.fundaciones) {
        const marcas = el('span', { className: 'marcas' });
        if (fu.donataria_sat) marcas.append(el('span', { className: 'insignia', textContent: 'Deducible' }));
        if (fu.ejemplo) marcas.append(el('span', { className: 'insignia ejemplo', textContent: 'Ejemplo' }));

        const a = el('a', { href: '/f/' + fu.slug, className: 'tarjeta fundacion' + (fu.portada ? ' con-foto' : '') },
          ...(fu.portada ? [el('img', { className: 'foto', src: fu.portada, alt: '', loading: 'lazy' })] : []),
          el('span', { className: 'causa', textContent: fu.causa_nombre }),
          el('h3', { textContent: fu.nombre }),
          el('span', { className: 'lugar', textContent: [fu.ciudad, fu.estado_mx].filter(Boolean).join(', ') }),
          el('p', { textContent: fu.descripcion.replace(/^Fundación ficticia de ejemplo\. /, '') + (fu.descripcion.length >= 220 ? '…' : '') }),
          el('span', { className: 'pie-tarjeta' }, marcas,
            el('span', { className: fu.puede_donar ? 'boton-falso' : 'suave chico', textContent: fu.puede_donar ? 'Donar →' : 'Sin recibir por ahora' })));
        a.style.setProperty('--causa', COLORES[fu.causa] || COLORES.otra);
        a.addEventListener('mouseenter', () => resaltar(fu.slug, true));
        a.addEventListener('mouseleave', () => resaltar(fu.slug, false));
        lista.append(a);
      }
      $('#d-cuenta').textContent = r.fundaciones.length ? `${r.fundaciones.length} fundación(es) verificada(s)` + (r.fundaciones.some((x) => x.ejemplo) ? ' · las marcadas «Ejemplo» son ficticias, para enseñar Tequio' : '') : '';
      $('#d-vacio').hidden = r.fundaciones.length > 0;
      pintarMapa(r.fundaciones);
      const filtrado = q !== '';
      if (!filtrado) {
        const porSlug = Object.fromEntries(r.fundaciones.map((x) => [x.slug, x]));
        const cont = $('#d-proyectos'); cont.textContent = '';
        for (const pr of r.proyectos || []) cont.append(tarjetaProyecto(pr, { ...pr.fundacion, portada: porSlug[pr.fundacion.slug]?.portada }));
      }
      $('#d-proy-sec').hidden = filtrado || !(r.proyectos || []).length;
    } catch (e) { avisar(e.message, true); }
  }
  // ---------- Campañas especiales: /c/<slug> ----------
  async function cargarCampanas() {
    const cont = $('#d-campanas'); cont.textContent = '';
    try {
      const r = await api('campanas.php');
      for (const c of r.campanas.filter((c) => c.estado === 'activa')) {
        cont.append(el('a', { href: '/c/' + c.slug, className: 'banda-campana' },
          el('span', { className: 'suave chico', textContent: c.tipo_nombre + (c.zona ? ' · ' + c.zona : '') }),
          el('b', { textContent: c.titulo }),
          el('span', { className: 'chico', textContent: `${pesos(c.recibido_centavos)} donados directo a ${c.fundaciones} fundación(es) verificada(s)` })));
      }
    } catch (_) { /* la portada sigue sin campañas */ }
  }
  async function cargarCampana(slug) {
    try {
      const { campana: c } = await api('campanas.php?slug=' + encodeURIComponent(slug));
      document.title = c.titulo + ' · Tequio';
      $('#ca-tipo').textContent = c.tipo_nombre + (c.zona ? ' · ' + c.zona : '') + (c.estado !== 'activa' ? ' · Terminó' : '') + (c.termina_en && c.estado === 'activa' ? ' · hasta el ' + new Date(c.termina_en + 'T12:00').toLocaleDateString('es-MX') : '');
      $('#ca-titulo').textContent = c.titulo;
      $('#ca-desc').textContent = c.descripcion;
      $('#ca-cifras').textContent = `${pesos(c.recibido_centavos)} en ${c.donativos} donativo(s) a ${c.fundaciones} fundación(es)` + (c.sin_comision ? ' · Tequio no cobra comisión en esta campaña' : '');
      const ul = $('#ca-enlaces'); ul.textContent = '';
      for (const e of c.enlaces) {
        let host = ''; try { host = new URL(e.url).host; } catch (_) {}
        ul.append(el('li', {}, el('a', { href: e.url, target: '_blank', rel: 'noopener nofollow', textContent: e.nombre }), el('span', { className: 'suave chico', textContent: ' (' + host + ')' + (e.nota ? ' — ' + e.nota : '') })));
      }
      $('#ca-oficiales').hidden = !c.enlaces.length;
      const lista = $('#ca-proyectos'); lista.textContent = '';
      for (const pr of c.proyectos) {
        const barra = el('span'); const cifras = el('p', { className: 'chico' });
        lista.append(el('a', { href: `/f/${pr.fundacion.slug}/${pr.slug}`, className: 'tarjeta fundacion' },
          el('span', { className: 'suave chico', textContent: pr.fundacion.nombre + (pr.fundacion.ciudad ? ' · ' + pr.fundacion.ciudad : '') + (pr.fundacion.donataria_sat ? ' · Deducible' : '') }),
          el('h2', { textContent: pr.titulo }), el('div', { className: 'avance' }, barra), cifras,
          el('span', { className: pr.puede_donar ? 'boton-falso' : 'suave chico', textContent: pr.puede_donar ? 'Donar' : 'Ver rendición de cuentas' })));
        pintarAvance(barra, cifras, pr);
      }
      $('#ca-vacio').hidden = c.proyectos.length > 0;
    } catch (e) { $('#ca-titulo').textContent = 'No encontramos esa campaña'; $('#ca-desc').textContent = ''; $('#ca-cifras').textContent = ''; $('#ca-tipo').textContent = ''; $('#ca-oficiales').hidden = true; $('#ca-proyectos').textContent = ''; }
  }

  $('#f-buscar').addEventListener('submit', (ev) => { ev.preventDefault(); cargarDirectorio(); });

  // ---------- Página pública de la fundación y donativo ----------
  const don = { slug: '', proyecto: '', monto: 20000, uid: uid() };

  // Evidencias y declaraciones: lo mismo en la página pública y en el panel (con botón de retirar).
  function pintarEvidencias(cont, lista, retirar) {
    const caja = el('div', { className: 'evid' });
    for (const e of lista) {
      const d = el('div', { className: e.estado === 'retirada' ? 'retirada' : '' });
      if (e.archivo && !e.es_pdf) d.append(el('a', { href: e.archivo, target: '_blank', rel: 'noopener' }, el('img', { src: e.archivo, alt: e.titulo, loading: 'lazy' })));
      d.append(el('span', { className: 'etiq', textContent: e.tipo_nombre }), el('b', { textContent: e.titulo }));
      if (e.descripcion) d.append(el('span', { className: 'suave', textContent: e.descripcion }));
      if (e.gasto_centavos !== null) d.append(el('span', { textContent: 'Ampara ' + pesos(e.gasto_centavos) + (e.fecha_gasto ? ' · ' + new Date(e.fecha_gasto + 'T12:00').toLocaleDateString('es-MX') : '') }));
      if (e.archivo && e.es_pdf) d.append(el('a', { href: e.archivo, textContent: 'Descargar PDF' }));
      if (e.url) { let host = ''; try { host = new URL(e.url).host; } catch (_) {} d.append(el('a', { href: e.url, target: '_blank', rel: 'noopener nofollow', textContent: 'Ver video en ' + host })); }
      if (e.estado === 'retirada') d.append(el('span', { className: 'aviso chico', textContent: 'Retirada: ' + e.motivo }));
      d.append(el('span', { className: 'suave chico', textContent: 'Publicada ' + fecha(e.creado_en) }));
      if (retirar && e.estado === 'publica') d.append(el('button', { className: 'secundario', textContent: 'Retirar', onclick: () => retirar(e) }));
      caja.append(d);
    }
    if (!lista.length) caja.append(el('p', { className: 'suave', textContent: 'Todavía no hay evidencias.' }));
    cont.append(caja);
  }
  function pintarDeclaraciones(cont, lista, texto, textos) {
    for (const d of lista) {
      cont.append(el('div', { className: 'declaracion' },
        el('p', { textContent: `${d.nombre}, ${d.cargo}, firmó el ${fecha(d.creado_en)} la declaración bajo protesta de decir verdad (${d.version}).` }),
        el('p', { className: 'chico', textContent: `Recibido a esa fecha: ${pesos(d.recibido_centavos)} · Ejercido: ${pesos(d.ejercido_centavos)} · Evidencias vigentes: ${d.evidencias_n}` + (d.comentario ? ' · ' + d.comentario : '') }),
        el('details', {}, el('summary', { textContent: 'Texto que firmó' }), el('p', { className: 'chico', textContent: (textos && textos[d.version]) || texto }), el('p', { className: 'suave chico', textContent: 'Huella de las evidencias al firmar: ' + d.evidencias_sha256 }))));
    }
  }
  function pintarAvance(barra, cifras, pr) {
    barra.style.width = pr.avance + '%';
    cifras.textContent = `${pesos(pr.recibido_centavos)} de ${pesos(pr.meta_centavos)} (${pr.avance}%) · ${pr.donativos} donativo(s)` +
      (pr.cierra_en ? ' · cierra el ' + new Date(pr.cierra_en + 'T12:00').toLocaleDateString('es-MX') : '') + (pr.estado !== 'activo' ? ' · Cerrado' : '') +
      (pr.gasto_comprobado_centavos ? ' · Comprobado ' + pesos(pr.gasto_comprobado_centavos) : '') + (pr.rendicion_pendiente ? ' · Rendición de cuentas pendiente' : '');
  }

  async function cargarFundacionPublica(slug, proyecto) {
    don.slug = slug; don.proyecto = proyecto || ''; don.uid = uid();
    $('#f-donar').hidden = true; $('#donativo-vivo').hidden = true; $('#fp-pausada').hidden = true;
    $('#fp-proyectos').hidden = true; $('#fp-proyecto').hidden = !proyecto; $('#fp-ficha').hidden = !!proyecto;
    $('#fp-rend').textContent = '';
    try {
      const r = await api('directorio.php?slug=' + encodeURIComponent(slug) + (proyecto ? '&proyecto=' + encodeURIComponent(proyecto) : ''));
      const f = r.fundacion;
      estado.pey_modo = r.pey_modo; $('#modo').hidden = r.pey_modo !== 'simulado';
      $('#fp-volver').textContent = proyecto ? '← ' + f.nombre : '← Todas las fundaciones';
      $('#fp-volver').href = proyecto ? '/f/' + f.slug : '/';
      let puede = f.puede_donar;
      const foto = (proyecto && r.proyecto.portada) || f.portada;
      $('#fp-foto').hidden = !foto; if (foto) $('#fp-foto').src = foto;
      if (proyecto) {
        const pr = r.proyecto;
        document.title = pr.titulo + ' · ' + f.nombre;
        const a = $('#pp-fund'); a.href = '/f/' + f.slug; a.textContent = f.nombre;
        $('#pp-titulo').textContent = pr.titulo; $('#pp-desc').textContent = pr.descripcion;
        pintarAvance($('#pp-barra'), $('#pp-cifras'), pr);
        $('#pp-campana').hidden = !pr.campana;
        if (pr.campana) { const a = $('#pp-campana a'); a.href = '/c/' + pr.campana.slug; a.textContent = (pr.campana.tipo === 'emergencia' ? 'Emergencia: ' : 'Campaña: ') + pr.campana.titulo; }
        puede = pr.puede_donar;
        $('#fp-pausada').textContent = f.puede_donar ? 'Este proyecto ya no está recibiendo donativos.' : 'Esta fundación no está recibiendo donativos por ahora.';
        pintarEvidencias($('#fp-rend'), pr.evidencias); pintarDeclaraciones($('#fp-rend'), pr.declaraciones, pr.declaracion_texto, pr.declaracion_textos);
      } else {
        document.title = f.nombre + ' · Dona con CoDi';
        $('#fp-causa').textContent = f.causa_nombre + (f.ciudad ? ' · ' + f.ciudad + (f.estado_mx ? ', ' + f.estado_mx : '') : '');
        $('#fp-nombre').textContent = f.nombre;
        $('#fp-legal').textContent = f.razon_social + ' · RFC ' + f.rfc;
        $('#fp-sello').hidden = !f.donataria_sat;
        $('#fp-ejemplo').hidden = !f.ejemplo;
        $('#fp-desc').textContent = f.descripcion + (f.recibido_centavos ? `\n\nHa recibido ${pesos(f.recibido_centavos)} en ${f.donativos} donativo(s) por Tequio.` : '');
        const s = $('#fp-sitio'); s.hidden = !f.sitio; if (f.sitio) { s.firstChild.href = f.sitio; s.firstChild.textContent = f.sitio.replace(/^https:\/\//, ''); }
        $('#fp-pausada').textContent = 'Esta fundación no está recibiendo donativos por ahora.';
        const lp = $('#fp-proy-lista'); lp.textContent = '';
        lp.className = 'rejilla proyectos';
        for (const pr of r.proyectos) lp.append(tarjetaProyecto(pr, f));
        $('#fp-proyectos').hidden = !r.proyectos.length;
        pintarEvidencias($('#fp-rend'), r.rendicion.evidencias); pintarDeclaraciones($('#fp-rend'), r.rendicion.declaraciones, r.rendicion.declaracion_texto, r.rendicion.declaracion_textos);
      }
      $('#fp-pausada').hidden = puede; $('#f-donar').hidden = !puede;
      $('#f-donar h2').textContent = proyecto ? 'Donar a este proyecto con CoDi' : 'Donar con CoDi';
      elegirMonto(20000);
      // La solicitud al celular está escondida por ahora (DECISIONES 13 dic 2026): sólo llega si quien
      // dona tiene CoDi activado con su número en la app de su banco. Siempre QR.
      $('input[name=tipo][value=qr]').checked = true;
      $('#l-tel').hidden = true;
      // Aviso de las ficticias: con dinero real sólo recibe la de demostración, y el dinero es del desarrollador.
      const fe = $('#fp-ejemplo'); fe.hidden = !f.ejemplo;
      if (f.ejemplo) fe.textContent = r.pey_modo === 'simulado' ? 'Fundación ficticia de ejemplo para enseñar Tequio. Los donativos son simulados: no se mueve dinero real.'
        : f.puede_donar ? 'Fundación ficticia de demostración para el hackatón. El donativo es REAL: llega por CoDi a la cuenta del desarrollador de Tequio, no a una fundación. Usa montos chicos.'
        : 'Fundación ficticia de ejemplo para enseñar Tequio. No recibe donativos.';
    } catch (e) { $('#fp-ficha').hidden = false; $('#fp-proyecto').hidden = true; $('#fp-foto').hidden = true; $('#fp-nombre').textContent = 'No encontramos esa página'; $('#fp-desc').textContent = ''; $('#fp-legal').textContent = ''; $('#fp-causa').textContent = ''; $('#fp-sello').hidden = true; $('#fp-ejemplo').hidden = true; $('#fp-sitio').hidden = true; }
  }
  function elegirMonto(m) {
    don.monto = m;
    for (const b of $$('.montos button')) b.classList.toggle('activa', Number(b.dataset.monto) === m);
    $('#l-otro').hidden = m !== 0;
  }
  for (const b of $$('.montos button')) b.addEventListener('click', () => elegirMonto(Number(b.dataset.monto)));
  for (const r of $$('input[name=tipo]')) r.addEventListener('change', () => { $('#l-tel').hidden = $('input[name=tipo]:checked').value !== 'push'; });
  $('#f-donar').addEventListener('submit', async (ev) => {
    ev.preventDefault(); const f = ev.target; const d = Object.fromEntries(new FormData(f));
    let monto = don.monto;
    if (monto === 0) { monto = centavos(d.monto); if (Number.isNaN(monto)) return avisar('Escribe un monto válido, por ejemplo 150', true); }
    if (d.tipo === 'push' && monto < 100) return avisar('Para enviarlo a tu celular, escribe el monto (mínimo $1).', true);
    if (d.tipo === 'push' && !/^\d{10}$/.test(d.telefono || '')) return avisar('Escribe tu celular a 10 dígitos.', true);
    enviando(f, true);
    // Pey tarda unos segundos en generar el QR: se enseña que está trabajando para que no parezca congelado.
    $('#f-donar').hidden = true; $('#donativo-vivo').hidden = false; $('#dv-estado').textContent = ''; $('#dv-estado').className = 'estado';
    $('#dv-monto').textContent = 'Donativo de ' + pesos(monto);
    const qr = $('#dv-qr'); qr.textContent = '';
    qr.append(el('div', { className: 'cargando-qr' }, el('div', { className: 'cq-cuadro' }, el('span', { className: 'cq-luz' })),
      el('p', { className: 'cq-texto', textContent: 'Generando tu código CoDi con tu banco…' })));
    try { const r = await api('donar.php', { slug: don.slug, proyecto: don.proyecto, uid: don.uid, tipo: d.tipo, monto_centavos: monto, telefono: d.telefono || '' }); pintarDonativo(r.donativo); }
    catch (e) { avisar(e.message, true); qr.textContent = ''; $('#donativo-vivo').hidden = true; $('#f-donar').hidden = false; } finally { enviando(f, false); }
  });
  function pintarDonativo(c) {
    $('#f-donar').hidden = true; $('#donativo-vivo').hidden = false;
    $('#dv-monto').textContent = c.monto_centavos ? 'Donativo de ' + pesos(c.monto_centavos) : 'Donativo: escribe el monto en tu banco';
    if (c.qr_texto || c.qr_imagen || c.tipo === 'push') pintarQR($('#dv-qr'), c);
    const e = $('#dv-estado');
    e.textContent = c.estado === 'pagado' ? '¡Gracias! Tu donativo llegó a la fundación.' : c.error || nombresEstado[c.estado] || c.estado;
    e.className = 'estado ' + c.estado;
    if (c.estado === 'pagado') $('#dv-qr').textContent = '';
    pararSondeo('donativo');
    if (c.estado === 'pendiente') estado.sondeos.donativo = setInterval(async () => {
      if (document.hidden) return;
      try { const r = await api(`donar.php?slug=${encodeURIComponent(don.slug)}&uid=${don.uid}`); if (r.donativo.estado !== c.estado) pintarDonativo({ ...c, ...r.donativo }); } catch (_) {}
    }, 3000);
  }
  $('#dv-otro').addEventListener('click', () => { pararSondeo('donativo'); don.uid = uid(); $('#f-donar').reset(); $('#l-tel').hidden = true; elegirMonto(20000); $('#donativo-vivo').hidden = true; $('#f-donar').hidden = false; });

  // ---------- Entrar / registrar ----------
  async function sesion() {
    try {
      const yo = await api('yo.php');
      estado.yo = yo; estado.csrf = yo.csrf || '';
      $('#cuenta-nombre').textContent = yo.cuenta.nombre;
      $('#modo').hidden = yo.pey_modo !== 'simulado';
      $('#pest-revisar').hidden = !yo.admin;
    } catch (_) { estado.yo = null; $('#cuenta-nombre').textContent = ''; }
  }
  $('#f-entrar').addEventListener('submit', async (ev) => {
    ev.preventDefault(); const f = ev.target; enviando(f, true);
    try { await api('login.php', { ...Object.fromEntries(new FormData(f)), canal: 'web' }); f.reset(); await sesion(); ir('/panel'); }
    catch (e) { avisar(e.message, true); } finally { enviando(f, false); }
  });
  $('#f-registro').addEventListener('submit', async (ev) => {
    ev.preventDefault(); const f = ev.target; enviando(f, true);
    try { await api('registro.php', { ...Object.fromEntries(new FormData(f)), canal: 'web' }); f.reset(); await sesion(); ir('/panel'); }
    catch (e) { avisar(e.message, true); } finally { enviando(f, false); }
  });
  $('#btn-entrar').addEventListener('click', () => ir('/entrar'));
  $('#btn-panel').addEventListener('click', () => ir('/panel'));
  $('#btn-salir').addEventListener('click', async () => { try { await api('salir.php', {}); } catch (_) {} estado.yo = null; estado.csrf = ''; $('#cuenta-nombre').textContent = ''; ir('/'); });

  // ---------- Panel ----------
  function pestana(nombre) {
    for (const b of $$('#pestanas button')) b.classList.toggle('activa', b.dataset.ir === nombre);
    for (const p of ['fundacion', 'donativos', 'proyectos', 'persona', 'banco', 'revisar']) $('#p-' + p).hidden = p !== nombre;
    const cargas = { fundacion: cargarMiFundacion, proyectos: cargarProyectos, donativos: () => { cargarResumen(); cargarDonativos(); }, banco: cargarBancos, revisar: () => { cargarCampanasAdmin().catch((e) => avisar(e.message, true)); return cargarRevision(); } };
    if (cargas[nombre]) cargas[nombre]().catch((e) => avisar(e.message, true));
  }
  for (const b of $$('#pestanas button')) b.addEventListener('click', () => pestana(b.dataset.ir));

  async function cargarMiFundacion() {
    const r = await api('fundacion.php');
    const f = r.fundacion; const p = r.pasos;
    const sel = $('#f-fundacion [name=causa]'); if (!sel.options.length) llenarCausas(sel, r.causas);
    const form = $('#f-fundacion');
    if (f) for (const k of ['nombre', 'razon_social', 'rfc', 'causa', 'descripcion', 'ciudad', 'estado_mx', 'sitio']) form.elements[k].value = f[k] ?? '';
    const legalFijo = f && !['registro', 'correccion'].includes(f.estado);
    form.elements.razon_social.readOnly = legalFijo; form.elements.rfc.readOnly = legalFijo; $('#legal-fijo').hidden = !legalFijo;

    $('#ef-portada').hidden = !f;
    if (f) { const c = $('#ef-portada-control'); c.textContent = ''; c.append(controlPortada(f.portada, '')); }
    $('#ef-estado').textContent = f ? f.estado_nombre : 'Empieza con los datos de tu fundación';
    $('#ef-motivo').hidden = !(f && f.motivo); $('#ef-motivo').textContent = f ? f.motivo : '';
    const pasos = $('#ef-pasos'); pasos.textContent = '';
    const paso = (hecho, texto) => pasos.append(el('li', { className: hecho ? 'hecho' : '', textContent: (hecho ? '✓ ' : '') + texto }));
    paso(p.perfil, 'Datos de la fundación');
    paso(p.clabe !== 'falta', 'CLABE a nombre de la fundación' + (p.clabe === 'en_revision' ? ' (Banxico la está activando)' : ''));
    paso(p.inscripcion === 'pagada', `Inscripción de ${pesos(r.precios.inscripcion_centavos)} (única)`);
    paso(f && ['aprobada', 'pausada'].includes(f.estado), 'Revisión de Tequio y publicación');
    const acc = $('#ef-acciones'); acc.textContent = '';
    if (p.perfil && p.clabe !== 'falta' && p.inscripcion !== 'pagada') acc.append(el('button', { textContent: `Pagar inscripción de ${pesos(r.precios.inscripcion_centavos)}`, onclick: () => pagarCuota({ inscripcion: true }, 'Inscripción') }));
    if (p.perfil && p.clabe === 'falta') acc.append(el('button', { textContent: 'Registrar la CLABE', onclick: () => pestana('banco') }));
    if (f && f.estado === 'correccion') acc.append(el('button', { textContent: 'Ya corregí: enviar a revisión', onclick: async () => { try { await api('fundacion.php', { accion: 'enviar' }); avisar('Enviada a revisión.'); cargarMiFundacion(); } catch (e) { avisar(e.message, true); } } }));
    const liga = $('#ef-liga'); liga.hidden = !(f && ['aprobada', 'pausada'].includes(f.estado));
    if (f) { liga.lastChild.href = '/f/' + f.slug; liga.lastChild.textContent = location.host + '/f/' + f.slug; estado.miSlug = f.slug; }

    const tb = $('#cuotas-filas'); tb.textContent = '';
    const nomCuota = { pendiente: 'Por pagar', pagada: 'Pagada', vencida: 'Vencida', perdonada: 'Perdonada' };
    for (const c of r.cuotas) {
      const concepto = c.tipo === 'inscripcion' ? 'Inscripción' : `Comisión ${c.periodo} (1% de ${pesos(c.base_centavos)})`;
      const tr = el('tr', {}, el('td', { textContent: concepto }), el('td', { textContent: pesos(c.monto_centavos) }),
        el('td', { textContent: (nomCuota[c.estado] || c.estado) + (c.estado === 'pendiente' && c.vence_en ? ' · antes del ' + new Date(c.vence_en).toLocaleDateString('es-MX') : '') }), el('td'));
      if (['pendiente', 'vencida'].includes(c.estado) && (c.tipo === 'comision' || (p.perfil && p.clabe !== 'falta'))) {
        tr.lastChild.append(el('button', { className: 'secundario', textContent: 'Pagar', onclick: () => pagarCuota(c.tipo === 'inscripcion' ? { inscripcion: true } : { cuota: c.id }, concepto) }));
      }
      tb.append(tr);
    }
    if (!r.cuotas.length) tb.append(el('tr', {}, el('td', { colSpan: 4, className: 'suave', textContent: `Inscripción ${pesos(r.precios.inscripcion_centavos)} y después ${r.precios.comision_porcentaje}% de lo que recibas cada mes. Si no recibes, no pagas.` })));
  }

  async function pagarCuota(datos, titulo) {
    try {
      const r = await api('cuota_pagar.php', { uid: uid(), ...datos });
      const c = r.cobro;
      $('#cuota-viva').hidden = false; $('#qv-titulo').textContent = `${titulo}: ${pesos(c.monto_centavos)}`;
      pintarQR($('#qv-qr'), c);
      const pintaEstado = (x) => { $('#qv-estado').textContent = x.estado === 'pagado' ? 'Pagado. ¡Gracias!' : nombresEstado[x.estado] || x.estado; $('#qv-estado').className = 'estado ' + x.estado; };
      pintaEstado(c);
      $('#qv-simular').hidden = c.modo !== 'simulado';
      $('#qv-simular').onclick = async () => { try { await api('simular_pago.php', { uid: c.uid }); } catch (e) { avisar(e.message, true); } };
      $('#cuota-viva').scrollIntoView({ behavior: 'smooth' });
      pararSondeo('cuota');
      estado.sondeos.cuota = setInterval(async () => {
        const f = await api('fundacion.php').catch(() => null);
        if (!f) return;
        const pagada = datos.inscripcion ? f.pasos.inscripcion === 'pagada' : f.cuotas.some((x) => x.id === datos.cuota && x.estado === 'pagada');
        if (pagada) { pararSondeo('cuota'); pintaEstado({ estado: 'pagado' }); $('#qv-qr').textContent = ''; $('#qv-simular').hidden = true; cargarMiFundacion(); }
      }, 3000);
    } catch (e) { avisar(e.message, true); }
  }

  $('#f-fundacion').addEventListener('submit', async (ev) => {
    ev.preventDefault(); const f = ev.target; enviando(f, true);
    try { await api('fundacion.php', { accion: 'guardar', ...Object.fromEntries(new FormData(f)) }); avisar('Guardado.'); await sesion(); cargarMiFundacion(); }
    catch (e) { avisar(e.message, true); } finally { enviando(f, false); }
  });

  // ---------- Proyectos y rendición de cuentas (panel) ----------
  async function cargarProyectos() {
    if (!estado.miSlug) { try { estado.miSlug = (await api('fundacion.php')).fundacion?.slug; } catch (_) {} }
    const r = await api('proyectos.php');
    $('#pr-atrasada').hidden = !r.rendicion_atrasada;
    $('#pr-atrasada').textContent = r.rendicion_atrasada ? `Rinde cuentas de «${r.rendicion_atrasada}» (evidencias y declaración) para poder abrir otro proyecto.` : '';
    const sel = $('#f-proyecto [name=campana]'); const elegida = sel.value; sel.textContent = '';
    sel.append(el('option', { value: '', textContent: 'Ninguna' }));
    for (const c of r.campanas || []) sel.append(el('option', { value: c.slug, textContent: c.tipo_nombre + ': ' + c.titulo + (c.sin_comision ? ' (sin comisión de Tequio)' : '') }));
    sel.value = elegida; $('#pr-campana').hidden = !(r.campanas || []).length;
    const lista = $('#pr-lista'); lista.textContent = '';
    for (const pr of r.proyectos) {
      const barra = el('span'); const cifras = el('p', { className: 'chico' });
      const t = el('div', { className: 'tarjeta' }, el('h2', { textContent: pr.titulo }), el('div', { className: 'avance' }, barra), cifras);
      if (pr.estado_real !== 'oculto') t.append(controlPortada(pr.portada, pr.slug));
      pintarAvance(barra, cifras, pr);
      if (pr.campana) t.append(el('p', { className: 'chico' }, el('a', { href: '/c/' + pr.campana.slug, className: 'etiq-campana', textContent: 'Campaña: ' + pr.campana.titulo })));
      if (pr.motivo && pr.estado_real !== 'oculto') t.append(el('p', { className: 'aviso chico', textContent: pr.motivo }));
      if (pr.estado_real === 'oculto') t.append(el('p', { className: 'aviso', textContent: 'Tequio ocultó este proyecto: ' + pr.motivo }));
      const fila = el('div', { className: 'fila' });
      if (estado.yo && estado.miSlug && pr.estado_real !== 'oculto') fila.append(el('a', { href: `/f/${estado.miSlug}/${pr.slug}`, textContent: 'Ver página pública' }));
      if (pr.estado === 'activo') fila.append(el('button', { className: 'secundario', textContent: 'Cerrar proyecto', onclick: async () => { if (!confirm('¿Cerrar el proyecto? Ya no recibirá donativos.')) return; try { await api('proyectos.php', { accion: 'cerrar', slug: pr.slug }); cargarProyectos(); } catch (e) { avisar(e.message, true); } } }));
      t.append(fila);
      bloqueRendicion(t, pr.slug, pr.evidencias, pr.declaraciones, pr.declaracion_texto, r.tipos, pr.declaracion_textos);
      lista.append(t);
    }
    const g = $('#pr-general'); g.textContent = '';
    g.append(el('h2', { textContent: 'Rendición de cuentas general de la fundación' }), el('p', { className: 'suave chico', textContent: `Para donativos que no son de un proyecto (recibido en total: ${pesos(r.general.recibido_centavos)}).` }));
    bloqueRendicion(g, '', r.general.evidencias, r.general.declaraciones, r.general.declaracion_texto, r.tipos, r.general.declaracion_textos);
  }

  function bloqueRendicion(cont, proyecto, evidencias, declaraciones, texto, tipos, textos) {
    pintarEvidencias(cont, evidencias, async (e) => {
      const motivo = prompt('¿Por qué la retiras? Se verá en público junto a la evidencia retirada.');
      if (!motivo) return;
      try { await api('evidencia.php', { accion: 'retirar', uid: e.uid, motivo }); cargarProyectos(); } catch (er) { avisar(er.message, true); }
    });
    pintarDeclaraciones(cont, declaraciones, texto, textos);
    // Subir evidencia: archivo (foto o PDF) o enlace de video.
    const tipo = el('select'); for (const [k, v] of Object.entries(tipos)) tipo.append(el('option', { value: k, textContent: v }));
    const titulo = el('input', { maxLength: 120, placeholder: 'Ej. Factura de la lámina' });
    const desc = el('input', { maxLength: 1000, placeholder: 'Opcional' });
    const archivo = el('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp,application/pdf' });
    const url = el('input', { type: 'url', placeholder: 'https://youtube.com/…' });
    const gasto = el('input', { inputMode: 'decimal', placeholder: 'Opcional' });
    const fechaG = el('input', { type: 'date' });
    const lArchivo = el('label', {}, 'Archivo (foto o PDF, hasta 10 MB) ', archivo);
    const lUrl = el('label', { hidden: true }, 'Enlace del video ', url);
    const lGasto = el('div', { className: 'dos' }, el('label', {}, 'Monto que ampara ', gasto), el('label', {}, 'Fecha del gasto ', fechaG));
    tipo.onchange = () => { const v = tipo.value === 'video'; lArchivo.hidden = v; lUrl.hidden = !v; lGasto.hidden = !['factura', 'recibo'].includes(tipo.value); };
    tipo.value = 'foto'; tipo.onchange();
    const subir = el('button', { textContent: 'Publicar evidencia' });
    subir.onclick = async () => {
      if (!titulo.value.trim()) return avisar('Ponle un título.', true);
      const g = gasto.value.trim() ? centavos(gasto.value) : '';
      if (Number.isNaN(g)) return avisar('El monto no es válido.', true);
      subir.disabled = true;
      try {
        if (tipo.value === 'video') {
          await api('evidencia.php', { accion: 'video', uid: uid(), proyecto, titulo: titulo.value, descripcion: desc.value, url: url.value });
        } else {
          const f = archivo.files[0];
          if (!f) throw new Error('Elige el archivo.');
          if (f.size > 10 * 1024 * 1024) throw new Error('El archivo pesa más de 10 MB.');
          const q = new URLSearchParams({ uid: uid(), tipo: tipo.value, proyecto, titulo: titulo.value, descripcion: desc.value, gasto_centavos: g, fecha_gasto: fechaG.value });
          const r = await fetch('/api/evidencia_subir.php?' + q, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': f.type || 'application/octet-stream', 'X-CSRF': estado.csrf }, body: f });
          let j = {}; try { j = await r.json(); } catch (_) {}
          if (!r.ok || j.ok === false) throw new Error(j.error || (r.status === 413 ? 'El archivo es demasiado grande.' : 'No se pudo subir.'));
        }
        avisar('Evidencia publicada.'); cargarProyectos();
      } catch (e) { avisar(e.message, true); } finally { subir.disabled = false; }
    };
    cont.append(el('details', { className: 'subform' }, el('summary', { textContent: 'Agregar evidencia' }),
      el('p', { className: 'suave chico', textContent: 'Es pública. No subas datos personales de otras personas (tacha nombres, teléfonos o RFC de personas físicas) ni fotos donde se reconozca a niñas o niños sin permiso.' }),
      el('label', {}, 'Qué es ', tipo), el('label', {}, 'Título ', titulo), el('label', {}, 'Descripción ', desc), lArchivo, lUrl, lGasto, subir));
    // Declaración bajo protesta (sólo el dueño; el servidor lo valida).
    const nombre = el('input', { maxLength: 120, autocomplete: 'name' });
    const cargo = el('input', { maxLength: 80, placeholder: 'Ej. Presidenta del consejo' });
    const ejercido = el('input', { inputMode: 'decimal', placeholder: '0.00' });
    const coment = el('input', { maxLength: 1000, placeholder: 'Opcional: qué falta por ejercer, cambios, etc.' });
    const acepto = el('input', { type: 'checkbox' });
    const firmar = el('button', { textContent: 'Firmar declaración' });
    firmar.onclick = async () => {
      const ej = centavos(ejercido.value);
      if (Number.isNaN(ej) || !ejercido.value.trim()) return avisar('Escribe cuánto se ha ejercido.', true);
      firmar.disabled = true;
      try { await api('declaracion.php', { uid: uid(), proyecto, nombre: nombre.value, cargo: cargo.value, ejercido_centavos: ej, comentario: coment.value, acepto: acepto.checked }); avisar('Declaración firmada y publicada.'); cargarProyectos(); }
      catch (e) { avisar(e.message, true); } finally { firmar.disabled = false; }
    };
    cont.append(el('details', { className: 'subform' }, el('summary', { textContent: 'Firmar declaración bajo protesta' }),
      el('p', { className: 'chico', textContent: texto }),
      el('label', {}, 'Tu nombre completo ', nombre), el('label', {}, 'Cargo en la fundación ', cargo), el('label', {}, 'Monto ejercido hasta hoy ', ejercido), el('label', {}, 'Comentario ', coment),
      el('label', { className: 'casilla' }, acepto, ' Acepto el texto de la declaración y declaro bajo protesta de decir verdad'), firmar,
      el('p', { className: 'suave chico', textContent: 'Queda pública con la fecha, lo recibido hasta hoy y la huella de las evidencias vigentes. No se puede editar ni borrar; si algo cambia, firma otra.' })));
  }

  let uidProyecto = uid();
  $('#f-proyecto').addEventListener('submit', async (ev) => {
    ev.preventDefault(); const f = ev.target; const d = Object.fromEntries(new FormData(f));
    const meta = centavos(d.meta);
    if (!(meta >= 100000)) return avisar('La meta debe ser de al menos $1,000.', true);
    enviando(f, true);
    try { await api('proyectos.php', { accion: 'crear', uid: uidProyecto, titulo: d.titulo, descripcion: d.descripcion, meta_centavos: meta, cierra_en: d.cierra_en, campana: d.campana || '' }); uidProyecto = uid(); f.reset(); avisar('Proyecto abierto.'); cargarProyectos(); }
    catch (e) { avisar(e.message, true); } finally { enviando(f, false); }
  });

  async function cargarResumen() {
    // Medianoche LOCAL de quien mira, mandada en UTC: el servidor guarda y compara en UTC.
    const medianoche = new Date(); medianoche.setHours(0, 0, 0, 0);
    const hoy = encodeURIComponent(medianoche.toISOString().slice(0, 19) + 'Z');
    const hace30 = encodeURIComponent(new Date(medianoche.getTime() - 29 * 864e5).toISOString().slice(0, 19) + 'Z');
    const [a, b] = await Promise.all([api('cobros.php?desde=' + hoy), api('cobros.php?desde=' + hace30)]);
    $('#r-hoy').textContent = pesos(a.cobrado_centavos); $('#r-mes').textContent = pesos(b.cobrado_centavos);
  }
  async function cargarDonativos() {
    const f = new FormData($('#f-filtros'));
    const q = new URLSearchParams([...f].filter(([, v]) => v)).toString();
    $('#csv').href = '/api/cobros.php?formato=csv' + (q ? '&' + q : '');
    const r = await api('cobros.php' + (q ? '?' + q : ''));
    $('#c-total').textContent = `Recibido con estos filtros: ${pesos(r.cobrado_centavos)} en ${r.pagos} donativo(s).`;
    const tb = $('#c-filas'); tb.textContent = '';
    for (const c of r.cobros) {
      const tr = el('tr', {}, el('td', { textContent: fecha(c.creado_en) }),
        el('td', { textContent: c.pagado_centavos ? pesos(c.pagado_centavos) : c.monto_centavos ? pesos(c.monto_centavos) : 'Libre' }),
        el('td', { textContent: nombresEstado[c.estado] || c.estado }), el('td'));
      if (c.modo === 'simulado' && c.estado === 'pendiente') tr.lastChild.append(el('button', { className: 'secundario', textContent: 'Simular', onclick: async () => { try { await api('simular_pago.php', { uid: c.uid }); cargarDonativos(); cargarResumen(); } catch (e) { avisar(e.message, true); } } }));
      tb.append(tr);
    }
    if (!r.cobros.length) tb.append(el('tr', {}, el('td', { colSpan: 4, className: 'suave', textContent: 'Todavía no hay donativos con estos filtros.' })));
  }
  $('#f-filtros').addEventListener('submit', (ev) => { ev.preventDefault(); cargarDonativos().catch((e) => avisar(e.message, true)); });

  // Cobrar en persona
  let uidCobro = uid();
  for (const r of $$('input[name=tipoc]')) r.addEventListener('change', () => { $('#l-telc').hidden = $('input[name=tipoc]:checked').value !== 'push'; });
  $('#f-cobro').addEventListener('submit', async (ev) => {
    ev.preventDefault(); const f = ev.target; const d = Object.fromEntries(new FormData(f));
    const monto = centavos(d.monto);
    if (Number.isNaN(monto)) return avisar('Escribe un monto válido, por ejemplo 150', true);
    enviando(f, true);
    try { const r = await api('cobro_crear.php', { uid: uidCobro, tipo: d.tipoc, monto_centavos: monto, concepto: d.concepto, telefono: d.telefono || '' }); pintarCobro(r.cobro); }
    catch (e) { avisar(e.message, true); } finally { enviando(f, false); }
  });
  function pintarCobro(c) {
    $('#f-cobro').hidden = true; $('#cobro-vivo').hidden = false;
    $('#cv-monto').textContent = c.monto_centavos ? pesos(c.monto_centavos) : 'Monto libre';
    if (c.estado !== 'pagado') pintarQR($('#cv-qr'), c); else $('#cv-qr').textContent = '';
    const e = $('#cv-estado'); e.textContent = c.error || nombresEstado[c.estado] || c.estado; e.className = 'estado ' + c.estado;
    $('#cv-simular').hidden = !(c.modo === 'simulado' && c.estado === 'pendiente');
    $('#cv-simular').onclick = async () => { try { await api('simular_pago.php', { uid: c.uid }); } catch (er) { avisar(er.message, true); } };
    pararSondeo('cobro');
    if (c.estado === 'pendiente') estado.sondeos.cobro = setInterval(async () => {
      if (document.hidden) return;
      try { const r = await api('cobros.php?uid=' + c.uid); if (r.cobros[0] && r.cobros[0].estado !== c.estado) pintarCobro({ ...c, ...r.cobros[0] }); } catch (_) {}
    }, 3000);
  }
  $('#cv-otro').addEventListener('click', () => { pararSondeo('cobro'); uidCobro = uid(); $('#f-cobro').reset(); $('#l-telc').hidden = true; $('#f-cobro').hidden = false; $('#cobro-vivo').hidden = true; });

  // CLABE
  async function cargarBancos() {
    const r = await api('banco.php');
    const lista = $('#b-lista'); lista.textContent = '';
    const nombres = { ACTIVE: 'Activa', PENDING: 'En revisión de Banxico', ERROR: 'Con error' };
    for (const c of r.cuentas) lista.append(el('div', { className: 'tarjeta', textContent: `${c.alias} · ${c.banco} ••${c.ultimos4} · ${c.titular} — ${nombres[c.estado] || c.estado}` }));
    if (estado.yo && estado.yo.pey_modo === 'simulado' && r.cuentas.some((c) => c.estado === 'PENDING')) {
      lista.append(el('button', { className: 'secundario', textContent: 'Simular que Banxico la activó', onclick: async () => { await api('simular_pago.php', { activar_bancos: true }); cargarBancos(); } }));
    }
  }
  let uidBanco = uid();
  $('#f-banco').addEventListener('submit', async (ev) => {
    ev.preventDefault(); const f = ev.target; enviando(f, true);
    try { await api('banco.php', { uid: uidBanco, ...Object.fromEntries(new FormData(f)) }); uidBanco = uid(); f.reset(); avisar('CLABE registrada. Banxico la revisa.'); cargarBancos(); }
    catch (e) { avisar(e.message, true); } finally { enviando(f, false); }
  });

  // Revisión (sólo administradores; el servidor contesta 404 a cualquier otra persona)
  async function cargarRevision() {
    const sel = $('#f-revisar [name=estado]');
    const r = await api('admin_fundaciones.php?estado=' + encodeURIComponent(sel.value || 'en_revision'));
    if (!sel.options.length) { for (const [k, v] of Object.entries(r.estados)) sel.append(el('option', { value: k, textContent: v })); sel.value = 'en_revision'; }
    const cont = $('#rv-lista'); cont.textContent = '';
    if (!r.fundaciones.length) cont.append(el('p', { className: 'suave', textContent: 'No hay fundaciones en este estado.' }));
    for (const f of r.fundaciones) {
      const motivo = el('input', { placeholder: 'Motivo (se le enseña a la fundación)', maxLength: 500 });
      const sat = el('input', { type: 'checkbox' });
      const accion = (a) => el('button', { className: a === 'aprobar' ? '' : 'secundario', textContent: { aprobar: 'Aprobar', correccion: 'Pedir corrección', rechazar: 'Rechazar', pausar: 'Pausar', reanudar: 'Reanudar' }[a],
        onclick: async () => { try { await api('admin_fundaciones.php', { slug: f.slug, accion: a, motivo: motivo.value, donataria_sat: sat.checked }); avisar('Listo.'); cargarRevision(); } catch (e) { avisar(e.message, true); } } });
      const acciones = { en_revision: ['aprobar', 'correccion', 'rechazar'], correccion: ['rechazar'], aprobada: ['pausar', 'rechazar'], pausada: ['reanudar', 'rechazar'] }[f.estado] || [];
      cont.append(el('div', { className: 'tarjeta' },
        el('h2', { textContent: f.nombre }),
        el('p', { className: 'chico', textContent: `${f.razon_social} · RFC ${f.rfc} · ${f.causa_nombre}` }),
        el('p', { className: 'chico', textContent: `CLABE: ${f.clabe || 'sin registrar'} · Inscripción: ${f.inscripcion} · Debe: ${pesos(f.debe_centavos)} · ${f.correo}` }),
        el('p', { className: 'chico suave', textContent: f.descripcion }),
        f.motivo ? el('p', { className: 'aviso chico', textContent: f.motivo }) : '',
        acciones.includes('aprobar') ? el('label', { className: 'casilla' }, sat, ' Lo vi en el padrón de donatarias autorizadas del SAT') : '',
        acciones.length ? motivo : '',
        el('div', { className: 'fila' }, ...acciones.map(accion))));
    }
  }
  async function cargarCampanasAdmin(r) {
    r = r || await api('admin_campanas.php');
    const cont = $('#cam-lista'); cont.textContent = '';
    const hacer = async (cuerpo) => { try { cargarCampanasAdmin(await api('admin_campanas.php', cuerpo)); avisar('Listo.'); } catch (e) { avisar(e.message, true); } };
    for (const c of r.campanas) {
      const t = el('div', { className: 'tarjeta' },
        el('p', { className: 'suave chico', textContent: `${c.tipo_nombre} · ${c.estado_real}${c.sin_comision ? ' · sin comisión' : ''} · ${pesos(c.recibido_centavos)} en ${c.fundaciones} fundación(es)` }),
        el('h3', {}, el('a', { href: '/c/' + c.slug, textContent: c.titulo })));
      const fila = el('div', { className: 'fila' });
      for (const [acc, txt] of [['cerrar', 'Cerrar'], ['reabrir', 'Reabrir'], ['ocultar', 'Ocultar']]) {
        if ((acc === 'cerrar' && c.estado_real !== 'activa') || (acc === 'reabrir' && c.estado_real === 'activa') || (acc === 'ocultar' && c.estado_real === 'oculta')) continue;
        fila.append(el('button', { className: 'secundario', textContent: txt, onclick: () => hacer({ accion: acc, slug: c.slug }) }));
      }
      t.append(fila);
      const ul = el('ul', { className: 'enlaces' });
      for (const e of c.enlaces) ul.append(el('li', {}, el('a', { href: e.url, target: '_blank', rel: 'noopener nofollow', textContent: e.nombre }), ' ',
        el('button', { className: 'secundario', textContent: 'Quitar', onclick: () => hacer({ accion: 'quitar_enlace', slug: c.slug, id: e.id }) })));
      const nombre = el('input', { maxLength: 120, placeholder: 'Nombre del fondo oficial' });
      const url = el('input', { type: 'url', placeholder: 'https://… (página oficial verificada)' });
      const nota = el('input', { maxLength: 300, placeholder: 'Nota (opcional)' });
      t.append(el('details', { className: 'subform' }, el('summary', { textContent: `Fondos oficiales (${c.enlaces.length})` }), ul,
        el('p', { className: 'suave chico', textContent: 'Sólo la página oficial de la organización o del gobierno, revisada por ti. Es un enlace: Tequio no cobra por ellos.' }),
        nombre, url, nota, el('button', { textContent: 'Agregar enlace', onclick: () => hacer({ accion: 'enlace', slug: c.slug, nombre: nombre.value, url: url.value, nota: nota.value }) })));
      if (c.proyectos.length) {
        const ps = el('ul', { className: 'enlaces' });
        for (const pr of c.proyectos) ps.append(el('li', {}, el('a', { href: `/f/${pr.fundacion.slug}/${pr.slug}`, textContent: `${pr.fundacion.nombre}: ${pr.titulo}` }), ' ',
          el('button', { className: 'secundario', textContent: 'Sacar', onclick: () => { const m = prompt('¿Por qué lo sacas de la campaña? Se le enseña a la fundación.'); if (m) hacer({ accion: 'quitar_proyecto', slug: c.slug, fundacion: pr.fundacion.slug, proyecto: pr.slug, motivo: m }); } })));
        t.append(el('details', { className: 'subform' }, el('summary', { textContent: `Proyectos (${c.proyectos.length})` }), ps));
      }
      cont.append(t);
    }
  }
  $('#f-campana').addEventListener('submit', async (ev) => {
    ev.preventDefault(); const f = ev.target; const d = Object.fromEntries(new FormData(f));
    enviando(f, true);
    try { cargarCampanasAdmin(await api('admin_campanas.php', { accion: 'crear', tipo: d.tipo, titulo: d.titulo, zona: d.zona, descripcion: d.descripcion, termina_en: d.termina_en, sin_comision: !!d.sin_comision })); f.reset(); avisar('Campaña creada.'); }
    catch (e) { avisar(e.message, true); } finally { enviando(f, false); }
  });

  $('#f-revisar').addEventListener('submit', (ev) => { ev.preventDefault(); cargarRevision().catch((e) => avisar(e.message, true)); });

  sesion().then(() => ir(location.pathname, true));
})();
