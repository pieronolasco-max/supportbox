/*
 * FUNCIONALIDAD NUEVA: ficha del producto ("mejor imágenes que palabras").
 * SB.abrirFicha(p, acciones): p = {codigo, nombre, marca, precio_venta, unidad_medida, stock_actual, stock_minimo,
 *   foto_html, cat_html}; acciones = [{texto, icono, clase, fn}] botones extra en el pie (ej.: «Agregar al carrito»).
 */
(function () {
  'use strict';
  const { $ } = SB;
  const cant = (n, und) => und === 'UND' ? String(Math.round(n)) : String(Math.round(n * 1000) / 1000);

  SB.abrirFicha = function (p, acciones) {
    if (!p) return;
    const und = p.unidad_medida;
    const stock = Number(p.stock_actual);
    $('#fi-foto').innerHTML = p.foto_html_grande || p.foto_html || '';
    $('#fi-cat').innerHTML = p.cat_html || '';
    $('#fi-nombre').textContent = p.nombre;
    const marca = $('#fi-marca');
    marca.textContent = p.marca || '';
    marca.hidden = !p.marca;
    $('#fi-precio').textContent = SB.soles(p.precio_venta);
    $('#fi-por').textContent = und === 'KG' ? 'por kilogramo' : 'por unidad';
    $('#fi-unidad').textContent = und === 'KG' ? 'KG · se vende por peso' : 'UND · se vende por unidad';
    $('#fi-codigo').textContent = p.codigo;
    let chip;
    if (stock <= 0) chip = '<span class="chip chip-error">' + SB.icono('alert') + ' Agotado</span>';
    else if (stock <= Number(p.stock_minimo)) chip = '<span class="chip chip-aviso">' + SB.icono('alert') + ' ' + cant(stock, und) + ' ' + und + ' · stock bajo</span>';
    else chip = '<span class="chip chip-ok">' + cant(stock, und) + ' ' + und + '</span>';
    $('#fi-stock').innerHTML = chip;

    // Botones extra (se reemplazan en cada apertura)
    const pie = $('#fi-pie');
    pie.querySelectorAll('[data-accion-ficha]').forEach((b) => b.remove());
    (acciones || []).forEach((a) => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'btn ' + (a.clase || '');
      b.dataset.accionFicha = '';
      b.innerHTML = (a.icono ? SB.icono(a.icono) + ' ' : '') + SB.escapar(a.texto);
      if (a.deshabilitado) { b.disabled = true; if (a.tip) b.dataset.tip = a.tip; }
      b.addEventListener('click', () => a.fn(p, b));
      pie.appendChild(b);
    });
    SB.abrirModal('modal-ficha');
    const primero = pie.querySelector('[data-accion-ficha]:not([disabled])');
    if (primero) primero.focus();
  };

  // Cualquier elemento con data-ficha="id" abre la ficha del producto con ese id en SB.datos.productos
  document.addEventListener('click', (ev) => {
    const el = ev.target.closest('[data-ficha]');
    if (!el || !SB.datos.productos) return;
    const p = SB.datos.productos[el.dataset.ficha];
    if (p) SB.abrirFicha(p, SB.accionesFicha ? SB.accionesFicha(p) : []);
  });
})();
