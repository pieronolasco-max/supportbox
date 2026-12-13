<?php
/**
 * Historial de ventas (references/04: «Lista con filtros (fecha, estado); vendedor solo ve las suyas, ADMIN todas.
 * Detalle de venta/comprobante. Botón Anular (solo ADMIN) con motivo obligatorio»). Para el vendedor se llama «Mis ventas».
 * La anulación se procesa en venta_ver.php (anular_venta() de app/ventas.php).
 * FUNCIONALIDAD NUEVA: totales del periodo, búsqueda en vivo por comprobante o cliente, filtro por cajero y por medio
 * de pago, atajos de fechas (Hoy, 7 días, 30 días) y anular desde la lista con el motivo en una ventana.
 */
require_once __DIR__ . '/includes/funciones.php';

$u = requerir_login();
$pdo = db();
$esAdmin = $u['rol'] === 'ADMIN';
$titulo = $esAdmin ? 'Historial de ventas' : 'Mis ventas';

$fechaValida = fn($f) => is_string($f) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) && checkdate((int) substr($f, 5, 2), (int) substr($f, 8, 2), (int) substr($f, 0, 4));
$hasta = $fechaValida($_GET['hasta'] ?? null) ? $_GET['hasta'] : date('Y-m-d');
$desde = $fechaValida($_GET['desde'] ?? null) ? $_GET['desde'] : date('Y-m-d', strtotime('-6 days'));
$avisoFechas = null;
if ($desde > $hasta) {
    [$desde, $hasta] = [$hasta, $desde];
    $avisoFechas = 'La fecha «desde» era posterior a «hasta»: se intercambiaron.';
}
// El vendedor solo ve sus ventas: el filtro se fija en el servidor, no depende del formulario
$idCajero = $esAdmin ? (int) ($_GET['cajero'] ?? 0) : (int) $u['id_empleado'];
$medios = medios_pago();
$medio = isset($medios[$_GET['medio'] ?? '']) ? $_GET['medio'] : '';

const LIMITE_HISTORIAL = 1000;
$params = [$desde, $hasta];
$sql = "SELECT v.id_venta, v.fecha_venta, v.total, v.estado, v.motivo_anulacion, c.tipo, c.serie, c.numero,
               cl.tipo_documento, cl.numero_documento, cl.nombre_razon_social,
               CONCAT(e.nombres, ' ', e.apellidos) AS cajero, pg.medio_pago,
               (SELECT COUNT(*) FROM detalle_venta d WHERE d.id_venta = v.id_venta) AS lineas
          FROM venta v
          JOIN comprobante c ON c.id_venta = v.id_venta
          JOIN cliente cl ON cl.id_cliente = v.id_cliente
          JOIN empleado e ON e.id_empleado = v.id_empleado
          LEFT JOIN pago pg ON pg.id_venta = v.id_venta
         WHERE v.fecha_venta >= ? AND v.fecha_venta < DATE_ADD(?, INTERVAL 1 DAY)";
if ($idCajero) { $sql .= ' AND v.id_empleado = ?'; $params[] = $idCajero; }
if ($medio !== '') { $sql .= ' AND pg.medio_pago = ?'; $params[] = $medio; }
$sql .= ' ORDER BY v.fecha_venta DESC, v.id_venta DESC LIMIT ' . (LIMITE_HISTORIAL + 1);
$st = $pdo->prepare($sql);
$st->execute($params);
$ventas = $st->fetchAll();
$recortado = count($ventas) > LIMITE_HISTORIAL;
if ($recortado) array_pop($ventas);

// Totales del periodo en céntimos (las anuladas no suman)
$t = ['emitidas' => 0, 'anuladas' => 0, 'vendido' => 0];
foreach ($ventas as $v) {
    if ($v['estado'] === 'ANULADA') { $t['anuladas']++; continue; }
    $t['emitidas']++;
    $t['vendido'] += centimos($v['total']);
}
$promedio = $t['emitidas'] ? intdiv($t['vendido'] + intdiv($t['emitidas'], 2), $t['emitidas']) : 0;

$cajeros = $esAdmin ? $pdo->query("SELECT DISTINCT e.id_empleado, CONCAT(e.nombres, ' ', e.apellidos) AS n FROM empleado e JOIN venta v ON v.id_empleado = e.id_empleado ORDER BY n")->fetchAll() : [];
$filtrosExtra = array_filter(['cajero' => $esAdmin && $idCajero ? $idCajero : null, 'medio' => $medio ?: null]);
$url = fn(array $q) => 'ventas.php?' . http_build_query($q + $filtrosExtra);
$volver = 'ventas.php?' . http_build_query(['desde' => $desde, 'hasta' => $hasta] + $filtrosExtra);
$puedeVender = pagina_disponible('venta_nueva.php');

