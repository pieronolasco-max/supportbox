<?php
/**
 * Inicio. FUNCIONALIDAD NUEVA: el original llevaba al menú sin un panel de indicadores;
 * aquí se muestra el estado de la caja, las ventas del día, el stock bajo y accesos rápidos.
 */
require_once __DIR__ . '/includes/funciones.php';

$u = requerir_login();
if ($u['rol'] !== 'ADMIN') {
    redirigir(inicio_de($u));   // el vendedor no tiene «Inicio» en su menú (pedido para supportBox)
}
$pdo = db();
$esAdmin = $u['rol'] === 'ADMIN';
$id = (int) $u['id_empleado'];

// Ventas de hoy: el vendedor ve solo las suyas; el administrador, todas (regla de permisos)
$filtro = $esAdmin ? '' : ' AND id_empleado = ' . $id;
$hoy = fila($pdo, "SELECT COUNT(*) AS n, COALESCE(SUM(total), 0) AS total FROM venta WHERE estado = 'EMITIDA' AND fecha_venta >= CURDATE()" . $filtro);
$anuladasHoy = (int) valor($pdo, "SELECT COUNT(*) FROM venta WHERE estado = 'ANULADA' AND fecha_venta >= CURDATE()" . $filtro);
$stockBajo = $pdo->query("SELECT codigo, nombre, marca, unidad_medida, stock_actual, stock_minimo FROM producto
                           WHERE estado = 'A' AND stock_actual <= stock_minimo
                           ORDER BY (stock_actual = 0) DESC, stock_actual / NULLIF(stock_minimo, 0), nombre LIMIT 6")->fetchAll();
$nStockBajo = (int) valor($pdo, "SELECT COUNT(*) FROM producto WHERE estado = 'A' AND stock_actual <= stock_minimo");
$nProductos = (int) valor($pdo, "SELECT COUNT(*) FROM producto WHERE estado = 'A'");
$ultimas = $pdo->query("SELECT v.id_venta, v.fecha_venta, v.total, v.estado, c.serie, c.numero, cl.nombre_razon_social AS cliente
                          FROM venta v JOIN comprobante c ON c.id_venta = v.id_venta JOIN cliente cl ON cl.id_cliente = v.id_cliente
                         WHERE v.fecha_venta >= CURDATE()" . str_replace('id_empleado', 'v.id_empleado', $filtro) . "
                         ORDER BY v.id_venta DESC LIMIT 5")->fetchAll();
$miCaja = caja_abierta_de($pdo, $id);
$otraCaja = $miCaja === null ? caja_abierta_negocio($pdo) : null;

$h = (int) date('G');
$saludo = $h < 12 ? 'Buenos días' : ($h < 19 ? 'Buenas tardes' : 'Buenas noches');
$dias = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
$meses = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
$fechaLarga = $dias[(int) date('w')] . ' ' . date('j') . ' de ' . $meses[(int) date('n')] . ' de ' . date('Y');

$accionVenta = pagina_disponible('venta_nueva.php')
    ? '<a class="btn" href="venta_nueva.php">' . icono('cart') . ' Nueva venta <kbd class="kbd-btn">F2</kbd></a>'
    : '<span class="btn deshabilitado" data-tip="Disponible en la Fase 6">' . icono('cart') . ' Nueva venta</span>';

pagina_inicio($u, $saludo . ', ' . explode(' ', $u['nombre'])[0], 'inicio', [
    'subtitulo' => ucfirst($fechaLarga) . ' · ' . ($esAdmin ? 'Administrador' : 'Vendedor'),
    'acciones' => $accionVenta,
]);
?>

<?php if (!$miCaja): ?>
  <div class="alerta <?= $otraCaja ? 'alerta-aviso' : 'alerta-info' ?>">
    <?= icono($otraCaja ? 'alert' : 'info') ?>
    <div>
      <?php if ($otraCaja): ?>
        <strong>La caja del negocio está abierta por <?= e($otraCaja['empleado']) ?></strong> (desde las <?= e(date('H:i', strtotime($otraCaja['fecha_apertura']))) ?>).
        Solo puede haber una caja abierta a la vez; para vender tú, esa persona debe cerrarla primero.
      <?php else: ?>
        <strong>Tu caja está cerrada.</strong> Para registrar ventas primero debes abrirla con el fondo de caja.
        <?php if (pagina_disponible('caja_mi.php')): ?> <a href="caja_mi.php">Abrir mi caja</a><?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<section class="rejilla rejilla-4" aria-label="Indicadores del día">
  <div class="tarjeta kpi">
    <span class="kpi-ico t-acento"><?= icono('receipt') ?></span>
    <div><div class="kpi-valor"><?= (int) $hoy['n'] ?></div><div class="kpi-etiqueta"><?= $esAdmin ? 'Ventas de hoy' : 'Mis ventas de hoy' ?></div></div>
  </div>
  <div class="tarjeta kpi">
    <span class="kpi-ico t-ok"><?= icono('cash') ?></span>
    <div><div class="kpi-valor"><?= e(soles($hoy['total'])) ?></div><div class="kpi-etiqueta">Vendido hoy (sin anuladas)</div></div>
  </div>
  <div class="tarjeta kpi" data-tip="Productos activos cuyo stock actual es igual o menor a su stock mínimo">
    <span class="kpi-ico <?= $nStockBajo > 0 ? 't-aviso' : 't-ok' ?>"><?= icono($nStockBajo > 0 ? 'alert' : 'box') ?></span>
    <div><div class="kpi-valor"><?= $nStockBajo ?> <small class="muted" style="font-size:.9rem;font-weight:500">de <?= $nProductos ?></small></div><div class="kpi-etiqueta">Productos con stock bajo</div></div>
  </div>
  <div class="tarjeta kpi">
    <span class="kpi-ico <?= $anuladasHoy > 0 ? 't-error' : 't-info' ?>"><?= icono('ban') ?></span>
    <div><div class="kpi-valor"><?= $anuladasHoy ?></div><div class="kpi-etiqueta">Ventas anuladas hoy</div></div>
  </div>
</section>

<div class="rejilla rejilla-2" style="margin-top:1rem">
  <section class="tarjeta">
    <div class="tarjeta-cab">
      <h2><?= icono('receipt') ?> Últimas ventas de hoy</h2>
      <?php if (pagina_disponible('ventas.php')): ?><a class="btn btn-sec btn-chico" href="ventas.php">Ver historial</a><?php endif; ?>
    </div>
    <?php if (!$ultimas): ?>
      <?= estado_vacio('inbox', 'Aún no hay ventas hoy', 'Cuando registres una venta aparecerá aquí con su comprobante y total.') ?>
    <?php else: ?>
      <div class="tabla-wrap"><table class="tabla apilable">
        <thead><tr><th>Comprobante</th><th>Cliente</th><th>Hora</th><th class="num">Total</th></tr></thead>
        <tbody>
        <?php foreach ($ultimas as $v): ?>
          <tr class="<?= $v['estado'] === 'ANULADA' ? 'inactivo' : '' ?>">
            <td class="mono"><?= e($v['serie'] . '-' . str_pad((string) $v['numero'], 8, '0', STR_PAD_LEFT)) ?>
              <?= $v['estado'] === 'ANULADA' ? chip('Anulada', 'error') : '' ?></td>
            <td><?= e($v['cliente']) ?></td>
            <td><?= e(date('H:i', strtotime($v['fecha_venta']))) ?></td>
            <td class="num"><?= e(soles($v['total'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    <?php endif; ?>
  </section>

  <section class="tarjeta">
    <div class="tarjeta-cab">
      <h2><?= icono('alert') ?> Stock bajo</h2>
      <?php if (pagina_disponible('productos.php')): ?><a class="btn btn-sec btn-chico" href="productos.php?stock=bajo">Ver todos</a><?php endif; ?>
    </div>
    <?php if (!$stockBajo): ?>
      <?= estado_vacio('check', 'Todo el stock está en orden', 'Ningún producto activo está en su stock mínimo o por debajo.') ?>
    <?php else: ?>
      <div class="tabla-wrap"><table class="tabla apilable">
        <thead><tr><th>Producto</th><th class="num">Stock</th><th class="num">Mínimo</th></tr></thead>
        <tbody>
        <?php foreach ($stockBajo as $p): ?>
          <tr>
            <td><span class="mono muted"><?= e($p['codigo']) ?></span> <?= e($p['nombre']) ?><?= $p['marca'] ? ' <span class="prod-marca">' . e($p['marca']) . '</span>' : '' ?></td>
            <td class="num"><?= (float) $p['stock_actual'] == 0 ? chip('Agotado', 'error') : chip(cantidad_fmt($p['stock_actual'], $p['unidad_medida']) . ' ' . $p['unidad_medida'], 'aviso') ?></td>
            <td class="num"><?= e(cantidad_fmt($p['stock_minimo'], $p['unidad_medida'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    <?php endif; ?>
  </section>
</div>

<section class="tarjeta" style="margin-top:1rem">
  <div class="tarjeta-cab"><h2><?= icono('home') ?> Accesos rápidos</h2></div>
  <div class="accesos">
  <?php foreach (menu_para($u) as $g): foreach ($g['items'] as $i):
      if ($i['id'] === 'inicio') continue;
      $listo = pagina_disponible($i['archivo']); ?>
    <a class="acceso<?= $listo ? '' : ' deshabilitado' ?>" href="<?= $listo ? e($i['archivo']) : '#' ?>" <?= $listo ? '' : 'aria-disabled="true" tabindex="-1"' ?>>
      <?= icono($i['icono']) ?>
      <strong><?= e($i['texto']) ?><?php if (!empty($i['atajo'])): ?> <kbd><?= e($i['atajo']) ?></kbd><?php endif; ?></strong>
      <small><?= $listo ? e($g['grupo'] ?: 'General') : 'Disponible en la Fase ' . (int) $i['fase'] ?></small>
    </a>
  <?php endforeach; endforeach; ?>
  </div>
</section>

<?php pagina_fin(); ?>
