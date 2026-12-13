<?php
/**
 * Cierres de caja (solo ADMIN; references/03: «lista de cajas cerradas, el ADMIN ve todas, el vendedor las suyas».
 * En supportBox el vendedor ve sus últimos cierres dentro de Mi caja, porque su menú no incluye esta pantalla).
 * FUNCIONALIDAD NUEVA: filtros por fecha y cajero, totales del periodo, filtro «con diferencia» y detalle de cada cierre.
 */
require_once __DIR__ . '/includes/funciones.php';
require_once __DIR__ . '/app/caja.php';

$u = pagina_admin('Cierres de caja', 'cierres');
$pdo = db();

$fechaValida = fn($f) => is_string($f) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) && checkdate((int) substr($f, 5, 2), (int) substr($f, 8, 2), (int) substr($f, 0, 4));
$hasta = $fechaValida($_GET['hasta'] ?? null) ? $_GET['hasta'] : date('Y-m-d');
$desde = $fechaValida($_GET['desde'] ?? null) ? $_GET['desde'] : date('Y-m-d', strtotime('-29 days'));
$avisoFechas = null;
if ($desde > $hasta) {
    [$desde, $hasta] = [$hasta, $desde];
    $avisoFechas = 'La fecha «desde» era posterior a «hasta»: se intercambiaron.';
}
$idCajero = (int) ($_GET['cajero'] ?? 0);

$sql = "SELECT c.*, CONCAT(e.nombres, ' ', e.apellidos) AS cajero
          FROM caja c JOIN empleado e ON e.id_empleado = c.id_empleado
         WHERE c.estado = 'CERRADA' AND c.fecha_cierre >= ? AND c.fecha_cierre < DATE_ADD(?, INTERVAL 1 DAY)"
     . ($idCajero ? ' AND c.id_empleado = ?' : '') . ' ORDER BY c.fecha_cierre DESC, c.id_caja DESC LIMIT 1000';
$st = $pdo->prepare($sql);
$st->execute($idCajero ? [$desde, $hasta, $idCajero] : [$desde, $hasta]);
$cierres = $st->fetchAll();

$cajeros = $pdo->query("SELECT DISTINCT e.id_empleado, CONCAT(e.nombres, ' ', e.apellidos) AS n FROM empleado e JOIN caja c ON c.id_empleado = e.id_empleado ORDER BY n")->fetchAll();
$abierta = caja_abierta_negocio($pdo);

// Totales del periodo (en céntimos para no acumular errores)
$sum = ['ventas' => 0, 'vendido' => 0, 'dif' => 0, 'con_dif' => 0];
$paraJs = [];
foreach ($cierres as $c) {
    $vendido = centimos($c['total_efectivo']) + centimos($c['total_tarjeta']) + centimos($c['total_yape_plin']) + centimos($c['total_transferencia']);
    $sum['ventas'] += (int) $c['num_ventas'];
    $sum['vendido'] += $vendido;
    $sum['dif'] += centimos($c['diferencia']);
    $sum['con_dif'] += centimos($c['diferencia']) !== 0 ? 1 : 0;
    $paraJs[(int) $c['id_caja']] = [
        'cajero' => $c['cajero'], 'apertura' => fecha_fmt($c['fecha_apertura']), 'cierre' => fecha_fmt($c['fecha_cierre']),
        'duracion' => duracion_desde($c['fecha_apertura'], $c['fecha_cierre']), 'num_ventas' => (int) $c['num_ventas'],
        'monto_inicial' => $c['monto_inicial'], 'efectivo' => $c['total_efectivo'], 'tarjeta' => $c['total_tarjeta'],
        'yape_plin' => $c['total_yape_plin'], 'transferencia' => $c['total_transferencia'], 'vendido' => number_format($vendido / 100, 2, '.', ''),
        'esperado' => $c['efectivo_esperado'], 'contado' => $c['efectivo_contado'], 'diferencia' => $c['diferencia'], 'observacion' => $c['observacion'],
    ];
}
$sumDif = $sum['dif'];

$url = fn(array $q) => 'cierres.php?' . http_build_query(array_filter($q + ['cajero' => $idCajero ?: null]));
pagina_inicio($u, 'Cierres de caja', 'cierres', ['subtitulo' => 'Historial de turnos cerrados: cuánto se vendió, cuánto se esperaba y cuánto se contó.']);
?>
<?php if ($abierta): ?>
  <div class="alerta alerta-info"><?= icono('clock') ?><div>Caja abierta ahora por <strong><?= e($abierta['empleado']) ?></strong>
    desde las <?= e(date('H:i', strtotime($abierta['fecha_apertura']))) ?> (hace <?= e(duracion_desde($abierta['fecha_apertura'])) ?>). Aparecerá aquí cuando la cierre.</div></div>
<?php endif; ?>
<?php if ($avisoFechas): ?><div class="alerta alerta-aviso"><?= icono('info') ?><div><?= e($avisoFechas) ?></div></div><?php endif; ?>

