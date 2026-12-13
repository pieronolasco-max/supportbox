<?php
/**
 * Detalle de una venta y su comprobante imprimible de 80 mm (references/04 y 05: «venta_ver.php con una versión
 * @media print angosta»). El vendedor solo abre las suyas; el ADMIN todas y puede anularlas (anular_venta(): motivo
 * obligatorio, devuelve el stock y marca venta, comprobante y pago como anulados).
 * FUNCIONALIDAD NUEVA: resumen junto al ticket (estado, cliente, cajero, caja, pago), productos con foto, aviso de la
 * anulación con quién, cuándo y por qué, y atajos (P imprimir, A anular).
 */
require_once __DIR__ . '/includes/funciones.php';
require_once __DIR__ . '/app/ventas.php';
require_once __DIR__ . '/app/comprobante.php';
require_once __DIR__ . '/includes/ticket.php';

$u = requerir_login();
$pdo = db();
$esAdmin = $u['rol'] === 'ADMIN';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_post();
    $id = (int) ($_POST['id_venta'] ?? 0);
    // Solo se vuelve a listados propios del sistema (nunca a una URL externa)
    $volver = (string) ($_POST['volver'] ?? '');
    if (!preg_match('/^(ventas|caja_mi|cierres)\.php(\?[A-Za-z0-9_=&%.\-]*)?$/', $volver)) $volver = '';
    if (($_POST['accion'] ?? '') === 'anular') {
        $error = intentar(fn() => anular_venta($pdo, (int) $u['id_empleado'], $id, (string) ($_POST['motivo'] ?? '')));
        if ($error === null) {
            $n = valor($pdo, "SELECT CONCAT(serie, '-', LPAD(numero, 8, '0')) FROM comprobante WHERE id_venta = ?", [$id]);
            flash('ok', 'Venta ' . $n . ' anulada. El stock de sus productos se devolvió al inventario.');
        } else {
            flash('error', $error);
        }
    }
    redirigir($volver !== '' ? $volver : 'venta_ver.php?id=' . $id);
}

$id = (int) ($_GET['id'] ?? 0);
$v = $id > 0 ? datos_comprobante($pdo, $id, $u) : null;
$tituloLista = $esAdmin ? 'Historial' : 'Mis ventas';

if ($v === null) {
    http_response_code(404);
    pagina_inicio($u, 'Venta no encontrada', 'ventas');
    echo '<section class="tarjeta">' . estado_vacio('receipt', 'No encontramos esa venta',
        $esAdmin ? 'Puede que el número no exista. Búscala en el historial por su comprobante o por el cliente.'
                 : 'Puede que no exista o que la haya cobrado otra persona: aquí solo ves las ventas que cobraste.',
        '<a class="btn" href="ventas.php">' . icono('arrow-l') . ' Ir a ' . e($tituloLista) . '</a>') . '</section>';
    pagina_fin();
    exit;
}

