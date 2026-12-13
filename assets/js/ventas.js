/* Historial de ventas: búsqueda en vivo, filtro por estado y validación del rango de fechas */
(function () {
  'use strict';
  const { $, $$ } = SB;
  let filtro = 'todas';
  let refiltrar = () => {};
  if ($('#tabla')) refiltrar = SB.filtrarTabla({ filas: '#tabla tbody tr', input: '#buscar', contador: '#contador', vacio: '#sin-resultados', tabla: '#tabla-wrap',
    extra: (tr) => filtro === 'todas' || tr.dataset.grupo === filtro });
  $$('[data-filtro]').forEach((b) => b.addEventListener('click', () => {
    filtro = b.dataset.filtro;
    $$('[data-filtro]').forEach((x) => { x.classList.toggle('activo', x === b); x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
    refiltrar();
  }));
  SB.validadores.hastaMayor = (el) => ($('#desde').value && el.value && el.value < $('#desde').value) ? '«Hasta» no puede ser anterior a «Desde».' : '';
  $('#desde').addEventListener('change', () => { $('#hasta').min = $('#desde').value; SB.validarCampo($('#hasta')); });
  $('#hasta').min = $('#desde').value;
})();