<section class="rejilla rejilla-4" aria-label="Resumen del periodo">
  <div class="tarjeta kpi"><span class="kpi-ico t-acento"><?= icono('archive') ?></span><div><div class="kpi-valor"><?= count($cierres) ?></div><div class="kpi-etiqueta">Cierres</div></div></div>
  <div class="tarjeta kpi"><span class="kpi-ico t-info"><?= icono('receipt') ?></span><div><div class="kpi-valor"><?= $sum['ventas'] ?></div><div class="kpi-etiqueta">Ventas emitidas</div></div></div>
  <div class="tarjeta kpi"><span class="kpi-ico t-ok"><?= icono('chart') ?></span><div><div class="kpi-valor"><?= e(soles($sum['vendido'] / 100)) ?></div><div class="kpi-etiqueta">Total vendido</div></div></div>
  <div class="tarjeta kpi"><span class="kpi-ico <?= $sumDif === 0 ? 't-ok' : ($sumDif > 0 ? 't-info' : 't-error') ?>"><?= icono('scale') ?></span><div>
    <div class="kpi-valor"><?= ($sumDif > 0 ? '+' : ($sumDif < 0 ? '−' : '')) . e(soles(abs($sumDif) / 100)) ?></div>
    <div class="kpi-etiqueta">Diferencia neta <?= ayuda_tip('Suma de sobrantes (+) y faltantes (−) de todos los cierres del periodo. ' . $sum['con_dif'] . ' cierre(s) con diferencia.') ?></div></div></div>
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
    <select name="cajero" aria-label="Filtrar por cajero" onchange="this.form.requestSubmit()">
      <option value="">Todos los cajeros</option>
      <?php foreach ($cajeros as $cj): ?><option value="<?= (int) $cj['id_empleado'] ?>" <?= $idCajero === (int) $cj['id_empleado'] ? 'selected' : '' ?>><?= e($cj['n']) ?></option><?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-sec"><?= icono('filter') ?> Aplicar</button>
    <span class="atajos-fecha">
      <a href="<?= e($url(['desde' => date('Y-m-d'), 'hasta' => date('Y-m-d')])) ?>">Hoy</a> ·
      <a href="<?= e($url(['desde' => date('Y-m-d', strtotime('-6 days')), 'hasta' => date('Y-m-d')])) ?>">7 días</a> ·
      <a href="<?= e($url([])) ?>">30 días</a>
    </span>
  </form>
  <div class="filtros-rapidos" role="group" aria-label="Filtrar por diferencia">
    <button type="button" class="filtro activo" data-filtro="todos" aria-pressed="true">Todos <span><?= count($cierres) ?></span></button>
    <button type="button" class="filtro" data-filtro="cuadra" aria-pressed="false"><?= icono('check') ?> Cuadran <span><?= count($cierres) - $sum['con_dif'] ?></span></button>
    <button type="button" class="filtro" data-filtro="diferencia" aria-pressed="false"><?= icono('alert') ?> Con diferencia <span><?= $sum['con_dif'] ?></span></button>
  </div>

  <?php if (!$cierres): ?>
    <?= estado_vacio('archive', 'No hay cierres en estas fechas', 'Prueba con un rango más amplio o con «Todos los cajeros». Los turnos aparecen aquí al cerrarse en Mi caja.',
        '<a class="btn btn-sec" href="' . e('cierres.php?desde=' . date('Y-m-d', strtotime('-89 days'))) . '">Ver últimos 90 días</a>') ?>
  <?php else: ?>
    <div class="tabla-wrap" id="tabla-wrap">
      <table class="tabla apilable" id="tabla">
        <thead><tr><th>Cierre</th><th>Cajero</th><th class="num">Ventas</th><th class="num">Vendido</th><th class="num">Esperado</th><th class="num">Contado</th><th>Diferencia</th><th class="acciones">Detalle</th></tr></thead>
        <tbody>
        <?php foreach ($cierres as $c): $j = $paraJs[(int) $c['id_caja']]; ?>
          <tr data-grupo="<?= centimos($c['diferencia']) === 0 ? 'cuadra' : 'diferencia' ?>">
            <td><?= e(fecha_fmt($c['fecha_cierre'])) ?><small class="muted bloque"><?= e($j['duracion']) ?> de turno</small></td>
            <td><?= e($c['cajero']) ?></td>
            <td class="num"><?= (int) $c['num_ventas'] ?></td>
            <td class="num"><?= e(soles($j['vendido'])) ?></td>
            <td class="num"><?= e(soles($c['efectivo_esperado'])) ?></td>
            <td class="num"><?= e(soles($c['efectivo_contado'])) ?></td>
            <td><?= chip_diferencia($c['diferencia']) ?><?= $c['observacion'] ? ' <span data-tip="' . e($c['observacion']) . '">' . icono('info') . '</span>' : '' ?></td>
            <td class="acciones"><button type="button" class="btn-icono" data-detalle="<?= (int) $c['id_caja'] ?>" aria-label="Ver detalle del cierre" data-tip="Ver detalle" data-tip-lado="abajo-izq"><?= icono('eye') ?></button></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div id="sin-resultados" hidden><?= estado_vacio('search', 'Ningún cierre con ese filtro', 'Elige «Todos» para ver todos los cierres del periodo.') ?></div>
  <?php endif; ?>
</section>

<dialog class="modal" id="modal-cierre" aria-labelledby="md-titulo">
  <div class="modal-cab"><span class="modal-ico t-acento"><?= icono('archive') ?></span><h2 id="md-titulo">Detalle del cierre</h2>
    <button type="button" class="btn-icono" data-cerrar-modal aria-label="Cerrar"><?= icono('x') ?></button></div>
  <div class="modal-cuerpo" id="md-cuerpo"></div>
  <div class="modal-pie"><button type="button" class="btn btn-sec" data-cerrar-modal>Cerrar</button></div>
</dialog>

<?php pagina_fin(['assets/js/cierres.js'], ['cierres' => $paraJs]); ?>
