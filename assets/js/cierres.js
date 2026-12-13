/* Cierres de caja: filtro cuadra/diferencia, validación del rango de fechas y modal de detalle */
(function () {
  'use strict';
  const { $, $$ } = SB;
  const cierres = SB.datos.cierres || {};

  let filtro = 'todos';
  let refiltrar = () => {};
  if ($('#tabla')) refiltrar = SB.filtrarTabla({ filas: '#tabla tbody tr', contador: null, vacio: '#sin-resultados', tabla: '#tabla-wrap',
    extra: (tr) => filtro === 'todos' || tr.dataset.grupo === filtro });
  $$('[data-filtro]').forEach((b) => b.addEventListener('click', () => {
    filtro = b.dataset.filtro;
    $$('[data-filtro]').forEach((x) => { x.classList.toggle('activo', x === b); x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
    refiltrar();
  }));

  SB.validadores.hastaMayor = (el) => ($('#desde').value && el.value && el.value < $('#desde').value) ? '«Hasta» no puede ser anterior a «Desde».' : '';
  $('#desde').addEventListener('change', () => { $('#hasta').min = $('#desde').value; SB.validarCampo($('#hasta')); });
  $('#hasta').min = $('#desde').value;

  const fila = (k, v, clase) => '<dt' + (clase ? ' class="' + clase + '"' : '') + '>' + k + '</dt><dd' + (clase ? ' class="' + clase + '"' : '') + '>' + v + '</dd>';
  function abrir(id) {
    const c = cierres[id];
    if (!c) return;
    const dif = Math.round(Number(c.diferencia) * 100);
    const chip = dif === 0 ? '<span class="chip chip-ok">' + SB.icono('check') + ' Cuadra</span>'
      : '<span class="chip ' + (dif > 0 ? 'chip-info' : 'chip-error') + '">' + (dif > 0 ? 'Sobra ' : 'Falta ') + SB.soles(Math.abs(dif) / 100) + '</span>';
    $('#md-titulo').textContent = 'Cierre de ' + c.cajero;
    $('#md-cuerpo').innerHTML =
      '<p class="muted" style="margin-top:0">' + SB.escapar(c.apertura) + ' → ' + SB.escapar(c.cierre) + ' · ' + SB.escapar(c.duracion) + ' · ' + c.num_ventas + ' venta(s)</p>' +
      '<dl class="detalle-cierre">' +
        fila('Efectivo', SB.soles(c.efectivo)) + fila('Tarjeta', SB.soles(c.tarjeta)) +
        fila('Yape / Plin', SB.soles(c.yape_plin)) + fila('Transferencia', SB.soles(c.transferencia)) +
        fila('<strong>Total vendido</strong>', '<strong>' + SB.soles(c.vendido) + '</strong>') +
        '<div class="sep"></div>' +
        fila('Monto de apertura', SB.soles(c.monto_inicial)) + fila('+ Ventas en efectivo', SB.soles(c.efectivo)) +
        fila('<strong>Efectivo esperado</strong>', '<strong>' + SB.soles(c.esperado) + '</strong>') +
        fila('Efectivo contado', SB.soles(c.contado)) + fila('Diferencia', chip) +
      '</dl>' +
      (c.observacion ? '<div class="alerta alerta-info" style="margin:1rem 0 0">' + SB.icono('info') + '<div><strong>Observación:</strong> ' + SB.escapar(c.observacion) + '</div></div>' : '');
    SB.abrirModal('modal-cierre');
  }
  $$('[data-detalle]').forEach((b) => b.addEventListener('click', () => abrir(b.dataset.detalle)));
})();