pagina_inicio($u, $titulo, 'ventas', [
    'subtitulo' => $esAdmin ? 'Todas las ventas del negocio. Abre una para ver o reimprimir su comprobante, o para anularla.'
                            : 'Las ventas que cobraste. Abre una para ver o reimprimir su comprobante.',
    'acciones' => $puedeVender ? '<a class="btn" href="venta_nueva.php">' . icono('cart') . ' Nueva venta <kbd class="kbd-btn">F2</kbd></a>' : '',
    'atajos' => [['tecla' => '/', 'texto' => 'Buscar comprobante o cliente']],
]);
?>
<?php if ($avisoFechas): ?><div class="alerta alerta-aviso"><?= icono('info') ?><div><?= e($avisoFechas) ?></div></div><?php endif; ?>

<section class="rejilla rejilla-4" aria-label="Resumen del periodo">
  <div class="tarjeta kpi"><span class="kpi-ico t-acento"><?= icono('receipt') ?></span><div><div class="kpi-valor"><?= $t['emitidas'] ?></div><div class="kpi-etiqueta">Ventas emitidas</div></div></div>
  <div class="tarjeta kpi"><span class="kpi-ico t-ok"><?= icono('chart') ?></span><div><div class="kpi-valor"><?= e(soles($t['vendido'] / 100)) ?></div><div class="kpi-etiqueta">Total vendido <?= ayuda_tip('Suma de las ventas emitidas del periodo, con IGV. Las anuladas no cuentan.') ?></div></div></div>
  <div class="tarjeta kpi"><span class="kpi-ico t-info"><?= icono('cash') ?></span><div><div class="kpi-valor"><?= e(soles($promedio / 100)) ?></div><div class="kpi-etiqueta">Ticket promedio</div></div></div>
  <div class="tarjeta kpi"><span class="kpi-ico <?= $t['anuladas'] ? 't-error' : 't-ok' ?>"><?= icono('ban') ?></span><div><div class="kpi-valor"><?= $t['anuladas'] ?></div><div class="kpi-etiqueta">Anuladas</div></div></div>
</section>

