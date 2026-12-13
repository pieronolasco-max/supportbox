<?php
/**
 * Ticket del comprobante (80 mm). Uso: echo ticket_html($v) con $v = datos_comprobante(...).
 * Se ve igual en pantalla y al imprimir (assets/css/estilos.css: .ticket y @media print).
 * Comprobante simplificado: no es un comprobante electrónico de SUNAT (ver references/07).
 */
function ticket_html(array $v): string
{
    $medios = medios_pago();
    $anulada = $v['estado'] === 'ANULADA';
    ob_start(); ?>
<article class="ticket<?= $anulada ? ' anulado' : '' ?>" id="ticket" aria-label="Comprobante <?= e($v['numero_texto']) ?>">
  <header class="ticket-cab">
    <img src="assets/img/logo.svg" alt="" width="34" height="34">
    <strong><?= e(NEGOCIO_NOMBRE) ?></strong>
    <span>RUC <?= e(NEGOCIO_RUC) ?></span>
    <span><?= e(NEGOCIO_DIRECCION) ?></span>
    <?php if (NEGOCIO_TELEFONO !== ''): ?><span>Tel. <?= e(NEGOCIO_TELEFONO) ?></span><?php endif; ?>
  </header>
  <div class="ticket-tipo">
    <strong><?= $v['tipo'] === 'FACTURA' ? 'FACTURA' : 'BOLETA DE VENTA' ?></strong>
    <span class="mono"><?= e($v['numero_texto']) ?></span>
    <?php if ($anulada): ?><span class="ticket-anulado">ANULADA</span><?php endif; ?>
  </div>
  <dl class="ticket-datos">
    <dt>Fecha</dt><dd><?= e(date('d/m/Y H:i', strtotime($v['fecha_venta']))) ?></dd>
    <dt><?= e($v['tipo_documento']) ?></dt><dd class="mono"><?= e($v['numero_documento']) ?></dd>
    <dt><?= $v['tipo_documento'] === 'RUC' ? 'Razón social' : 'Cliente' ?></dt><dd><?= e($v['nombre_razon_social']) ?></dd>
    <?php if ($v['tipo'] === 'FACTURA' && $v['direccion']): ?><dt>Dirección</dt><dd><?= e($v['direccion']) ?></dd><?php endif; ?>
    <dt>Atendió</dt><dd><?= e($v['cajero']) ?></dd>
  </dl>
  <table class="ticket-items">
    <thead><tr><th>Descripción</th><th class="num">Importe</th></tr></thead>
    <tbody>
    <?php foreach ($v['items'] as $it): ?>
      <tr>
        <td><?= e($it['nombre']) ?><?= $it['marca'] ? ' ' . e($it['marca']) : '' ?>
          <small><?= e(cantidad_fmt($it['cantidad'], $it['unidad_medida'])) ?> <?= e($it['unidad_medida']) ?> × <?= e(number_format((float) $it['precio_unitario'], 2)) ?></small></td>
        <td class="num"><?= e(number_format((float) $it['subtotal'], 2)) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <dl class="ticket-totales">
    <dt>Op. gravada</dt><dd><?= e(soles($v['subtotal'])) ?></dd>
    <dt>IGV 18 %</dt><dd><?= e(soles($v['igv'])) ?></dd>
    <dt class="total">TOTAL</dt><dd class="total"><?= e(soles($v['total'])) ?></dd>
    <dt>Pago</dt><dd><?= e($medios[$v['medio_pago']][0] ?? $v['medio_pago']) ?></dd>
    <?php if ($v['medio_pago'] === 'EFECTIVO'): ?>
      <dt>Recibido</dt><dd><?= e(soles($v['monto_recibido'])) ?></dd>
      <dt>Vuelto</dt><dd><?= e(soles($v['vuelto'])) ?></dd>
    <?php endif; ?>
  </dl>
  <?php if ($anulada): ?>
    <p class="ticket-pie">Anulada el <?= e(date('d/m/Y H:i', strtotime($v['fecha_anulacion']))) ?> por <?= e($v['anulado_por']) ?>: <?= e($v['motivo_anulacion']) ?></p>
  <?php endif; ?>
  <p class="ticket-pie">Precios con IGV incluido. ¡Gracias por su compra!</p>
</article>
<?php
    return (string) ob_get_clean();
}
