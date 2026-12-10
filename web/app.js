'use strict';
// Panel web de Codi. Habla sólo con /api/*.php; la sesión va en cookie HttpOnly y cada POST lleva X-CSRF.
// El servidor autoriza todo: esta pantalla sólo esconde.
(() => {
  const $ = (s) => document.querySelector(s);
  const estado = { csrf: '', yo: null, cobroVivo: null, sondeo: null };
  const pesos = (c) => '$' + (c / 100).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const uid = () => crypto.randomUUID();
  const nombresEstado = { creando: 'Generando…', pendiente: 'Esperando la aportación', pagado: 'Aportado', vencido: 'Venció', fallido: 'No se pudo generar', cancelado: 'Cancelado' };

  function avisar(texto, error = false) {
    const m = $('#mensaje'); m.textContent = texto; m.className = 'mensaje' + (error ? ' error' : ''); m.hidden = false;
    clearTimeout(avisar.t); avisar.t = setTimeout(() => { m.hidden = true; }, 4000);
  }

  async function api(ruta, datos, metodo) {
    const opciones = { method: metodo || (datos ? 'POST' : 'GET'), headers: {}, credentials: 'same-origin' };
    if (datos) { opciones.headers['Content-Type'] = 'application/json'; opciones.body = JSON.stringify(datos); }
    if (opciones.method !== 'GET' && estado.csrf) opciones.headers['X-CSRF'] = estado.csrf;
    const r = await fetch('/api/' + ruta, opciones);
    let j = {}; try { j = await r.json(); } catch (_) {}
    if (r.status === 401 && ruta !== 'login.php') { mostrar('entrar'); throw new Error(j.error || 'Entra otra vez.'); }
    if (!r.ok || j.ok === false) throw new Error(j.error || 'Algo falló. Intenta otra vez.');
    return j;
  }

  function mostrar(vista) {
    $('#v-entrar').hidden = vista !== 'entrar';
    $('#v-inicio').hidden = vista !== 'inicio';
    $('#btn-salir').hidden = vista !== 'inicio';
  }

  function pestana(nombre) {
    for (const b of document.querySelectorAll('.pestanas button')) b.classList.toggle('activa', b.dataset.ir === nombre);
    for (const p of ['cobrar', 'cobros', 'banco']) $('#p-' + p).hidden = p !== nombre;
    if (nombre === 'cobros') cargarCobros();
    if (nombre === 'banco') cargarBancos();
  }

  async function arrancar() {
    try {
      const yo = await api('yo.php');
      estado.yo = yo; estado.csrf = yo.csrf || '';
      $('#cuenta-nombre').textContent = yo.cuenta.nombre;
      const modo = $('#modo'); modo.hidden = yo.pey_modo !== 'simulado'; modo.textContent = 'Modo de prueba: sin dinero real';
      mostrar('inicio'); pestana('cobrar'); cargarResumen(); cargarBancos(true);
    } catch (_) { mostrar('entrar'); }
  }

  async function cargarResumen() {
    // Medianoche LOCAL de quien mira, mandada en UTC: el servidor guarda y compara en UTC.
    const medianoche = new Date(); medianoche.setHours(0, 0, 0, 0);
    const hoy = encodeURIComponent(medianoche.toISOString().slice(0, 19) + 'Z');
    const hace30 = encodeURIComponent(new Date(medianoche.getTime() - 29 * 864e5).toISOString().slice(0, 19) + 'Z');
    const [a, b] = await Promise.all([api('cobros.php?desde=' + hoy), api('cobros.php?desde=' + hace30)]);
    $('#r-hoy').textContent = pesos(a.cobrado_centavos); $('#r-mes').textContent = pesos(b.cobrado_centavos);
  }

  async function cargarBancos(soloAviso) {
    const r = await api('banco.php');
    const activa = r.cuentas.some((c) => c.estado === 'ACTIVE');
    const av = $('#aviso-banco');
    av.hidden = activa;
    av.textContent = r.cuentas.length ? 'Tu CLABE está en revisión de Banxico (hasta 5 días hábiles).' : 'Registra tu CLABE en «Mi CLABE» para recibir las aportaciones.';
    if (soloAviso) return;
    const lista = $('#b-lista'); lista.textContent = '';
    for (const c of r.cuentas) {
      const d = document.createElement('div'); d.className = 'tarjeta';
      const nombres = { ACTIVE: 'Activa', PENDING: 'En revisión de Banxico', ERROR: 'Con error' };
      d.textContent = `${c.alias} · ${c.banco} ••${c.ultimos4} · ${c.titular} — ${nombres[c.estado] || c.estado}`;
      lista.append(d);
    }
    if (estado.yo && estado.yo.pey_modo === 'simulado' && r.cuentas.some((c) => c.estado === 'PENDING')) {
      const b = document.createElement('button'); b.className = 'secundario'; b.textContent = 'Simular que Banxico la activó';
      b.onclick = async () => { await api('simular_pago.php', { activar_bancos: true }); cargarBancos(); };
      lista.append(b);
    }
  }

  async function cargarCobros() {
    const f = new FormData($('#f-filtros'));
    const q = new URLSearchParams([...f].filter(([, v]) => v)).toString();
    $('#csv').href = '/api/cobros.php?formato=csv' + (q ? '&' + q : '');
    const r = await api('cobros.php' + (q ? '?' + q : ''));
    $('#c-total').textContent = `Recibido en estos filtros: ${pesos(r.cobrado_centavos)} en ${r.pagos} aportación(es).`;
    const tb = $('#c-filas'); tb.textContent = '';
    for (const c of r.cobros) {
      const tr = document.createElement('tr');
      for (const v of [new Date(c.creado_en).toLocaleString('es-MX', { dateStyle: 'short', timeStyle: 'short' }), c.concepto,
                       c.monto_centavos ? pesos(c.monto_centavos) : 'Libre', nombresEstado[c.estado] || c.estado]) {
        const td = document.createElement('td'); td.textContent = v; tr.append(td);
      }
      tb.append(tr);
    }
  }

  function pintarCobro(c) {
    estado.cobroVivo = c;
    $('#f-cobro').hidden = true; $('#cobro-vivo').hidden = false;
    $('#cv-monto').textContent = c.monto_centavos ? pesos(c.monto_centavos) : 'Monto libre';
    $('#cv-concepto').textContent = c.concepto + (c.tipo === 'push' ? ` · enviado al celular ••${c.telefono_ult4}` : '');
    const qr = $('#cv-qr'); qr.textContent = '';
    if (c.tipo === 'qr' && c.qr_imagen) {
      const img = document.createElement('img'); img.alt = 'Código QR de CoDi';
      img.src = /^(data:|https:)/.test(c.qr_imagen) ? c.qr_imagen : 'data:image/png;base64,' + c.qr_imagen; qr.append(img);
    } else if (c.tipo === 'qr' && c.qr_texto) {
      const pre = document.createElement('pre'); pre.textContent = 'QR simulado (en producción aquí sale la imagen de Banxico):\n' + c.qr_texto; qr.append(pre);
    }
    const e = $('#cv-estado'); e.textContent = c.error || nombresEstado[c.estado] || c.estado; e.className = 'estado ' + c.estado;
    $('#cv-simular').hidden = !(c.modo === 'simulado' && c.estado === 'pendiente');
    clearInterval(estado.sondeo);
    if (c.estado === 'pendiente') estado.sondeo = setInterval(revisarCobro, 3000);
    if (c.estado === 'pagado') cargarResumen();
  }

  async function revisarCobro() {
    if (!estado.cobroVivo || document.hidden) return;
    try { const r = await api('cobros.php?uid=' + estado.cobroVivo.uid); if (r.cobros[0] && r.cobros[0].estado !== estado.cobroVivo.estado) pintarCobro({ ...estado.cobroVivo, ...r.cobros[0] }); } catch (_) {}
  }

  function centavos(texto) {
    const limpio = String(texto).replace(/[$,\s]/g, '');
    if (!/^\d+(\.\d{1,2})?$/.test(limpio)) return NaN;
    const [e, d = ''] = limpio.split('.'); return Number(e) * 100 + Number((d + '00').slice(0, 2));
  }

  function enviando(form, si) { for (const b of form.querySelectorAll('button')) b.disabled = si; }

  $('#f-entrar').addEventListener('submit', async (ev) => {
    ev.preventDefault(); const f = ev.target; enviando(f, true);
    try { const d = Object.fromEntries(new FormData(f)); await api('login.php', { ...d, canal: 'web' }); f.reset(); arrancar(); }
    catch (e) { avisar(e.message, true); } finally { enviando(f, false); }
  });
  $('#f-registro').addEventListener('submit', async (ev) => {
    ev.preventDefault(); const f = ev.target; enviando(f, true);
    try { const d = Object.fromEntries(new FormData(f)); await api('registro.php', { ...d, canal: 'web' }); f.reset(); arrancar(); }
    catch (e) { avisar(e.message, true); } finally { enviando(f, false); }
  });
  $('#btn-salir').addEventListener('click', async () => { try { await api('salir.php', {}); } catch (_) {} estado.csrf = ''; mostrar('entrar'); });
  for (const b of document.querySelectorAll('.pestanas button')) b.addEventListener('click', () => pestana(b.dataset.ir));
  for (const r of document.querySelectorAll('input[name=tipo]')) r.addEventListener('change', () => { $('#l-tel').hidden = $('input[name=tipo]:checked').value !== 'push'; });

  // Un uid por intento de cobro: si el botón se aprieta dos veces o la red reintenta, el servidor devuelve el mismo cobro.
  let uidCobro = uid();
  $('#f-cobro').addEventListener('submit', async (ev) => {
    ev.preventDefault(); const f = ev.target; const d = Object.fromEntries(new FormData(f));
    const monto = centavos(d.monto);
    if (!(monto > 0)) return avisar('Escribe un monto válido, por ejemplo 85.50', true);
    enviando(f, true);
    try { const r = await api('cobro_crear.php', { uid: uidCobro, tipo: d.tipo, monto_centavos: monto, concepto: d.concepto, telefono: d.telefono || '' }); pintarCobro(r.cobro); }
    catch (e) { avisar(e.message, true); } finally { enviando(f, false); }
  });
  $('#cv-otro').addEventListener('click', () => { clearInterval(estado.sondeo); estado.cobroVivo = null; uidCobro = uid(); $('#f-cobro').reset(); $('#l-tel').hidden = true; $('#f-cobro').hidden = false; $('#cobro-vivo').hidden = true; });
  $('#cv-simular').addEventListener('click', async () => {
    try { await api('simular_pago.php', { uid: estado.cobroVivo.uid }); await revisarCobro(); } catch (e) { avisar(e.message, true); }
  });
  $('#f-filtros').addEventListener('submit', (ev) => { ev.preventDefault(); cargarCobros().catch((e) => avisar(e.message, true)); });
  let uidBanco = uid();
  $('#f-banco').addEventListener('submit', async (ev) => {
    ev.preventDefault(); const f = ev.target; enviando(f, true);
    try { await api('banco.php', { uid: uidBanco, ...Object.fromEntries(new FormData(f)) }); uidBanco = uid(); f.reset(); avisar('CLABE registrada. Banxico la revisa.'); cargarBancos(); }
    catch (e) { avisar(e.message, true); } finally { enviando(f, false); }
  });

  arrancar();
})();
