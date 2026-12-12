/* Productos: filtros en vivo, modales de crear/editar, ingreso de stock con vista previa y kárdex */
(function () {
  'use strict';
  const { $, $$ } = SB;
  const productos = SB.datos.productos || {};
  const lista = Object.values(productos);
  const norm = (t) => String(t || '').trim().toLowerCase();
  const fmtCant = (n, und) => und === 'UND' ? String(Math.round(n)) : String(Math.round(n * 1000) / 1000);

  /* ---------- Filtros (búsqueda + categoría + filtro rápido) ---------- */
  let filtro = SB.datos.filtroInicial || 'activos';
  const selCat = $('#filtro-categoria');
  const pasaFiltro = (tr) => {
    const e = tr.dataset.estado, n = tr.dataset.nivel;
    if (selCat && selCat.value && tr.dataset.cat !== selCat.value) return false;
    switch (filtro) {
      case 'activos': return e === 'A';
      case 'bajo': return e === 'A' && n !== 'ok';
      case 'agotado': return e === 'A' && n === 'agotado';
      case 'inactivos': return e === 'I';
      default: return true;
    }
  };
  let refiltrar = () => {};
  if ($('#tabla')) refiltrar = SB.filtrarTabla({ filas: '#tabla tbody tr', input: '#buscar', contador: '#contador', vacio: '#sin-resultados', tabla: '#tabla-wrap', extra: pasaFiltro });
  const marcarFiltro = () => $$('[data-filtro]').forEach((b) => { const on = b.dataset.filtro === filtro; b.classList.toggle('activo', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); });
  $$('[data-filtro]').forEach((b) => b.addEventListener('click', () => {
    filtro = b.dataset.filtro;
    marcarFiltro();
    refiltrar();
    const url = new URL(location.href);
    if (filtro === 'bajo') url.searchParams.set('stock', 'bajo'); else url.searchParams.delete('stock');
    url.searchParams.delete('ingresar');
    history.replaceState(null, '', url);
  }));
  if (selCat) selCat.addEventListener('change', refiltrar);
  $$('[data-limpiar-filtros]').forEach((b) => b.addEventListener('click', () => {
    filtro = 'todos'; marcarFiltro();
    $('#buscar').value = ''; if (selCat) selCat.value = '';
    refiltrar();
  }));
  marcarFiltro();
  refiltrar();

  if (!SB.datos.esAdmin) return;

  /* ---------- Crear / editar producto ---------- */
  const mProd = $('#modal-producto');
  const fProd = $('form', mProd);
  const precio = $('#p-precio');
  const minimo = $('#p-minimo');

  SB.validadores.codigoUnico = (el) => {
    const id = Number(fProd.elements.id_producto.value || 0);
    const otro = lista.find((p) => norm(p.codigo) === norm(el.value) && p.id_producto !== id);
    return otro ? 'Este código ya lo usa «' + otro.nombre + '».' : '';
  };

  // Desglose del IGV en vivo (el precio ya lo incluye): igv = total / 1.18 * 0.18
  const desglose = () => {
    const t = parseFloat(precio.value);
    const ayuda = $('#desglose-igv');
    if (!(t > 0)) { ayuda.textContent = 'Incluye IGV 18 %.'; return; }
    const igv = Math.round(t / 1.18 * 0.18 * 100) / 100;
    ayuda.textContent = 'Base ' + SB.soles(t - igv) + ' + IGV ' + SB.soles(igv) + ' = ' + SB.soles(t);
  };
  precio.addEventListener('input', desglose);

  // La unidad cambia el paso del stock mínimo (UND enteros, KG hasta 3 decimales)
  const actualizarUnidad = () => {
    const und = (fProd.querySelector('[name=unidad_medida]:checked') || {}).value || 'UND';
    minimo.step = und === 'UND' ? '1' : '0.001';
    $('#unidad-minimo').textContent = und === 'UND' ? 'En unidades (número entero).' : 'En kilogramos (hasta 3 decimales).';
    const id = Number(fProd.elements.id_producto.value || 0);
    const p = productos[id];
    const aviso = $('#aviso-unidad');
    if (p && und === 'UND' && Number(p.stock_actual) % 1 !== 0) {
      aviso.innerHTML = '<span style="color:var(--error)">No se puede pasar a UND: el stock actual (' + fmtCant(Number(p.stock_actual), 'KG') + ') tiene decimales.</span>';
    } else aviso.textContent = '';
    if (minimo.dataset.tocado) SB.validarCampo(minimo);
  };
  $$('[name=unidad_medida]', fProd).forEach((r) => r.addEventListener('change', actualizarUnidad));

  function abrirProducto(id) {
    SB.limpiarForm(fProd);
    fProd.elements.id_producto.value = '';
    const p = id ? productos[id] : null;
    $('#mp-titulo').textContent = p ? 'Editar producto' : 'Nuevo producto';
    // Una categoría inactiva solo se puede conservar si ya era la del producto
    $$('#p-categoria option[data-inactiva]').forEach((o) => { o.disabled = !(p && Number(o.value) === p.id_categoria); });
    const nota = $('#nota-stock');
    if (p) {
      SB.llenar(fProd, p);
      nota.innerHTML = SB.icono('info') + '<div>Stock actual: <strong>' + fmtCant(Number(p.stock_actual), p.unidad_medida) + ' ' + p.unidad_medida +
        '</strong>. El stock no se edita aquí: usa «Ingresar stock» (sube) o se descuenta solo al vender.</div>';
    } else {
      nota.innerHTML = SB.icono('info') + '<div>El producto se crea con <strong>stock 0</strong>. Después de guardarlo podrás ingresar su stock inicial.</div>';
    }
    actualizarUnidad();
    desglose();
    SB.abrirModal('modal-producto');
  }
  $$('[data-nuevo-producto]').forEach((b) => b.addEventListener('click', () => abrirProducto(0)));
  $$('[data-editar]').forEach((b) => b.addEventListener('click', () => abrirProducto(Number(b.dataset.editar))));
  SB.atajo('N', () => abrirProducto(0), 'Nuevo producto', { enCampos: false });

  /* ---------- Ingreso de stock con vista previa del resultado ---------- */
  const mIng = $('#modal-ingreso');
  const fIng = $('form', mIng);
  const cant = $('#mi-cantidad');
  let actual = null;

  const vistaPrevia = () => {
    if (!actual) return;
    const c = parseFloat(cant.value);
    const r = $('#mi-resultado');
    if (c > 0) {
      r.innerHTML = 'Stock resultante: <strong>' + fmtCant(Number(actual.stock_actual) + c, actual.unidad_medida) + ' ' + actual.unidad_medida + '</strong>';
    } else r.textContent = 'El stock solo sube por aquí y baja con las ventas.';
  };
  cant.addEventListener('input', vistaPrevia);

  function prepararIngreso(id) {
    actual = productos[id];
    if (!actual) return false;
    fIng.elements.id_producto.value = id;
    $('#mi-nombre').textContent = actual.codigo + ' · ' + actual.nombre;
    $('#mi-actual').textContent = 'Stock actual: ' + fmtCant(Number(actual.stock_actual), actual.unidad_medida) + ' ' + actual.unidad_medida +
      ' · mínimo ' + actual.stock_minimo + ' ' + actual.unidad_medida;
    $('#mi-unidad').textContent = actual.unidad_medida;
    const und = actual.unidad_medida === 'UND';
    cant.step = und ? '1' : '0.001';
    cant.min = und ? '1' : '0.001';
    cant.dataset.msgStep = und ? 'Este producto se vende por unidad: usa un número entero.' : 'Usa como máximo 3 decimales.';
    vistaPrevia();
    return true;
  }
  function abrirIngreso(id) {
    SB.limpiarForm(fIng);
    if (prepararIngreso(id)) SB.abrirModal('modal-ingreso');
  }
  $$('[data-ingresar]').forEach((b) => b.addEventListener('click', () => abrirIngreso(Number(b.dataset.ingresar))));

  document.addEventListener('sb:reabrir', (ev) => {
    const d = ev.detail;
    if (d.modal === 'modal-ingreso') prepararIngreso(Number(d.valores.id_producto));
    if (d.modal === 'modal-producto') {
      $('#mp-titulo').textContent = d.valores.id_producto ? 'Editar producto' : 'Nuevo producto';
      setTimeout(() => { actualizarUnidad(); desglose(); }, 0);
    }
  });

  // Recién creado: abrir directamente el ingreso de su stock inicial
  if (SB.datos.ingresar && productos[SB.datos.ingresar]) {
    abrirIngreso(SB.datos.ingresar);
    const fila = $('tr[data-id="' + SB.datos.ingresar + '"]');
    if (fila) fila.classList.add('resaltada');
  }

  /* ---------- Kárdex (carga con fetch y spinner) ---------- */
  const TIPOS = { INGRESO: ['Ingreso', 'ok'], SALIDA_VENTA: ['Venta', 'info'], ANULACION: ['Anulación', 'aviso'], AJUSTE: ['Ajuste', 'neutro'] };
  async function abrirKardex(id) {
    const cuerpo = $('#mk-cuerpo');
    const p = productos[id];
    $('#mk-titulo').textContent = 'Movimientos · ' + (p ? p.nombre : '');
    cuerpo.innerHTML = '<div class="vacio"><span class="spinner"></span><p style="margin-top:.75rem">Cargando movimientos…</p></div>';
    SB.abrirModal('modal-kardex');
    try {
      const r = await SB.fetchJSON('api_kardex.php?id=' + id);
      if (!r.ok) throw new Error(r.mensaje);
      const u = r.producto.unidad_medida;
      if (!r.movimientos.length) {
        cuerpo.innerHTML = '<div class="vacio">' + SB.icono('info') + '<h3>Sin movimientos todavía</h3><p>Este producto aún no tiene ingresos ni ventas.</p></div>';
        return;
      }
      cuerpo.innerHTML = '<div class="tabla-wrap"><table class="tabla apilable"><thead><tr><th>Fecha</th><th>Tipo</th><th class="num">Cantidad</th><th class="num">Stock</th><th>Detalle</th></tr></thead><tbody>' +
        r.movimientos.map((m) => {
          const t = TIPOS[m.tipo] || [m.tipo, 'neutro'];
          const c = Number(m.cantidad);
          const fecha = new Date(m.fecha_mov.replace(' ', 'T'));
          return '<tr><td>' + fecha.toLocaleDateString('es-PE') + ' ' + fecha.toLocaleTimeString('es-PE', { hour: '2-digit', minute: '2-digit' }) + '</td>' +
            '<td><span class="chip chip-' + t[1] + '">' + t[0] + '</span></td>' +
            '<td class="num" style="color:' + (c < 0 ? 'var(--error)' : 'var(--ok)') + '">' + (c > 0 ? '+' : '') + fmtCant(c, u) + '</td>' +
            '<td class="num">' + fmtCant(Number(m.stock_resultante), u) + '</td>' +
            '<td>' + SB.escapar(m.comprobante ? 'Comprobante ' + m.comprobante : (m.observacion || '')) + ' <span class="muted">· ' + SB.escapar(m.usuario) + '</span></td></tr>';
        }).join('') + '</tbody></table></div>';
      SB.etiquetarTablas(cuerpo);
    } catch (e) {
      cuerpo.innerHTML = '<div class="alerta alerta-error">' + SB.icono('alert') + '<div>' + SB.escapar(e.message) + '</div></div>';
    }
  }
  $$('[data-kardex]').forEach((b) => b.addEventListener('click', () => abrirKardex(Number(b.dataset.kardex))));
})();
