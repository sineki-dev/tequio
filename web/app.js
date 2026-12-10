'use strict';
// Web de Codi: directorio público de fundaciones, página para donar y panel de la fundación.
// Habla sólo con /api/*.php; la sesión va en cookie HttpOnly y cada POST con sesión lleva X-CSRF.
// El servidor autoriza todo: esta pantalla sólo esconde.
(() => {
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
      cont.append(el('pre', { textContent: 'QR simulado (con dinero real aquí sale la imagen de Banxico):\n' + c.qr_texto }));
    } else if (c.tipo === 'push') {
      cont.append(el('p', { textContent: `Te llegó una solicitud de cobro CoDi al celular ••${c.telefono_ult4}. Ábrela en la app de tu banco y autoriza.` }));
    }
  }

  // ---------- Navegación: /  ·  /f/<slug>  ·  /entrar  ·  /panel ----------
  function ir(ruta, sinHistoria) {
    if (!sinHistoria && location.pathname !== ruta) history.pushState(null, '', ruta);
    for (const k of Object.keys(estado.sondeos)) pararSondeo(k);
    const [, primero, segundo] = location.pathname.split('/');
    const vista = primero === 'f' && segundo ? 'fundacion' : primero === 'entrar' ? 'entrar' : primero === 'panel' ? 'panel' : 'directorio';
    for (const v of ['directorio', 'fundacion', 'entrar', 'panel']) $('#v-' + v).hidden = v !== vista;
    $('#btn-entrar').hidden = !!estado.yo || vista === 'entrar';
    $('#btn-panel').hidden = !estado.yo || vista === 'panel';
    $('#btn-salir').hidden = !estado.yo;
    if (vista === 'directorio') cargarDirectorio();
    if (vista === 'fundacion') cargarFundacionPublica(decodeURIComponent(segundo));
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
  async function cargarDirectorio() {
    const f = new FormData($('#f-buscar'));
    const q = new URLSearchParams([...f].filter(([, v]) => v)).toString();
    try {
      const r = await api('directorio.php' + (q ? '?' + q : ''));
      if (!Object.keys(estado.causas).length) { estado.causas = r.causas; llenarCausas($('#f-buscar [name=causa]'), r.causas, 'Todas las causas'); }
      $('#modo').hidden = r.pey_modo !== 'simulado';
      const lista = $('#d-lista'); lista.textContent = '';
      for (const fu of r.fundaciones) {
        lista.append(el('a', { href: '/f/' + fu.slug, className: 'tarjeta fundacion' },
          el('span', { className: 'suave chico', textContent: fu.causa_nombre + (fu.ciudad ? ' · ' + fu.ciudad : '') }),
          el('h2', { textContent: fu.nombre }),
          el('p', { textContent: fu.descripcion + (fu.descripcion.length >= 220 ? '…' : '') }),
          el('span', { className: fu.puede_donar ? 'boton-falso' : 'suave chico', textContent: fu.puede_donar ? 'Donar' : 'Sin recibir donativos por ahora' })));
      }
      $('#d-vacio').hidden = r.fundaciones.length > 0;
    } catch (e) { avisar(e.message, true); }
  }
  $('#f-buscar').addEventListener('submit', (ev) => { ev.preventDefault(); cargarDirectorio(); });

  // ---------- Página pública de la fundación y donativo ----------
  const don = { slug: '', monto: 20000, uid: uid() };
  async function cargarFundacionPublica(slug) {
    don.slug = slug; don.uid = uid();
    $('#f-donar').hidden = true; $('#donativo-vivo').hidden = true; $('#fp-pausada').hidden = true;
    try {
      const { fundacion: f, pey_modo } = await api('directorio.php?slug=' + encodeURIComponent(slug));
      $('#modo').hidden = pey_modo !== 'simulado';
      document.title = f.nombre + ' · Dona con CoDi';
      $('#fp-causa').textContent = f.causa_nombre + (f.ciudad ? ' · ' + f.ciudad + (f.estado_mx ? ', ' + f.estado_mx : '') : '');
      $('#fp-nombre').textContent = f.nombre;
      $('#fp-legal').textContent = f.razon_social + ' · RFC ' + f.rfc;
      $('#fp-sello').hidden = !f.donataria_sat;
      $('#fp-desc').textContent = f.descripcion;
      const s = $('#fp-sitio'); s.hidden = !f.sitio; if (f.sitio) { s.firstChild.href = f.sitio; s.firstChild.textContent = f.sitio.replace(/^https:\/\//, ''); }
      $('#fp-pausada').hidden = f.puede_donar; $('#f-donar').hidden = !f.puede_donar;
      elegirMonto(20000);
    } catch (e) { $('#fp-nombre').textContent = 'No encontramos esa fundación'; $('#fp-desc').textContent = ''; $('#fp-legal').textContent = ''; $('#fp-causa').textContent = ''; $('#fp-sello').hidden = true; $('#fp-sitio').hidden = true; }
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
    try { const r = await api('donar.php', { slug: don.slug, uid: don.uid, tipo: d.tipo, monto_centavos: monto, telefono: d.telefono || '' }); pintarDonativo(r.donativo); }
    catch (e) { avisar(e.message, true); } finally { enviando(f, false); }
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
    for (const p of ['fundacion', 'donativos', 'persona', 'banco', 'revisar']) $('#p-' + p).hidden = p !== nombre;
    const cargas = { fundacion: cargarMiFundacion, donativos: () => { cargarResumen(); cargarDonativos(); }, banco: cargarBancos, revisar: cargarRevision };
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

    $('#ef-estado').textContent = f ? f.estado_nombre : 'Empieza con los datos de tu fundación';
    $('#ef-motivo').hidden = !(f && f.motivo); $('#ef-motivo').textContent = f ? f.motivo : '';
    const pasos = $('#ef-pasos'); pasos.textContent = '';
    const paso = (hecho, texto) => pasos.append(el('li', { className: hecho ? 'hecho' : '', textContent: (hecho ? '✓ ' : '') + texto }));
    paso(p.perfil, 'Datos de la fundación');
    paso(p.clabe !== 'falta', 'CLABE a nombre de la fundación' + (p.clabe === 'en_revision' ? ' (Banxico la está activando)' : ''));
    paso(p.inscripcion === 'pagada', `Inscripción de ${pesos(r.precios.inscripcion_centavos)} (única)`);
    paso(f && ['aprobada', 'pausada'].includes(f.estado), 'Revisión de Codi y publicación');
    const acc = $('#ef-acciones'); acc.textContent = '';
    if (p.perfil && p.clabe !== 'falta' && p.inscripcion !== 'pagada') acc.append(el('button', { textContent: `Pagar inscripción de ${pesos(r.precios.inscripcion_centavos)}`, onclick: () => pagarCuota({ inscripcion: true }, 'Inscripción') }));
    if (p.perfil && p.clabe === 'falta') acc.append(el('button', { textContent: 'Registrar la CLABE', onclick: () => pestana('banco') }));
    if (f && f.estado === 'correccion') acc.append(el('button', { textContent: 'Ya corregí: enviar a revisión', onclick: async () => { try { await api('fundacion.php', { accion: 'enviar' }); avisar('Enviada a revisión.'); cargarMiFundacion(); } catch (e) { avisar(e.message, true); } } }));
    const liga = $('#ef-liga'); liga.hidden = !(f && ['aprobada', 'pausada'].includes(f.estado));
    if (f) { liga.lastChild.href = '/f/' + f.slug; liga.lastChild.textContent = location.host + '/f/' + f.slug; }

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
  $('#f-revisar').addEventListener('submit', (ev) => { ev.preventDefault(); cargarRevision().catch((e) => avisar(e.message, true)); });

  sesion().then(() => ir(location.pathname, true));
})();