$anulada = $v['estado'] === 'ANULADA';
$medios = medios_pago();
$m = $medios[$v['medio_pago']] ?? [$v['medio_pago'], 'cash'];
$fotos = [];
$st = $pdo->prepare('SELECT p.codigo, p.foto, p.nombre, c.nombre AS categoria, c.icono AS cat_icono, c.color AS cat_color
                       FROM detalle_venta d JOIN producto p ON p.id_producto = d.id_producto JOIN categoria c ON c.id_categoria = p.id_categoria
                      WHERE d.id_venta = ?');
$st->execute([$id]);
foreach ($st as $p) $fotos[$p['codigo']] = $p;

$acciones = '<a class="btn btn-sec" href="ventas.php">' . icono('arrow-l') . ' ' . e($tituloLista) . '</a>'
    . ' <button type="button" class="btn" id="imprimir">' . icono('printer') . ' Imprimir <kbd class="kbd-btn">P</kbd></button>';
$atajos = [['tecla' => 'P', 'texto' => 'Imprimir el comprobante']];
if ($esAdmin && !$anulada) $atajos[] = ['tecla' => 'A', 'texto' => 'Anular la venta'];

pagina_inicio($u, ($v['tipo'] === 'FACTURA' ? 'Factura ' : 'Boleta ') . $v['numero_texto'], 'ventas', [
    'subtitulo' => 'Emitida el ' . fecha_fmt($v['fecha_venta']) . ' por ' . $v['cajero'] . '.',
    'acciones' => $acciones,
    'atajos' => $atajos,
]);
?>
<?php if ($anulada): ?>
  <div class="alerta alerta-error no-imprimir"><?= icono('ban') ?><div><strong>Venta anulada</strong> el <?= e(fecha_fmt($v['fecha_anulacion'])) ?>
    por <?= e($v['anulado_por']) ?>. Motivo: «<?= e($v['motivo_anulacion']) ?>». El stock se devolvió y no cuenta en la caja ni en los reportes.</div></div>
<?php endif; ?>

<div class="ver-venta">
  <section class="tarjeta ver-ticket" aria-label="Comprobante para imprimir">
    <?= ticket_html($v) ?>
  </section>

  <aside class="ver-resumen no-imprimir">
    <section class="tarjeta">
      <div class="tarjeta-cab"><h2><?= icono('receipt') ?> Resumen</h2></div>
      <dl class="datos-lista">
        <dt>Estado</dt><dd><?= $anulada ? chip('Anulada', 'error', 'ban') : chip('Emitida', 'ok', 'check') ?></dd>
        <dt>Total</dt><dd><strong class="total-grande<?= $anulada ? ' tachado' : '' ?>"><?= e(soles($v['total'])) ?></strong></dd>
        <dt>Cliente</dt><dd><?= e($v['nombre_razon_social']) ?><small class="muted bloque mono"><?= e($v['tipo_documento'] . ' ' . $v['numero_documento']) ?></small></dd>
        <dt>Pago</dt><dd><?= icono($m[1]) ?> <?= e($m[0]) ?><?php if ($v['medio_pago'] === 'EFECTIVO'): ?><small class="muted bloque">Recibió <?= e(soles($v['monto_recibido'])) ?> · vuelto <?= e(soles($v['vuelto'])) ?></small><?php endif; ?></dd>
        <dt>Cajero</dt><dd><?= e($v['cajero']) ?><small class="muted bloque">Caja #<?= (int) $v['id_caja'] ?></small></dd>
      </dl>
    </section>

    <section class="tarjeta">
      <div class="tarjeta-cab"><h2><?= icono('box') ?> Productos <span class="chip chip-neutro"><?= count($v['items']) ?></span></h2></div>
      <ul class="ver-items">
        <?php foreach ($v['items'] as $it): $p = $fotos[$it['codigo']] ?? ['codigo' => $it['codigo'], 'foto' => null, 'nombre' => $it['nombre'], 'categoria' => '', 'cat_icono' => 'caja', 'cat_color' => '#0f766e']; ?>
          <li><?= foto_producto($p, 'mini') ?>
            <div><strong><?= e($it['nombre']) ?></strong><?= $it['marca'] ? ' <span class="prod-marca">' . e($it['marca']) . '</span>' : '' ?>
              <small class="muted bloque"><?= e(cantidad_fmt($it['cantidad'], $it['unidad_medida'])) ?> <?= e($it['unidad_medida']) ?> × <?= e(soles($it['precio_unitario'])) ?></small></div>
            <strong class="num"><?= e(soles($it['subtotal'])) ?></strong></li>
        <?php endforeach; ?>
      </ul>
    </section>

    <?php if ($esAdmin && !$anulada): ?>
      <section class="tarjeta zona-peligro">
        <div class="tarjeta-cab"><h2><?= icono('ban') ?> Anular venta</h2></div>
        <p class="muted">Úsalo si hubo un error o una devolución. Devuelve el stock y la venta deja de contar en la caja. No se puede deshacer.</p>
        <button type="button" class="btn btn-peligro btn-bloque" id="btn-anular" data-anular="<?= $id ?>" data-num="<?= e($v['numero_texto']) ?>"
                data-total="<?= e(soles($v['total'])) ?>" data-cliente="<?= e($v['nombre_razon_social']) ?>"><?= icono('ban') ?> Anular esta venta <kbd class="kbd-btn">A</kbd></button>
      </section>
    <?php endif; ?>
  </aside>
</div>

<?php if ($esAdmin && !$anulada) require __DIR__ . '/includes/form_anular.php'; ?>
<?php pagina_fin($esAdmin && !$anulada ? ['assets/js/venta_ver.js', 'assets/js/anular.js'] : ['assets/js/venta_ver.js']); ?>
