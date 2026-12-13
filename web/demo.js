'use strict';
// Pantalla de demostración: izquierda la web real (quien dona), derecha lo que ve la fundación.
// Pregunta cada 3 s a /api/en_vivo.php por donativos confirmados por Pey (de cualquier fundación).
(() => {
  const $ = (s) => document.querySelector(s);
  const pesos = (c) => (c / 100).toLocaleString('es-MX', { style: 'currency', currency: 'MXN' });
  const hora = (iso) => new Date(iso).toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' });
  let ultimo = 0, suma = 0, cuantos = 0, primera = true, ensayos = 0;
  setInterval(() => { $('#d-hora').textContent = new Date().toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' }); }, 1000);

  function pintar(d, nuevo) {
    const li = document.createElement('li');
    if (nuevo) li.className = 'nuevo';
    const t = document.createElement('span'); t.textContent = d.proyecto || d.fundacion;
    const e = document.createElement('span'); e.className = 'd-etq' + (d.real ? ' real' : '');
    e.textContent = d.ensayo ? 'ensayo' : d.real ? 'CoDi real' : 'ejemplo';
    t.append(e);
    const m = document.createElement('b'); m.textContent = '+' + pesos(d.centavos);
    const s = document.createElement('small');
    s.textContent = (d.tipo === 'push' ? 'Solicitud al celular' : 'QR CoDi') + ' · ' + hora(d.pagado_en) + (d.proyecto ? ' · ' + d.fundacion : '');
    li.append(t, m, s);
    $('#d-lista').prepend(li);
    while ($('#d-lista').children.length > 8) $('#d-lista').lastChild.remove();
  }
  function avisar(d) {
    const a = $('#d-aviso'); a.textContent = '';
    const img = document.createElement('img'); img.src = '/img/logo.svg?v=2'; img.width = 30; img.height = 30; img.alt = '';
    const c = document.createElement('div');
    const b = document.createElement('b'); b.textContent = 'Tequio · ¡Nuevo donativo! ' + pesos(d.centavos);
    const s = document.createElement('small'); s.textContent = (d.proyecto || d.fundacion) + ' · confirmado por CoDi';
    c.append(b, s); a.append(img, c); a.hidden = false;
    clearTimeout(avisar.t); avisar.t = setTimeout(() => { a.hidden = true; }, 6000);
  }
  function sumar(d) {
    suma += d.centavos; cuantos++;
    $('#d-suma').textContent = pesos(suma);
    $('#d-cuantos').textContent = cuantos + ' donativo(s) desde que abriste esta pantalla';
  }
  async function revisar() {
    try {
      const r = await (await fetch('/api/en_vivo.php?despues=' + ultimo, { cache: 'no-store' })).json();
      if (!r.ok) return;
      $('#d-modo').textContent = r.pey_modo === 'produccion' ? 'Dinero real (Pey producción)' : 'Modo prueba: sin dinero real';
      if (r.demo) { $('#d-demo-nombre').textContent = r.demo.nombre; }
      const lista = r.donativos.slice().reverse();
      for (const d of lista) {
        ultimo = Math.max(ultimo, d.id);
        if (primera) { pintar(d, false); continue; }   // historial: sin aviso ni suma
        pintar(d, true); avisar(d); sumar(d);
      }
      primera = false;
    } catch (e) { /* sin red: vuelve a intentar */ }
  }
  $('#d-ensayo').addEventListener('click', () => {
    const d = { centavos: [20000, 50000, 10000, 15000][ensayos++ % 4], pagado_en: new Date().toISOString(), tipo: ensayos % 2 ? 'qr' : 'push',
                real: false, ensayo: true, fundacion: 'Fundación Raíces Comunitarias', proyecto: 'Cocina comunitaria en San Martín' };
    pintar(d, true); avisar(d); sumar(d);
  });
  revisar(); setInterval(revisar, 3000);
})();
