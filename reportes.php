<?php
/**
 * Reportes (references/06): los 5 reportes administrativos simples del original como tablas HTML, con filtro de
 * fechas y botón imprimir. Solo ventas EMITIDAS (las anuladas no cuentan). Solo ADMIN.
 *   dia       Ventas por día            medio     Por medio de pago        vendedor  Por vendedor
 *   productos Productos más vendidos (límite 1–100)                       stock     Stock bajo (sin fechas)
 * FUNCIONALIDAD NUEVA: totales y % de participación con barra, días sin ventas visibles, atajos de fechas,
 * marca y categoría en productos, faltante en stock bajo y encabezado propio al imprimir.
 */
require_once __DIR__ . '/includes/funciones.php';

$u = pagina_admin('Reportes', 'reportes');
$pdo = db();

$reportes = [
    'dia'       => ['Ventas por día', 'calendar', 'Cuánto se vendió cada día del periodo.'],
    'medio'     => ['Por medio de pago', 'cash', 'Cómo pagaron los clientes: efectivo, tarjeta, Yape/Plin o transferencia.'],
    'vendedor'  => ['Por vendedor', 'users', 'Cuánto vendió cada persona en el periodo.'],
    'productos' => ['Más vendidos', 'box', 'Los productos que más salieron, por cantidad vendida.'],
    'stock'     => ['Stock bajo', 'alert', 'Productos activos con stock en el mínimo o por debajo. No depende de las fechas.'],
];
$r = isset($reportes[$_GET['r'] ?? '']) ? $_GET['r'] : 'dia';

$fechaValida = fn($f) => is_string($f) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) && checkdate((int) substr($f, 5, 2), (int) substr($f, 8, 2), (int) substr($f, 0, 4));
$hasta = $fechaValida($_GET['hasta'] ?? null) ? $_GET['hasta'] : date('Y-m-d');
$desde = $fechaValida($_GET['desde'] ?? null) ? $_GET['desde'] : date('Y-m-01');
$avisoFechas = null;
if ($desde > $hasta) {
    [$desde, $hasta] = [$hasta, $desde];
    $avisoFechas = 'La fecha «desde» era posterior a «hasta»: se intercambiaron.';
}
$limite = (int) ($_GET['limite'] ?? 10);
if ($limite < 1 || $limite > 100) {
    $avisoFechas = 'El límite debe estar entre 1 y 100: se usó 10.';
    $limite = 10;
}

$consulta = function (string $sql, array $p = []) use ($pdo) {
    $st = $pdo->prepare($sql);
    $st->execute($p);
    return $st->fetchAll();
};
$rango = [$desde, $hasta];
$enRango = "v.estado = 'EMITIDA' AND v.fecha_venta >= ? AND v.fecha_venta < DATE_ADD(?, INTERVAL 1 DAY)";
$filas = [];
$medios = medios_pago();

