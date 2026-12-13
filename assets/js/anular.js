/*
 * Anular una venta (solo ADMIN): botones [data-anular] con data-num, data-total y data-cliente.
 * Pide el motivo (obligatorio, máx. 200) en una ventana de confirmación y envía #form-anular a venta_ver.php.
 * La regla real está en anular_venta(): el servidor vuelve a validar todo.
 */
(function () {
  'use strict';
  const { $ } = SB;
  const form = $('#form-anular');
  if (!form) return;
  SB.anularVenta = async function (b) {
    const motivo = await SB.confirmar({
      titulo: '¿Anular la venta ' + b.dataset.num + '?',
      mensaje: 'Venta de ' + b.dataset.total + ' a ' + b.dataset.cliente.replace(/\.$/, '') + '. El stock de sus productos se devolverá y dejará de contar en la caja y en los reportes. Esta acción no se puede deshacer.',
      ok: 'Sí, anular', tipo: 'peligro',
      pedirTexto: { etiqueta: 'Motivo de la anulación', requerido: true, max: 200, ayuda: 'Ejemplo: el cliente devolvió el producto, error al cobrar, producto equivocado.' },
    });
    if (!motivo) return;
    form.elements.id_venta.value = b.dataset.anular;
    form.elements.motivo.value = motivo;
    SB.cargaGlobal(true);
    form.submit();
  };
  document.addEventListener('click', (ev) => {
    const b = ev.target.closest('[data-anular]');
    if (b) SB.anularVenta(b);
  });
})();