<section class="tarjeta" style="margin-top:1rem">
  <form method="get" class="barra-filtros" data-validar id="form-fechas">
    <div class="campo campo-en-linea">
      <label for="desde">Desde</label>
      <input type="date" id="desde" name="desde" value="<?= e($desde) ?>" max="<?= e(date('Y-m-d')) ?>" required data-msg-requerido="Elige la fecha inicial.">
    </div>
    <div class="campo campo-en-linea">
      <label for="hasta">Hasta</label>
      <input type="date" id="hasta" name="hasta" value="<?= e($hasta) ?>" max="<?= e(date('Y-m-d')) ?>" required data-msg-requerido="Elige la fecha final." data-validador="hastaMayor">
    </div>
    <?php if ($esAdmin): ?>
      <select name="cajero" aria-label="Filtrar por cajero" onchange="this.form.requestSubmit()">
        <option value="">Todos los cajeros</option>
        <?php foreach ($cajeros as $cj): ?><option value="<?= (int) $cj['id_empleado'] ?>" <?= $idCajero === (int) $cj['id_empleado'] ? 'selected' : '' ?>><?= e($cj['n']) ?></option><?php endforeach; ?>
      </select>
    <?php endif; ?>
    <select name="medio" aria-label="Filtrar por medio de pago" onchange="this.form.requestSubmit()">
      <option value="">Todos los medios de pago</option>
      <?php foreach ($medios as $clave => [$texto]): ?><option value="<?= e($clave) ?>" <?= $medio === $clave ? 'selected' : '' ?>><?= e($texto) ?></option><?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-sec"><?= icono('filter') ?> Aplicar</button>
    <span class="atajos-fecha">
      <a href="<?= e($url(['desde' => date('Y-m-d'), 'hasta' => date('Y-m-d')])) ?>">Hoy</a> ·
      <a href="<?= e($url([])) ?>">7 días</a> ·
      <a href="<?= e($url(['desde' => date('Y-m-d', strtotime('-29 days')), 'hasta' => date('Y-m-d')])) ?>">30 días</a>
    </span>
  </form>

  <div class="barra-filtros">
    <div class="filtros-rapidos" role="group" aria-label="Filtrar por estado">
      <button type="button" class="filtro activo" data-filtro="todas" aria-pressed="true">Todas <span><?= count($ventas) ?></span></button>
      <button type="button" class="filtro" data-filtro="EMITIDA" aria-pressed="false"><?= icono('check') ?> Emitidas <span><?= $t['emitidas'] ?></span></button>
      <button type="button" class="filtro" data-filtro="ANULADA" aria-pressed="false"><?= icono('ban') ?> Anuladas <span><?= $t['anuladas'] ?></span></button>
    </div>
    <div class="control buscador">
      <?= icono('search') ?>
      <input type="search" id="buscar" placeholder="N.º de comprobante, cliente o documento…" aria-label="Buscar venta" data-buscar autocomplete="off">
    </div>
    <span class="muted" id="contador" aria-live="polite"></span>
  </div>

  <?php if ($recortado): ?>
    <div class="alerta alerta-aviso"><?= icono('info') ?><div>Se muestran las <?= LIMITE_HISTORIAL ?> ventas más recientes del periodo. Acorta el rango de fechas para ver las demás.</div></div>
  <?php endif; ?>

  <?php if (!$ventas): ?>
    <?= estado_vacio('receipt', 'No hay ventas en estas fechas',
        $esAdmin ? 'Prueba con un rango más amplio o quita los filtros de cajero y medio de pago.' : 'Prueba con un rango más amplio. Aquí aparece cada venta que cobres.',
        '<a class="btn btn-sec" href="' . e('ventas.php?desde=' . date('Y-m-d', strtotime('-29 days'))) . '">Ver últimos 30 días</a>'
        . ($puedeVender ? ' <a class="btn" href="venta_nueva.php">' . icono('cart') . ' Nueva venta</a>' : '')) ?>
  <?php else: ?>
    <div class="tabla-wrap" id="tabla-wrap">
      <table class="tabla apilable" id="tabla">
        <thead><tr><th>Comprobante</th><th>Fecha</th><th>Cliente</th><?= $esAdmin ? '<th>Cajero</th>' : '' ?><th>Pago</th><th class="num">Total</th><th>Estado</th><th class="acciones">Acciones</th></tr></thead>
        <tbody>
        <?php foreach ($ventas as $v):
            $num = $v['serie'] . '-' . str_pad((string) $v['numero'], 8, '0', STR_PAD_LEFT);
            $anulada = $v['estado'] === 'ANULADA';
            $m = $medios[$v['medio_pago']] ?? [$v['medio_pago'], 'cash']; ?>
          <tr data-grupo="<?= e($v['estado']) ?>" class="<?= $anulada ? 'inactivo' : '' ?>"
              data-texto="<?= e($num . ' ' . $v['numero'] . ' ' . $v['nombre_razon_social'] . ' ' . $v['numero_documento'] . ' ' . $v['cajero']) ?>">
            <td><div><a class="mono" href="venta_ver.php?id=<?= (int) $v['id_venta'] ?>"><?= e($num) ?></a>
              <small class="muted bloque"><?= $v['tipo'] === 'FACTURA' ? 'Factura' : 'Boleta' ?> · <?= (int) $v['lineas'] ?> producto(s)</small></div></td>
            <td><?= e(fecha_fmt($v['fecha_venta'])) ?></td>
            <td><div><?= e($v['nombre_razon_social']) ?><small class="muted bloque mono"><?= e($v['tipo_documento'] . ' ' . $v['numero_documento']) ?></small></div></td>
            <?= $esAdmin ? '<td>' . e($v['cajero']) . '</td>' : '' ?>
            <td><span class="medio-chip"><?= icono($m[1]) ?> <?= e($m[0]) ?></span></td>
            <td class="num"><?= $anulada ? '<s>' . e(soles($v['total'])) . '</s>' : '<strong>' . e(soles($v['total'])) . '</strong>' ?></td>
            <td><?= $anulada
                ? '<span class="chip chip-error" data-tip="' . e('Motivo: ' . $v['motivo_anulacion']) . '">' . icono('ban') . ' Anulada</span>'
                : '<span class="chip chip-ok">' . icono('check') . ' Emitida</span>' ?></td>
            <td class="acciones">
              <a class="btn-icono" href="venta_ver.php?id=<?= (int) $v['id_venta'] ?>" aria-label="Ver comprobante <?= e($num) ?>" data-tip="Ver e imprimir" data-tip-lado="abajo-izq"><?= icono('eye') ?></a>
              <?php if ($esAdmin && !$anulada): ?>
                <button type="button" class="btn-icono peligro" data-anular="<?= (int) $v['id_venta'] ?>" data-num="<?= e($num) ?>" data-total="<?= e(soles($v['total'])) ?>"
                        data-cliente="<?= e($v['nombre_razon_social']) ?>" aria-label="Anular <?= e($num) ?>" data-tip="Anular venta" data-tip-lado="abajo-izq"><?= icono('ban') ?></button>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div id="sin-resultados" hidden><?= estado_vacio('search', 'Ninguna venta coincide', 'Revisa el número o el nombre, o elige «Todas» en el estado.') ?></div>
  <?php endif; ?>
</section>

<?php if ($esAdmin) require __DIR__ . '/includes/form_anular.php'; ?>
<?php pagina_fin($esAdmin ? ['assets/js/ventas.js', 'assets/js/anular.js'] : ['assets/js/ventas.js']); ?>