if ($r === 'dia') {
    $porDia = [];
    foreach ($consulta("SELECT DATE(v.fecha_venta) AS dia, COUNT(*) AS n_ventas, SUM(v.total) AS total
                          FROM venta v WHERE $enRango GROUP BY DATE(v.fecha_venta) ORDER BY dia", $rango) as $f) {
        $porDia[$f['dia']] = $f;
    }
    // Se muestran también los días sin ventas (si el rango no es enorme), para ver los huecos
    $dias = (int) ((strtotime($hasta) - strtotime($desde)) / 86400) + 1;
    if ($dias <= 366) {
        for ($d = strtotime($desde); $d <= strtotime($hasta); $d += 86400) {
            $k = date('Y-m-d', $d);
            $filas[] = $porDia[$k] ?? ['dia' => $k, 'n_ventas' => 0, 'total' => '0.00'];
        }
    } else {
        $filas = array_values($porDia);
    }
} elseif ($r === 'medio') {
    $filas = $consulta("SELECT p.medio_pago, COUNT(*) AS n_ventas, SUM(v.total) AS total
                          FROM venta v JOIN pago p ON p.id_venta = v.id_venta
                         WHERE $enRango GROUP BY p.medio_pago ORDER BY total DESC", $rango);
} elseif ($r === 'vendedor') {
    $filas = $consulta("SELECT CONCAT(e.nombres, ' ', e.apellidos) AS vendedor, e.rol, COUNT(*) AS n_ventas, SUM(v.total) AS total
                          FROM venta v JOIN empleado e ON e.id_empleado = v.id_empleado
                         WHERE $enRango GROUP BY e.id_empleado ORDER BY total DESC", $rango);
} elseif ($r === 'productos') {
    // LIMIT no se puede vincular como texto: se castea a int y se concatena (references/06)
    $filas = $consulta("SELECT pr.codigo, pr.nombre, pr.marca, pr.unidad_medida, c.nombre AS categoria, c.icono AS cat_icono, c.color AS cat_color,
                               SUM(d.cantidad) AS cantidad, SUM(d.subtotal) AS importe, COUNT(DISTINCT v.id_venta) AS n_ventas
                          FROM detalle_venta d JOIN venta v ON v.id_venta = d.id_venta
                          JOIN producto pr ON pr.id_producto = d.id_producto JOIN categoria c ON c.id_categoria = pr.id_categoria
                         WHERE $enRango GROUP BY pr.id_producto ORDER BY cantidad DESC, importe DESC LIMIT " . (int) $limite, $rango);
} else {
    $filas = $consulta("SELECT p.codigo, p.nombre, p.marca, p.unidad_medida, p.stock_actual, p.stock_minimo,
                               c.nombre AS categoria, c.icono AS cat_icono, c.color AS cat_color
                          FROM producto p JOIN categoria c ON c.id_categoria = p.id_categoria
                         WHERE p.estado = 'A' AND p.stock_actual <= p.stock_minimo ORDER BY (p.stock_actual = 0) DESC, p.nombre");
}

// Totales del periodo (en céntimos)
$tot = ['n' => 0, 'total' => 0];
foreach ($filas as $f) {
    $tot['n'] += (int) ($f['n_ventas'] ?? 0);
    $tot['total'] += centimos($f['total'] ?? $f['importe'] ?? 0);
}
$pct = fn($c) => $tot['total'] > 0 ? round($c * 100 / $tot['total'], 1) : 0;
$barra = fn($c) => '<span class="barra-pct" aria-hidden="true"><span style="width:' . max(0, min(100, $pct($c))) . '%"></span></span>';

$q = fn(array $extra) => 'reportes.php?' . http_build_query($extra + ['r' => $r, 'desde' => $desde, 'hasta' => $hasta] + ($r === 'productos' ? ['limite' => $limite] : []));
$diasSemana = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
$conFechas = $r !== 'stock';

pagina_inicio($u, 'Reportes', 'reportes', [
    'subtitulo' => 'Solo cuentan las ventas emitidas: las anuladas no suman. Elige el reporte y el periodo.',
    'acciones' => '<button type="button" class="btn btn-sec" id="imprimir">' . icono('printer') . ' Imprimir <kbd class="kbd-btn">P</kbd></button>',
    'atajos' => [['tecla' => 'P', 'texto' => 'Imprimir el reporte'], ['tecla' => '1', 'texto' => 'Cambiar de reporte (1 a 5)']],
]);
?>
<nav class="pestanas no-imprimir" aria-label="Reportes">
  <?php $i = 0; foreach ($reportes as $clave => [$texto, $ico]): $i++; ?>
    <a href="<?= e($q(['r' => $clave])) ?>" class="pestana<?= $clave === $r ? ' activa' : '' ?>" <?= $clave === $r ? 'aria-current="page"' : '' ?> data-tecla="<?= $i ?>"
       data-tip="Tecla <?= $i ?>" data-tip-lado="abajo"><?= icono($ico) ?> <?= e($texto) ?></a>
  <?php endforeach; ?>
</nav>

<?php if ($avisoFechas): ?><div class="alerta alerta-aviso no-imprimir"><?= icono('info') ?><div><?= e($avisoFechas) ?></div></div><?php endif; ?>

<section class="tarjeta reporte">
  <header class="reporte-cab solo-imprimir">
    <strong><?= e(NEGOCIO_NOMBRE) ?></strong> · RUC <?= e(NEGOCIO_RUC) ?>
    <h2><?= e($reportes[$r][0]) ?></h2>
    <p><?= $conFechas ? 'Del ' . e(date('d/m/Y', strtotime($desde))) . ' al ' . e(date('d/m/Y', strtotime($hasta))) . ' · ' : '' ?>Generado el <?= e(date('d/m/Y H:i')) ?> por <?= e($u['nombre']) ?></p>
  </header>

  <div class="tarjeta-cab no-imprimir">
    <div><h2><?= icono($reportes[$r][1]) ?> <?= e($reportes[$r][0]) ?></h2><p class="muted reporte-desc"><?= e($reportes[$r][2]) ?></p></div>
  </div>

  <?php if ($conFechas): ?>
    <form method="get" class="barra-filtros no-imprimir" data-validar id="form-fechas">
      <input type="hidden" name="r" value="<?= e($r) ?>">
      <div class="campo campo-en-linea">
        <label for="desde">Desde</label>
        <input type="date" id="desde" name="desde" value="<?= e($desde) ?>" max="<?= e(date('Y-m-d')) ?>" required data-msg-requerido="Elige la fecha inicial.">
      </div>
      <div class="campo campo-en-linea">
        <label for="hasta">Hasta</label>
        <input type="date" id="hasta" name="hasta" value="<?= e($hasta) ?>" max="<?= e(date('Y-m-d')) ?>" required data-msg-requerido="Elige la fecha final." data-validador="hastaMayor">
      </div>
      <?php if ($r === 'productos'): ?>
        <div class="campo campo-en-linea campo-limite">
          <label for="limite">Mostrar</label>
          <input type="number" id="limite" name="limite" value="<?= $limite ?>" min="1" max="100" step="1" required inputmode="numeric"
                 data-msg-requerido="Escribe cuántos productos mostrar." data-msg-min="Elige entre 1 y 100 productos." data-msg-max="Elige entre 1 y 100 productos.">
        </div>
      <?php endif; ?>
      <button type="submit" class="btn btn-sec"><?= icono('filter') ?> Aplicar</button>
      <span class="atajos-fecha">
        <a href="<?= e($q(['desde' => date('Y-m-d'), 'hasta' => date('Y-m-d')])) ?>">Hoy</a> ·
        <a href="<?= e($q(['desde' => date('Y-m-d', strtotime('-6 days')), 'hasta' => date('Y-m-d')])) ?>">7 días</a> ·
        <a href="<?= e($q(['desde' => date('Y-m-01'), 'hasta' => date('Y-m-d')])) ?>">Este mes</a> ·
        <a href="<?= e($q(['desde' => date('Y-m-01', strtotime('first day of last month')), 'hasta' => date('Y-m-t', strtotime('first day of last month'))])) ?>">Mes pasado</a>
      </span>
    </form>

    <dl class="reporte-resumen">
      <div><dt>Ventas emitidas</dt><dd><?= $r === 'productos' ? '—' : $tot['n'] ?></dd></div>
      <div><dt><?= $r === 'productos' ? 'Importe de estos productos' : 'Total vendido' ?></dt><dd><?= e(soles($tot['total'] / 100)) ?></dd></div>
      <div><dt>Ticket promedio</dt><dd><?= $r !== 'productos' && $tot['n'] ? e(soles(round($tot['total'] / $tot['n']) / 100)) : '—' ?></dd></div>
    </dl>
  <?php endif; ?>

  <?php if (!$filas || ($r === 'dia' && $tot['n'] === 0)): ?>
    <?= $r === 'stock'
        ? estado_vacio('check', 'Ningún producto con stock bajo', 'Todos los productos activos están por encima de su stock mínimo.')
        : estado_vacio('chart', 'No hay ventas en este periodo', 'Prueba con un rango más amplio, por ejemplo «Mes pasado». Las ventas anuladas no aparecen en los reportes.') ?>
  <?php else: ?>
    <div class="tabla-wrap">
      <table class="tabla apilable tabla-reporte">
      <?php if ($r === 'dia'): ?>
        <thead><tr><th>Día</th><th class="num">Ventas</th><th class="num">Total</th><th class="col-pct">% del periodo</th></tr></thead>
        <tbody>
        <?php foreach ($filas as $f): $c = centimos($f['total']); $ts = strtotime($f['dia']); ?>
          <tr class="<?= (int) $f['n_ventas'] === 0 ? 'inactivo' : '' ?>">
            <td><?= e($diasSemana[(int) date('w', $ts)] . ' ' . date('d/m/Y', $ts)) ?></td>
            <td class="num"><?= (int) $f['n_ventas'] ?></td>
            <td class="num"><?= e(soles($f['total'])) ?></td>
            <td class="col-pct"><span class="pct"><?= $barra($c) ?> <?= $pct($c) ?> %</span></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      <?php elseif ($r === 'medio'): ?>
        <thead><tr><th>Medio de pago</th><th class="num">Ventas</th><th class="num">Total</th><th class="col-pct">% del total</th></tr></thead>
        <tbody>
        <?php foreach ($filas as $f): $c = centimos($f['total']); $m = $medios[$f['medio_pago']] ?? [$f['medio_pago'], 'cash']; ?>
          <tr><td><span class="medio-chip"><?= icono($m[1]) ?> <?= e($m[0]) ?></span></td><td class="num"><?= (int) $f['n_ventas'] ?></td>
            <td class="num"><?= e(soles($f['total'])) ?></td><td class="col-pct"><span class="pct"><?= $barra($c) ?> <?= $pct($c) ?> %</span></td></tr>
        <?php endforeach; ?>
        </tbody>
      <?php elseif ($r === 'vendedor'): ?>
        <thead><tr><th>Vendedor</th><th class="num">Ventas</th><th class="num">Total</th><th class="num">Ticket promedio</th><th class="col-pct">% del total</th></tr></thead>
        <tbody>
        <?php foreach ($filas as $f): $c = centimos($f['total']); ?>
          <tr><td><?= e($f['vendedor']) ?><?= $f['rol'] === 'ADMIN' ? ' <small class="muted">(administrador)</small>' : '' ?></td>
            <td class="num"><?= (int) $f['n_ventas'] ?></td><td class="num"><?= e(soles($f['total'])) ?></td>
            <td class="num"><?= e(soles(round($c / max(1, (int) $f['n_ventas'])) / 100)) ?></td>
            <td class="col-pct"><span class="pct"><?= $barra($c) ?> <?= $pct($c) ?> %</span></td></tr>
        <?php endforeach; ?>
        </tbody>
      <?php elseif ($r === 'productos'): ?>
        <thead><tr><th class="num">#</th><th>Producto</th><th>Categoría</th><th class="num">Cantidad</th><th class="num">Ventas</th><th class="num">Importe</th></tr></thead>
        <tbody>
        <?php foreach ($filas as $i => $f): ?>
          <tr><td class="num"><?= $i + 1 ?></td>
            <td><div><?= e($f['nombre']) ?><?= $f['marca'] ? ' <span class="prod-marca">' . e($f['marca']) . '</span>' : '' ?><small class="muted bloque mono"><?= e($f['codigo']) ?></small></div></td>
            <td><?= cat_chip(['nombre' => $f['categoria'], 'icono' => $f['cat_icono'], 'color' => $f['cat_color']]) ?></td>
            <td class="num"><strong><?= e(cantidad_fmt($f['cantidad'], $f['unidad_medida'])) ?></strong> <?= e($f['unidad_medida']) ?></td>
            <td class="num"><?= (int) $f['n_ventas'] ?></td>
            <td class="num"><?= e(soles($f['importe'])) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      <?php else: ?>
        <thead><tr><th>Producto</th><th>Categoría</th><th class="num">Stock actual</th><th class="num">Stock mínimo</th><th class="num">Falta para el mínimo</th></tr></thead>
        <tbody>
        <?php foreach ($filas as $f): $agotado = milesimas($f['stock_actual']) === 0; $falta = (milesimas($f['stock_minimo']) - milesimas($f['stock_actual'])) / 1000; ?>
          <tr><td><div><?= e($f['nombre']) ?><?= $f['marca'] ? ' <span class="prod-marca">' . e($f['marca']) . '</span>' : '' ?><small class="muted bloque mono"><?= e($f['codigo']) ?></small></div></td>
            <td><?= cat_chip(['nombre' => $f['categoria'], 'icono' => $f['cat_icono'], 'color' => $f['cat_color']]) ?></td>
            <td class="num"><?= $agotado ? chip('Agotado', 'error', 'ban') : '<strong class="txt-aviso">' . e(cantidad_fmt($f['stock_actual'], $f['unidad_medida'])) . '</strong> ' . e($f['unidad_medida']) ?></td>
            <td class="num"><?= e(cantidad_fmt($f['stock_minimo'], $f['unidad_medida'])) ?> <?= e($f['unidad_medida']) ?></td>
            <td class="num"><?= $falta > 0 ? e(cantidad_fmt($falta, $f['unidad_medida'])) . ' ' . e($f['unidad_medida']) : '<span class="muted">En el mínimo</span>' ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      <?php endif; ?>
      <?php if (in_array($r, ['dia', 'medio', 'vendedor'], true)): ?>
        <tfoot><tr><th>Total</th><th class="num"><?= $tot['n'] ?></th><th class="num"><?= e(soles($tot['total'] / 100)) ?></th><?= $r === 'vendedor' ? '<th></th>' : '' ?><th class="col-pct">100 %</th></tr></tfoot>
      <?php endif; ?>
      </table>
    </div>
    <?php if ($r === 'stock'): ?>
      <p class="muted no-imprimir" style="margin-bottom:0"><?= icono('info') ?> <?= count($filas) ?> producto(s). Para reponer, usa «Ingresar stock» en <a href="productos.php">Productos</a>.</p>
    <?php elseif ($r === 'productos'): ?>
      <p class="muted no-imprimir" style="margin-bottom:0"><?= icono('info') ?> Ordenado por cantidad vendida. Los productos por KG cuentan kilos y los por unidad cuentan unidades.</p>
    <?php endif; ?>
  <?php endif; ?>
</section>

<?php pagina_fin(['assets/js/reportes.js']); ?>
