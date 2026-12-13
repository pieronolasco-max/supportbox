/*
 * Nueva venta: búsqueda en vivo, cuadrícula con filtros por categoría, carrito dinámico, cliente (con registro sin salir),
 * comprobante, medio de pago con vuelto en vivo y cobro por fetch (api_vender.php).
 * Los importes que se calculan aquí son SOLO informativos: el servidor recalcula y valida todo al cobrar.
 * Dinero en céntimos y cantidades en milésimas (enteros) para evitar errores de coma flotante.
 */
(function () {
  'use strict';
  const { $, $$ } = SB;
  const productos = SB.datos.productos || {};
  const clientes = SB.datos.clientes || {};
  if (!$('#carrito')) return;   // sin caja abierta: la página no muestra el punto de venta

  const CLAVE = 'sb-venta-borrador-' + SB.datos.idEmpleado + '-' + SB.datos.idCaja;
  const norm = (t) => String(t || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').trim();
  const mil = (c) => Math.round(Number(c) * 1000);
  const cen = (s) => Math.round(Number(s) * 100);
  const sol = (c) => SB.soles(c / 100);
  const cantTxt = (m, und) => und === 'UND' ? String(Math.round(m / 1000)) : String(m / 1000);

  /* ======================= Estado ======================= */
  let carrito = [];           // [{id, cant: 'texto'}]
  let idCliente = 0;
  const estado = () => ({ carrito, idCliente, tipo: tipo(), medio: medio(), recibido: $('#recibido').value });
  const tipo = () => ($('[name=tipo]:checked') || {}).value || 'BOLETA';
  const medio = () => ($('[name=medio]:checked') || {}).value || 'EFECTIVO';
  const guardar = () => { try { sessionStorage.setItem(CLAVE, JSON.stringify(estado())); } catch (e) { /* modo privado */ } };

  /* ======================= Catálogo: búsqueda y categorías ======================= */
  const tarjetas = $$('.prod-card');
  const inProd = $('#buscar-prod');
  let cat = '';
  function filtrar() {
    const partes = norm(inProd.value).split(/\s+/).filter(Boolean);
    let n = 0;
    tarjetas.forEach((t) => {
      const ok = (!cat || t.dataset.cat === cat) && partes.every((p) => norm(t.dataset.texto).includes(p));
      t.hidden = !ok;
      if (ok) n++;
    });
    const vacio = $('#sin-productos');
    if (vacio) vacio.hidden = n > 0;
    return n;
  }
  inProd.addEventListener('input', SB.debounce(filtrar, 80));
  $$('.cat-filtro').forEach((b) => b.addEventListener('click', () => {
    cat = b.dataset.cat;
    $$('.cat-filtro').forEach((x) => { x.classList.toggle('activo', x === b); x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
    filtrar();
  }));
  const limpiar = $('#limpiar-busqueda');
  if (limpiar) limpiar.addEventListener('click', () => { inProd.value = ''; $('.cat-filtro[data-cat=""]').click(); inProd.focus(); });

  // Enter: código exacto (lector de barras) o único resultado -> agregar
  inProd.addEventListener('keydown', (ev) => {
    if (ev.key === 'Escape' && inProd.value) { ev.preventDefault(); ev.stopPropagation(); inProd.value = ''; filtrar(); return; }
    if (ev.key !== 'Enter') return;
    ev.preventDefault();
    const q = inProd.value.trim();
    if (!q) return;
    const exacto = Object.values(productos).find((p) => p.codigo.toLowerCase() === q.toLowerCase());
    const visibles = tarjetas.filter((t) => !t.hidden);
    if (exacto) agregar(exacto.id_producto);
    else if (visibles.length === 1) agregar(Number(visibles[0].dataset.id));
    else if (visibles.length === 0) { SB.toast('No hay ningún producto con «' + q + '». Revisa el código o el nombre.', 'error'); return; }
    else { SB.toast('Hay ' + visibles.length + ' coincidencias: toca la que quieres o sigue escribiendo.', 'info'); return; }
    inProd.value = '';
    filtrar();
  });

  $$('[data-agregar]').forEach((b) => b.addEventListener('click', () => agregar(Number(b.dataset.agregar))));
  // Ficha: botón «Agregar al carrito»
  SB.accionesFicha = (p) => {
    const agotado = mil(p.stock_actual) <= 0;
    return [{ texto: agotado ? 'Agotado' : 'Agregar al carrito', icono: 'cart', deshabilitado: agotado, tip: 'No hay stock disponible',
      fn: () => { SB.cerrarModal('modal-ficha'); agregar(p.id_producto); } }];
  };

  /* ======================= Carrito ======================= */
  const linea = (id) => carrito.find((l) => l.id === id);
  function agregar(id, cuanto) {
    const p = productos[id];
    if (!p) return;
    const stock = mil(p.stock_actual);
    if (stock <= 0) { SB.toast('«' + p.nombre + '» está agotado.', 'error'); return; }
    const kg = p.unidad_medida === 'KG';
    const l = linea(id);
    if (l) {
      if (kg) { render(); enfocarCantidad(id); SB.toast('«' + p.nombre + '» ya está en el carrito: escribe el peso.', 'info'); return; }
      const nueva = mil(l.cant) + (cuanto || 1000);
      if (nueva > stock) { SB.toast('Solo hay ' + cantTxt(stock, 'UND') + ' UND de «' + p.nombre + '».', 'aviso'); return; }
      l.cant = cantTxt(nueva, 'UND');
    } else {
      carrito.unshift({ id, cant: kg ? cantTxt(Math.min(1000, stock), 'KG') : '1' });
    }
    render(id);
    if (kg && !l) enfocarCantidad(id);
    guardar();
  }
  function quitar(id) { carrito = carrito.filter((l) => l.id !== id); render(); guardar(); }
  function enfocarCantidad(id) { const i = $('.linea[data-id="' + id + '"] .cant'); if (i) { i.focus(); i.select(); } }

  /** Valida la cantidad de una línea: '' si está bien o el mensaje */
  function errorCantidad(l) {
    const p = productos[l.id];
    const t = String(l.cant).replace(',', '.').trim();
    if (t === '' || !/^\d{1,7}(\.\d{1,3})?$/.test(t)) return p.unidad_medida === 'UND' ? 'Escribe un número entero.' : 'Escribe el peso (hasta 3 decimales).';
    const m = mil(t);
    if (m <= 0) return 'Debe ser mayor a 0.';
    if (p.unidad_medida === 'UND' && m % 1000 !== 0) return 'Se vende por unidad: usa un número entero.';
    if (m > mil(p.stock_actual)) return 'Solo hay ' + cantTxt(mil(p.stock_actual), p.unidad_medida) + ' ' + p.unidad_medida + ' disponibles.';
    return '';
  }
  const importe = (l) => errorCantidad(l) ? 0 : Math.round(mil(l.cant) * cen(productos[l.id].precio_venta) / 1000);

  const ul = $('#carrito');
  function render(resaltar) {
    ul.innerHTML = carrito.map((l) => {
      const p = productos[l.id];
      const und = p.unidad_medida;
      const err = errorCantidad(l);
      return '<li class="linea' + (err ? ' con-error' : '') + '" data-id="' + l.id + '">' +
        '<button type="button" class="linea-foto" data-ficha="' + l.id + '" aria-label="Ver ficha de ' + SB.escapar(p.nombre) + '">' + p.foto_html + '</button>' +
        '<div class="linea-info"><strong>' + SB.escapar(p.nombre) + '</strong>' + (p.marca ? ' <span class="prod-marca">' + SB.escapar(p.marca) + '</span>' : '') +
          '<small>' + sol(cen(p.precio_venta)) + (und === 'KG' ? ' / kg' : ' c/u') + '</small>' +
          '<small class="linea-error" role="alert">' + SB.escapar(err) + '</small></div>' +
        '<div class="linea-cant">' +
          '<button type="button" class="btn-icono menos" aria-label="Quitar uno">' + SB.icono('minus') + '</button>' +
          '<input class="cant" type="text" inputmode="decimal" value="' + SB.escapar(l.cant) + '" aria-label="Cantidad de ' + SB.escapar(p.nombre) + ' en ' + und + '">' +
          '<button type="button" class="btn-icono mas" aria-label="Agregar uno">' + SB.icono('plus') + '</button>' +
          '<span class="linea-und">' + und + '</span></div>' +
        '<strong class="linea-importe">' + (err ? '—' : sol(importe(l))) + '</strong>' +
        '<button type="button" class="btn-icono linea-quitar" aria-label="Quitar ' + SB.escapar(p.nombre) + ' del carrito" data-tip="Quitar">' + SB.icono('x') + '</button>' +
      '</li>';
    }).join('');
    if (resaltar) { const li = $('.linea[data-id="' + resaltar + '"]', ul); if (li) li.classList.add('nueva'); }
    $('#carrito-vacio').hidden = carrito.length > 0;
    $('#vaciar').hidden = carrito.length === 0;
    $('#carrito-n').textContent = carrito.length;
    // Insignia "en carrito" en cada tarjeta
    tarjetas.forEach((t) => {
      const l = linea(Number(t.dataset.id));
      const b = $('.prod-card-cant', t);
      b.hidden = !l;
      if (l) b.textContent = productos[l.id].unidad_medida === 'KG' ? l.cant + ' kg' : '× ' + l.cant;
      t.classList.toggle('en-carrito', !!l);
    });
    totales();
  }

  // Delegación de eventos del carrito
  ul.addEventListener('click', (ev) => {
    const li = ev.target.closest('.linea');
    if (!li) return;
    const id = Number(li.dataset.id);
    const l = linea(id);
    const p = productos[id];
    const paso = p.unidad_medida === 'UND' ? 1000 : 100;   // UND de 1 en 1; KG de 0.1 en 0.1
    if (ev.target.closest('.linea-quitar')) quitar(id);
    else if (ev.target.closest('.mas')) {
      const n = (errorCantidad(l) ? 0 : mil(l.cant)) + paso;
      if (n > mil(p.stock_actual)) { SB.toast('Solo hay ' + cantTxt(mil(p.stock_actual), p.unidad_medida) + ' ' + p.unidad_medida + ' de «' + p.nombre + '».', 'aviso'); return; }
      l.cant = cantTxt(n, p.unidad_medida); render(); guardar();
    } else if (ev.target.closest('.menos')) {
      const n = mil(l.cant) - paso;
      if (n <= 0) quitar(id); else { l.cant = cantTxt(n, p.unidad_medida); render(); guardar(); }
    }
  });
  ul.addEventListener('input', (ev) => {
    if (!ev.target.classList.contains('cant')) return;
    const li = ev.target.closest('.linea');
    const l = linea(Number(li.dataset.id));
    l.cant = ev.target.value;
    // Actualiza solo esta línea (sin redibujar, para no perder el cursor)
    const err = errorCantidad(l);
    li.classList.toggle('con-error', !!err);
    $('.linea-error', li).textContent = err;
    $('.linea-importe', li).textContent = err ? '—' : sol(importe(l));
    totales();
    guardar();
  });
  ul.addEventListener('focusout', (ev) => { if (ev.target.classList.contains('cant')) render(); });
  ul.addEventListener('keydown', (ev) => { if (ev.key === 'Enter' && ev.target.classList.contains('cant')) { ev.preventDefault(); inProd.focus(); } });

  $('#vaciar').addEventListener('click', async () => {
    const ok = await SB.confirmar({ titulo: '¿Vaciar el carrito?', mensaje: 'Se quitarán los ' + carrito.length + ' productos de esta venta. El cliente y el pago se mantienen.', ok: 'Sí, vaciar', tipo: 'peligro' });
    if (!ok) return;
    carrito = []; render(); guardar(); inProd.focus();
    SB.toast('Carrito vacío.', 'info');
  });

  /* ======================= Totales y pago ======================= */
  const total = () => carrito.reduce((s, l) => s + importe(l), 0);
  function totales() {
    const t = total();
    const igv = Math.round(t / 1.18 * 0.18);
    $('#t-base').textContent = sol(t - igv);
    $('#t-igv').textContent = sol(igv);
    $('#t-total').textContent = sol(t);
    $('#cobrar-texto').textContent = t > 0 ? 'Cobrar ' + sol(t) : 'Cobrar';
    const bc = $('#barra-carrito');
    bc.hidden = carrito.length === 0;
    $('#bc-texto').textContent = carrito.length + (carrito.length === 1 ? ' producto' : ' productos') + ' · ' + sol(t);
    montosRapidos(t);
    vuelto();
    pendientes();
  }

  function montosRapidos(t) {
    const caja = $('#montos-rapidos');
    if (t <= 0) { caja.innerHTML = ''; return; }
    const opciones = [t];
    [1000, 2000, 5000, 10000, 20000].forEach((b) => { const m = Math.ceil(t / b) * b; if (m > t && !opciones.includes(m) && opciones.length < 4) opciones.push(m); });
    caja.innerHTML = opciones.map((m, i) => '<button type="button" class="btn btn-sec btn-chico" data-monto="' + m + '">' + (i === 0 ? 'Exacto' : sol(m)) + '</button>').join('');
  }
  $('#montos-rapidos').addEventListener('click', (ev) => {
    const b = ev.target.closest('[data-monto]');
    if (!b) return;
    $('#recibido').value = (Number(b.dataset.monto) / 100).toFixed(2);
    vuelto(); pendientes(); guardar();
  });

  function vuelto() {
    const caja = $('#vuelto');
    const t = total();
    const r = $('#recibido').value.trim();
    caja.className = 'vuelto';
    if (r === '' || t === 0) { caja.innerHTML = '<span>Vuelto</span><strong>' + sol(0) + '</strong>'; return; }
    const d = cen(r) - t;
    if (d < 0) { caja.classList.add('falta'); caja.innerHTML = '<span>Falta</span><strong>' + sol(-d) + '</strong>'; }
    else { caja.classList.add('ok'); caja.innerHTML = '<span>Vuelto</span><strong>' + sol(d) + '</strong>'; }
  }
  $('#recibido').addEventListener('input', () => { vuelto(); pendientes(); guardar(); });
  $('#recibido').addEventListener('keydown', (ev) => { if (ev.key === 'Enter') { ev.preventDefault(); cobrar(); } });

  function aplicarMedio() {
    $('#panel-efectivo').hidden = medio() !== 'EFECTIVO';
    pendientes(); guardar();
  }
  $$('[name=medio]').forEach((r) => r.addEventListener('change', aplicarMedio));
  $$('[name=tipo]').forEach((r) => r.addEventListener('change', () => { pendientes(); guardar(); }));
  ['EFECTIVO', 'TARJETA', 'YAPE_PLIN', 'TRANSFERENCIA'].forEach((m, i) => SB.atajo('Alt+' + (i + 1), () => {
    $('[name=medio][value="' + m + '"]').checked = true;
    aplicarMedio();
    if (m === 'EFECTIVO') $('#recibido').focus();
  }));

  /** Lo que falta para poder cobrar (visible bajo el botón) */
  function faltantes() {
    const f = [];
    if (!carrito.length) f.push(['agrega productos', inProd]);
    const mala = carrito.find((l) => errorCantidad(l));
    if (mala) f.push(['corrige la cantidad de «' + productos[mala.id].nombre + '»', $('.linea[data-id="' + mala.id + '"] .cant')]);
    if (!idCliente) f.push(['elige el cliente', $('#buscar-cliente')]);
    if (tipo() === 'FACTURA' && (!clientes[idCliente] || clientes[idCliente].tipo_documento !== 'RUC')) f.push(['la factura requiere un cliente con RUC', $('#buscar-cliente')]);
    if (medio() === 'EFECTIVO' && carrito.length) {
      const r = $('#recibido').value.trim();
      if (r === '' || !/^\d{1,8}([.,]\d{1,2})?$/.test(r)) f.push(['escribe cuánto te pagaron', $('#recibido')]);
      else if (cen(r.replace(',', '.')) < total()) f.push(['el monto recibido no alcanza', $('#recibido')]);
    }
    return f;
  }
  function pendientes() {
    const f = faltantes();
    $('#pendientes').textContent = f.length ? 'Para cobrar: ' + f.map((x) => x[0]).join(' · ') + '.' : '';
    $('#cobrar').classList.toggle('listo', f.length === 0);
  }

  /* ======================= Cliente ======================= */
  const inCli = $('#buscar-cliente');
  const lista = $('#lista-clientes');
  let opciones = [];
  let activo = -1;
  function elegirCliente(id, silencioso) {
    const c = clientes[id];
    if (!c) return;
    idCliente = id;
    $('#ce-nombre').textContent = c.nombre_razon_social;
    $('#ce-doc').textContent = c.tipo_documento + ' ' + c.numero_documento;
    $('#cliente-elegido').hidden = false;
    $('#cliente-buscar').hidden = true;
    cerrarLista();
    const ruc = c.tipo_documento === 'RUC';
    const fac = $('[name=tipo][value=FACTURA]');
    fac.disabled = !ruc;
    $('#op-factura').dataset.tip = ruc ? 'Este cliente tiene RUC: puedes emitir factura' : 'La factura solo se emite a clientes con RUC';
    if (!ruc && fac.checked) { $('[name=tipo][value=BOLETA]').checked = true; if (!silencioso) SB.toast('Se cambió a boleta: la factura solo se emite a clientes con RUC.', 'info'); }
    if (ruc && !silencioso) SB.toast(c.nombre_razon_social + ' tiene RUC: puedes elegir factura.', 'info');
    pendientes(); guardar();
  }
  function cambiarCliente() {
    idCliente = 0;
    $('#cliente-elegido').hidden = true;
    $('#cliente-buscar').hidden = false;
    $('[name=tipo][value=FACTURA]').disabled = true;
    $('[name=tipo][value=BOLETA]').checked = true;
    inCli.value = '';
    inCli.focus();
    pendientes(); guardar();
  }
  $('#cliente-cambiar').addEventListener('click', cambiarCliente);
  function cerrarLista() { lista.hidden = true; inCli.setAttribute('aria-expanded', 'false'); activo = -1; }
  function buscarClientes() {
    const q = norm(inCli.value);
    if (!q) { cerrarLista(); return; }
    const partes = q.split(/\s+/);
    opciones = Object.values(clientes).filter((c) => c.estado === 'A' && partes.every((p) => norm(c.numero_documento + ' ' + c.nombre_razon_social).includes(p))).slice(0, 8);
    const digitos = /^\d+$/.test(q);
    let html = opciones.map((c, i) => '<li role="option" id="cli-op-' + i + '" data-i="' + i + '"><strong>' + SB.escapar(c.nombre_razon_social) + '</strong><small class="mono">' + c.tipo_documento + ' ' + SB.escapar(c.numero_documento) + '</small></li>').join('');
    if (!opciones.length) html = '<li class="sin" aria-disabled="true">Ningún cliente coincide con «' + SB.escapar(inCli.value.trim()) + '».</li>';
    html += '<li role="option" class="registrar" data-registrar="1" id="cli-op-reg">' + SB.icono('plus') + ' Registrar ' + (digitos ? 'documento ' + SB.escapar(q) : 'nuevo cliente') + '</li>';
    lista.innerHTML = html;
    lista.hidden = false;
    inCli.setAttribute('aria-expanded', 'true');
    activo = opciones.length ? 0 : -1;
    marcarActivo();
  }
  function marcarActivo() {
    const items = $$('li[role=option]', lista);
    items.forEach((li, i) => li.classList.toggle('activo', i === activo));
    if (items[activo]) inCli.setAttribute('aria-activedescendant', items[activo].id); else inCli.removeAttribute('aria-activedescendant');
  }
  inCli.addEventListener('input', buscarClientes);
  inCli.addEventListener('keydown', (ev) => {
    const items = $$('li[role=option]', lista);
    if (ev.key === 'ArrowDown') { ev.preventDefault(); if (lista.hidden) buscarClientes(); activo = Math.min(activo + 1, items.length - 1); marcarActivo(); }
    else if (ev.key === 'ArrowUp') { ev.preventDefault(); activo = Math.max(activo - 1, 0); marcarActivo(); }
    else if (ev.key === 'Enter') {
      ev.preventDefault();
      const q = inCli.value.trim();
      // Documento exacto: se elige directo (rápido en mostrador)
      const exacto = Object.values(clientes).find((c) => c.estado === 'A' && c.numero_documento === q.toUpperCase());
      if (exacto) { elegirCliente(exacto.id_cliente); return; }
      const li = items[activo];
      if (li) li.click(); else if (q) SB.abrirCliente(null, q);
    } else if (ev.key === 'Escape' && !lista.hidden) { ev.preventDefault(); ev.stopPropagation(); cerrarLista(); }
  });
  lista.addEventListener('mousedown', (ev) => ev.preventDefault());   // que el input no pierda el foco antes del clic
  lista.addEventListener('click', (ev) => {
    const li = ev.target.closest('li[role=option]');
    if (!li) return;
    if (li.dataset.registrar) { cerrarLista(); SB.abrirCliente(null, inCli.value); return; }
    elegirCliente(opciones[Number(li.dataset.i)].id_cliente);
  });
  inCli.addEventListener('blur', () => setTimeout(cerrarLista, 150));
  $('#cliente-nuevo').addEventListener('click', () => SB.abrirCliente(null, inCli.value));

  // Registrar cliente sin salir de la venta (api_cliente.php)
  const fCli = $('#modal-cliente form');
  fCli.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    if (!SB.validarFormulario(fCli)) return;
    const btn = $('button[type=submit]', fCli);
    SB.cargando(btn, true);
    try {
      const r = await SB.fetchJSON('api_cliente.php', { method: 'POST', body: new FormData(fCli) });
      if (!r.ok) { SB.errorEnModal(fCli, r.mensaje); return; }
      clientes[r.cliente.id_cliente] = r.cliente;
      SB.cerrarModal('modal-cliente');
      elegirCliente(r.cliente.id_cliente, true);
      SB.toast('Cliente registrado y elegido para esta venta: ' + r.cliente.nombre_razon_social + '.', 'ok');
    } catch (e) {
      SB.errorEnModal(fCli, e.message);
    } finally {
      SB.cargando(btn, false);
    }
  });

  /* ======================= Cobrar ======================= */
  const btnCobrar = $('#cobrar');
  let cobrando = false;
  async function cobrar() {
    if (cobrando) return;
    const f = faltantes();
    if (f.length) {
      SB.toast('Para cobrar: ' + f[0][0] + '.', 'aviso');
      if (f[0][1]) { f[0][1].focus(); if (f[0][1].select) f[0][1].select(); }
      return;
    }
    const c = clientes[idCliente];
    const t = total();
    const ef = medio() === 'EFECTIVO';
    const nombreMedio = $('[name=medio]:checked').closest('label').textContent.trim();
    const ok = await SB.confirmar({
      titulo: 'Cobrar ' + sol(t),
      mensaje: (tipo() === 'FACTURA' ? 'Factura' : 'Boleta') + ' para ' + c.nombre_razon_social + ' · ' + carrito.length + ' producto(s) · ' + nombreMedio +
        (ef ? ' · Recibido ' + sol(cen($('#recibido').value)) + ' → vuelto ' + sol(cen($('#recibido').value) - t) : '') + '.',
      ok: 'Sí, cobrar',
    });
    if (!ok) return;
    cobrando = true;
    SB.cargando(btnCobrar, true);
    try {
      const r = await SB.fetchJSON('api_vender.php', {
        method: 'POST',
        body: JSON.stringify({ id_cliente: idCliente, tipo: tipo(), medio: medio(), recibido: ef ? $('#recibido').value.replace(',', '.') : null,
          items: carrito.map((l) => ({ id_producto: l.id, cantidad: String(l.cant).replace(',', '.') })) }),
      });
      if (!r.ok) { SB.toast(r.mensaje, 'error', { titulo: 'No se registró la venta' }); return; }
      try { sessionStorage.removeItem(CLAVE); } catch (e) { /* nada */ }
      mostrarVenta(r);
    } catch (e) {
      SB.toast(e.message, 'error', { titulo: 'No se registró la venta' });
    } finally {
      cobrando = false;
      SB.cargando(btnCobrar, false);
    }
  }
  btnCobrar.addEventListener('click', cobrar);
  SB.atajo('F9', cobrar, 'Cobrar');
  SB.atajo('F3', () => { inProd.focus(); inProd.select(); }, 'Buscar producto');
  SB.atajo('F8', () => { if (idCliente) cambiarCliente(); else inCli.focus(); }, 'Buscar cliente');

  function mostrarVenta(r) {
    $('#mv-titulo').textContent = 'Venta registrada · ' + r.numero;
    $('#mv-ticket').innerHTML = r.ticket;
    const v = $('#mv-vuelto');
    v.hidden = r.medio !== 'EFECTIVO';
    v.innerHTML = '<span>Entrega de vuelto</span><strong>' + SB.soles(r.vuelto) + '</strong>';
    const modal = $('#modal-venta');
    modal.addEventListener('close', () => { SB.cargaGlobal(true); location.reload(); }, { once: true });   // stock actualizado
    SB.abrirModal('modal-venta');
    $('#mv-nueva').focus();
    SB.toast('Venta ' + r.numero + ' registrada por ' + SB.soles(r.total) + '.', 'ok');
  }
  // El ticket se imprime solo: su ventana vive directo en <body> (al imprimir se oculta todo lo demás)
  document.body.appendChild($('#modal-venta'));
  $('#mv-nueva').addEventListener('click', () => SB.cerrarModal('modal-venta'));
  $('#mv-imprimir').addEventListener('click', () => window.print());
  $('#modal-venta').addEventListener('keydown', (ev) => { if (ev.key.toLowerCase() === 'p' && !ev.ctrlKey) { ev.preventDefault(); window.print(); } });

  /* ======================= Borrador (sobrevive a una recarga) ======================= */
  try {
    const b = JSON.parse(sessionStorage.getItem(CLAVE) || 'null');
    if (b) {
      carrito = (b.carrito || []).filter((l) => productos[l.id] && mil(productos[l.id].stock_actual) > 0);
      if (b.tipo) { const r = $('[name=tipo][value="' + b.tipo + '"]'); if (r) r.checked = true; }
      if (b.medio) { const r = $('[name=medio][value="' + b.medio + '"]'); if (r) r.checked = true; }
      $('#recibido').value = b.recibido || '';
      if (b.idCliente && clientes[b.idCliente]) elegirCliente(b.idCliente, true);
      if (carrito.length) SB.toast('Recuperamos la venta que estabas armando (' + carrito.length + ' producto(s)).', 'info');
    }
  } catch (e) { /* borrador dañado: se ignora */ }
  $('[name=tipo][value=FACTURA]').disabled = !(clientes[idCliente] && clientes[idCliente].tipo_documento === 'RUC');
  if ($('[name=tipo][value=FACTURA]').disabled) $('[name=tipo][value=BOLETA]').checked = true;
  $('#panel-efectivo').hidden = medio() !== 'EFECTIVO';
  render();
})();
