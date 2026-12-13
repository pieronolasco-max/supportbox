/* Detalle de venta: imprimir (P) y anular (A, solo ADMIN, ver anular.js) */
(function () {
  'use strict';
  const { $ } = SB;
  $('#imprimir').addEventListener('click', () => window.print());
  SB.atajo('P', () => window.print(), 'Imprimir el comprobante');
  const anular = $('#btn-anular');
  if (anular) SB.atajo('A', () => SB.anularVenta(anular), 'Anular la venta');
})();
