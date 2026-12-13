/* Reportes: imprimir (P), cambiar de reporte con las teclas 1 a 5 y validar el rango de fechas */
(function () {
  'use strict';
  const { $, $$ } = SB;
  $('#imprimir').addEventListener('click', () => window.print());
  SB.atajo('P', () => window.print(), 'Imprimir el reporte');
  $$('.pestana[data-tecla]').forEach((a) => SB.atajo(a.dataset.tecla, () => { SB.cargaGlobal(true); location.href = a.href; }));
  if ($('#desde')) {
    SB.validadores.hastaMayor = (el) => ($('#desde').value && el.value && el.value < $('#desde').value) ? '«Hasta» no puede ser anterior a «Desde».' : '';
    $('#desde').addEventListener('change', () => { $('#hasta').min = $('#desde').value; SB.validarCampo($('#hasta')); });
    $('#hasta').min = $('#desde').value;
  }
})();
