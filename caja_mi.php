<?php
/**
 * Mi caja (references/04): abrir la caja con el monto de apertura, ver el turno (ventas y totales por medio de pago,
 * efectivo esperado) y cerrarla con el efectivo contado. Con diferencia, la observación es obligatoria (cerrar_caja).
 * Solo puede haber UNA caja abierta en todo el negocio.
 * FUNCIONALIDAD NUEVA: diferencia en vivo (cuadra / sobra / falta) mientras se cuenta, confirmación con resumen
 * antes de cerrar, resumen del último cierre y «Mis últimos cierres» (el vendedor no tiene la pantalla Cierres).
 */
require_once __DIR__ . '/includes/funciones.php';
require_once __DIR__ . '/app/caja.php';

$u = requerir_login();
$pdo = db();
$idEmp = (int) $u['id_empleado'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_post();
    $accion = $_POST['accion'] ?? '';
    if ($accion === 'abrir') {
        $error = intentar(fn() => abrir_caja($pdo, $idEmp));
        if ($error === null) {
            $c = caja_abierta_de($pdo, $idEmp);
            flash('ok', 'Caja abierta con ' . soles($c['monto_inicial']) . ' en efectivo. ¡Buen turno!');
        } else {
            flash('error', $error);
        }
        redirigir('caja_mi.php');
    } elseif ($accion === 'cerrar') {
        $contado = str_replace(',', '.', trim((string) ($_POST['efectivo_contado'] ?? '')));
        $obs = (string) ($_POST['observacion'] ?? '');
        $res = null;
        $error = intentar(function () use ($pdo, $idEmp, $contado, $obs, &$res) {
            exigir(preg_match('/^\d{1,8}(\.\d{1,2})?$/', $contado) === 1, 'Escribe el efectivo contado: un monto de 0 o más, con hasta 2 decimales.');
            $res = cerrar_caja($pdo, $idEmp, (float) $contado, $obs);
        });
        if ($error === null) {
            $d = centimos($res['diferencia']);
            flash($d === 0 ? 'ok' : 'aviso', 'Caja cerrada. Esperado ' . soles($res['esperado']) . ', contado ' . soles($res['contado'])
                . ($d === 0 ? ': cuadra exacto.' : ($d > 0 ? ': sobran ' : ': faltan ') . soles(abs($d) / 100) . '.'));
            redirigir('caja_mi.php?cerrada=' . $res['id_caja']);
        }
        $_SESSION['caja_form'] = ['efectivo_contado' => $contado, 'observacion' => $obs, 'error' => $error];
        redirigir('caja_mi.php#cerrar');
    }
}

$miCaja = caja_abierta_de($pdo, $idEmp);
$otraCaja = $miCaja === null ? caja_abierta_negocio($pdo) : null;
$form = $_SESSION['caja_form'] ?? null;
unset($_SESSION['caja_form']);

$medios = medios_pago();
$t = $ventas = null;
if ($miCaja) {
    $t = totales_caja($pdo, (int) $miCaja['id_caja']);
    $esperado = number_format((centimos($miCaja['monto_inicial']) + centimos($t['efectivo'])) / 100, 2, '.', '');
    $totalTurno = number_format((centimos($t['efectivo']) + centimos($t['tarjeta']) + centimos($t['yape_plin']) + centimos($t['transferencia'])) / 100, 2, '.', '');
    $st = $pdo->prepare("SELECT v.id_venta, v.fecha_venta, v.total, v.estado, c.serie, c.numero, cl.nombre_razon_social AS cliente, pg.medio_pago
                           FROM venta v JOIN comprobante c ON c.id_venta = v.id_venta JOIN cliente cl ON cl.id_cliente = v.id_cliente
                           LEFT JOIN pago pg ON pg.id_venta = v.id_venta
                          WHERE v.id_caja = ? ORDER BY v.id_venta DESC");
    $st->execute([$miCaja['id_caja']]);
    $ventas = $st->fetchAll();
    $anuladas = count(array_filter($ventas, fn($v) => $v['estado'] === 'ANULADA'));
} else {
    $montoApertura = monto_proxima_apertura($pdo);
    $fondo = fondo_caja($pdo);
    $ultimoHoy = fila($pdo, "SELECT c.fecha_cierre, CONCAT(e.nombres, ' ', e.apellidos) AS cajero FROM caja c JOIN empleado e ON e.id_empleado = c.id_empleado
                              WHERE c.estado = 'CERRADA' AND c.fecha_cierre >= CURDATE() ORDER BY c.fecha_cierre DESC, c.id_caja DESC LIMIT 1");
}

// Resumen del cierre recién hecho (solo si es del propio empleado)
$cerrada = isset($_GET['cerrada']) ? fila($pdo, "SELECT * FROM caja WHERE id_caja = ? AND id_empleado = ? AND estado = 'CERRADA'", [(int) $_GET['cerrada'], $idEmp]) : null;

$misCierres = $pdo->prepare("SELECT * FROM caja WHERE id_empleado = ? AND estado = 'CERRADA' ORDER BY fecha_cierre DESC, id_caja DESC LIMIT 5");
$misCierres->execute([$idEmp]);
$misCierres = $misCierres->fetchAll();

$hayVenta = pagina_disponible('venta_nueva.php');
$acciones = '';
if ($miCaja && $hayVenta) {
    $acciones = '<a class="btn" href="venta_nueva.php">' . icono('cart') . ' Nueva venta <kbd class="kbd-btn">F2</kbd></a>';
}
pagina_inicio($u, 'Mi caja', 'caja', [
    'subtitulo' => $miCaja ? 'Tu turno está en curso. Al terminar, cuenta el efectivo y cierra la caja.' : 'Abre tu caja para empezar a vender.',
    'acciones'  => $acciones,
    'atajos'    => $miCaja ? [['tecla' => 'C', 'texto' => 'Ir a «Cerrar caja»']] : ($otraCaja ? [] : [['tecla' => 'A', 'texto' => 'Abrir caja']]),
]);
?>

<?php if ($cerrada): ?>
<section class="tarjeta resumen-cierre<?= centimos($cerrada['diferencia']) !== 0 ? ' con-dif' : '' ?>" aria-labelledby="rc-titulo">
  <div class="tarjeta-cab">
    <h2 id="rc-titulo"><?= icono('check') ?> Caja cerrada · <?= e(fecha_fmt($cerrada['fecha_cierre'])) ?></h2>
    <?= chip_diferencia($cerrada['diferencia']) ?>
  </div>
  <dl class="lista-cierre">
    <div><dt>Turno</dt><dd><?= e(date('H:i', strtotime($cerrada['fecha_apertura']))) ?> – <?= e(date('H:i', strtotime($cerrada['fecha_cierre']))) ?> (<?= e(duracion_desde($cerrada['fecha_apertura'], $cerrada['fecha_cierre'])) ?>)</dd></div>
    <div><dt>Ventas</dt><dd><?= (int) $cerrada['num_ventas'] ?></dd></div>
    <div><dt>Esperado</dt><dd><?= e(soles($cerrada['efectivo_esperado'])) ?></dd></div>
    <div><dt>Contado</dt><dd><?= e(soles($cerrada['efectivo_contado'])) ?></dd></div>
  </dl>
  <?php if ($cerrada['observacion']): ?><p class="muted" style="margin:.75rem 0 0"><?= icono('info') ?> <?= e($cerrada['observacion']) ?></p><?php endif; ?>
</section>
<?php endif; ?>

<?php if ($miCaja): ?>
  <!-- ================= Caja abierta ================= -->
  <section class="rejilla rejilla-4" aria-label="Resumen del turno">
    <div class="tarjeta kpi"><span class="kpi-ico t-ok"><?= icono('clock') ?></span><div>
      <div class="kpi-valor"><?= e(date('H:i', strtotime($miCaja['fecha_apertura']))) ?></div>
      <div class="kpi-etiqueta">Abierta hace <?= e(duracion_desde($miCaja['fecha_apertura'])) ?></div></div></div>
    <div class="tarjeta kpi"><span class="kpi-ico t-acento"><?= icono('cash') ?></span><div>
      <div class="kpi-valor"><?= e(soles($miCaja['monto_inicial'])) ?></div>
      <div class="kpi-etiqueta">Monto de apertura <?= ayuda_tip('Efectivo con que empezó la caja: el fondo fijo, o lo contado en el último cierre de hoy.') ?></div></div></div>
    <div class="tarjeta kpi"><span class="kpi-ico t-info"><?= icono('receipt') ?></span><div>
      <div class="kpi-valor"><?= (int) $t['n'] ?></div>
      <div class="kpi-etiqueta">Ventas del turno<?= $anuladas ? ' · ' . $anuladas . ' anulada' . ($anuladas > 1 ? 's' : '') : '' ?></div></div></div>
    <div class="tarjeta kpi"><span class="kpi-ico t-ok"><?= icono('chart') ?></span><div>
      <div class="kpi-valor"><?= e(soles($totalTurno)) ?></div>
      <div class="kpi-etiqueta">Total vendido</div></div></div>
  </section>

  <div class="rejilla rejilla-2 caja-cuerpo">
    <section class="tarjeta">
      <div class="tarjeta-cab"><h2><?= icono('chart') ?> Por medio de pago</h2></div>
      <ul class="medios-lista">
        <?php foreach ($medios as $clave => [$texto, $ico]): $campo = strtolower($clave); ?>
          <li class="<?= centimos($t[$campo]) === 0 ? 'cero' : '' ?>"><span class="medio-ico"><?= icono($ico) ?></span><span><?= e($texto) ?></span><strong><?= e(soles($t[$campo])) ?></strong></li>
        <?php endforeach; ?>
      </ul>
      <div class="esperado">
        <div><span>Monto de apertura</span><span><?= e(soles($miCaja['monto_inicial'])) ?></span></div>
        <div><span>+ Ventas en efectivo</span><span><?= e(soles($t['efectivo'])) ?></span></div>
        <div class="total"><span>Efectivo esperado en caja <?= ayuda_tip('Solo cuenta el efectivo. Tarjeta, Yape/Plin y transferencias no están en el cajón. Las ventas anuladas no cuentan.') ?></span><span><?= e(soles($esperado)) ?></span></div>
      </div>
    </section>

    <section class="tarjeta" id="cerrar" aria-labelledby="cc-titulo">
      <div class="tarjeta-cab"><h2 id="cc-titulo"><?= icono('archive') ?> Cerrar caja</h2></div>
      <?php if ($form && $form['error']): ?>
        <div class="alerta alerta-error" role="alert"><?= icono('alert') ?><div><?= e($form['error']) ?></div></div>
      <?php endif; ?>
      <form method="post" data-validar id="form-cerrar"
            data-confirm="Revisa el resumen antes de cerrar." data-confirm-titulo="¿Cerrar la caja?" data-confirm-ok="Sí, cerrar caja">
        <?= csrf_campo() ?>
        <input type="hidden" name="accion" value="cerrar">
        <div class="campo">
          <label for="contado">Efectivo contado <span class="req" aria-hidden="true">*</span> <?= ayuda_tip('Cuenta billetes y monedas del cajón, incluido el monto de apertura.') ?></label>
          <div class="control prefijo control-grande"><span>S/</span><input type="number" id="contado" name="efectivo_contado" required min="0" max="99999999.99" step="0.01" inputmode="decimal"
                 value="<?= e($form['efectivo_contado'] ?? '') ?>" placeholder="0.00" data-autofoco
                 data-msg-requerido="Escribe cuánto efectivo contaste (0 si no hay)." data-msg-min="El monto no puede ser negativo." data-msg-step="Usa como máximo 2 decimales (céntimos)."></div>
        </div>
        <div class="diferencia" id="diferencia" aria-live="polite" data-esperado="<?= e($esperado) ?>">
          <?= icono('scale') ?><div><strong>Escribe lo que contaste</strong><small>Esperado: <?= e(soles($esperado)) ?></small></div>
        </div>
        <div class="campo">
          <label for="obs">Observación <span class="req" id="obs-req" aria-hidden="true" hidden>*</span></label>
          <textarea id="obs" name="observacion" maxlength="200" data-contador placeholder="Ejemplo: faltan S/ 2.00, se dio vuelto de más"
                    data-msg-requerido="Hay diferencia: explica brevemente por qué para poder cerrar."><?= e($form['observacion'] ?? '') ?></textarea>
          <small class="ayuda" id="obs-ayuda">Opcional si la caja cuadra; obligatoria si hay diferencia.</small>
        </div>
        <button type="submit" class="btn btn-grande btn-bloque"><?= icono('archive') ?> Cerrar caja</button>
        <p class="muted centro" style="margin:.6rem 0 0;font-size:.82rem">Después de cerrar podrás cerrar sesión.</p>
      </form>
    </section>
  </div>

  <section class="tarjeta" style="margin-top:1rem" aria-labelledby="vt-titulo">
    <div class="tarjeta-cab"><h2 id="vt-titulo"><?= icono('receipt') ?> Ventas del turno</h2></div>
    <?php if (!$ventas): ?>
      <?= estado_vacio('receipt', 'Aún no hay ventas en este turno', 'Cuando cobres, aquí verás cada comprobante y cómo se pagó.',
          $hayVenta ? '<a class="btn" href="venta_nueva.php">' . icono('cart') . ' Hacer una venta</a>' : '') ?>
    <?php else: ?>
      <div class="tabla-wrap"><table class="tabla apilable">
        <thead><tr><th>Hora</th><th>Comprobante</th><th>Cliente</th><th>Pago</th><th class="num">Total</th></tr></thead>
        <tbody>
        <?php foreach ($ventas as $v): $anulada = $v['estado'] === 'ANULADA'; $m = $medios[$v['medio_pago']] ?? [$v['medio_pago'], 'cash']; ?>
          <tr class="<?= $anulada ? 'inactivo' : '' ?>">
            <td><?= e(date('H:i', strtotime($v['fecha_venta']))) ?></td>
            <td class="mono"><?= pagina_disponible('venta_ver.php') ? '<a href="venta_ver.php?id=' . (int) $v['id_venta'] . '">' : '' ?><?= e($v['serie'] . '-' . str_pad((string) $v['numero'], 8, '0', STR_PAD_LEFT)) ?><?= pagina_disponible('venta_ver.php') ? '</a>' : '' ?></td>
            <td><?= e($v['cliente']) ?></td>
            <td><?= icono($m[1]) ?> <?= e($m[0]) ?></td>
            <td class="num"><?= $anulada ? '<span data-tip="Anulada: no cuenta para el cierre">' . chip('Anulada', 'neutro', 'ban') . '</span> <s>' . e(soles($v['total'])) . '</s>' : e(soles($v['total'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    <?php endif; ?>
  </section>

<?php elseif ($otraCaja): ?>
  <!-- ================= La caja la tiene otra persona ================= -->
  <section class="tarjeta">
    <?= estado_vacio('lock', 'La caja está abierta por ' . $otraCaja['empleado'],
        'Desde las ' . date('H:i', strtotime($otraCaja['fecha_apertura'])) . ' (hace ' . duracion_desde($otraCaja['fecha_apertura']) . '). '
        . 'Solo puede haber una caja abierta en el negocio: pídele que la cierre para poder abrir la tuya.') ?>
  </section>

<?php else: ?>
  <!-- ================= Caja cerrada: abrir ================= -->
  <section class="tarjeta abrir-caja">
    <span class="abrir-ico"><?= icono('cash') ?></span>
    <h2>Abrir caja</h2>
    <p class="muted">Vas a empezar tu turno con este efectivo en el cajón:</p>
    <div class="abrir-monto"><?= e(soles($montoApertura)) ?></div>
    <p class="muted abrir-origen">
      <?php if ($ultimoHoy && centimos($montoApertura) !== centimos($fondo)): ?>
        Es lo que se contó en el último cierre de hoy (<?= e($ultimoHoy['cajero']) ?>, <?= e(date('H:i', strtotime($ultimoHoy['fecha_cierre']))) ?>).
      <?php elseif ($ultimoHoy): ?>
        Es lo que se contó en el último cierre de hoy (<?= e($ultimoHoy['cajero']) ?>, <?= e(date('H:i', strtotime($ultimoHoy['fecha_cierre']))) ?>), igual al fondo fijo.
      <?php else: ?>
        Es el fondo fijo de caja: el primer turno del día siempre empieza con este monto.
      <?php endif; ?>
      <?= ayuda_tip('Si el último turno cerró hoy, la caja sigue con lo que se contó; si cerró otro día (o es el primero), empieza con el fondo fijo de ' . soles($fondo) . '.') ?>
    </p>
    <form method="post" id="form-abrir">
      <?= csrf_campo() ?>
      <input type="hidden" name="accion" value="abrir">
      <button type="submit" class="btn btn-grande"><?= icono('check') ?> Abrir caja <kbd class="kbd-btn">A</kbd></button>
    </form>
  </section>
<?php endif; ?>

<?php if ($misCierres): ?>
<section class="tarjeta" style="margin-top:1rem" aria-labelledby="mc-titulo">
  <div class="tarjeta-cab"><h2 id="mc-titulo"><?= icono('archive') ?> Mis últimos cierres</h2>
    <?php if ($u['rol'] === 'ADMIN' && pagina_disponible('cierres.php')): ?><a href="cierres.php" class="enlace">Ver todos los cierres</a><?php endif; ?></div>
  <div class="tabla-wrap"><table class="tabla apilable">
    <thead><tr><th>Cierre</th><th>Turno</th><th class="num">Ventas</th><th class="num">Esperado</th><th class="num">Contado</th><th>Diferencia</th></tr></thead>
    <tbody>
    <?php foreach ($misCierres as $c): ?>
      <tr<?= $cerrada && (int) $cerrada['id_caja'] === (int) $c['id_caja'] ? ' class="resaltada"' : '' ?>>
        <td><?= e(fecha_fmt($c['fecha_cierre'])) ?></td>
        <td><?= e(duracion_desde($c['fecha_apertura'], $c['fecha_cierre'])) ?></td>
        <td class="num"><?= (int) $c['num_ventas'] ?></td>
        <td class="num"><?= e(soles($c['efectivo_esperado'])) ?></td>
        <td class="num"><?= e(soles($c['efectivo_contado'])) ?></td>
        <td><?= $c['observacion'] ? '<span data-tip="' . e($c['observacion']) . '">' . chip_diferencia($c['diferencia']) . '</span>' : chip_diferencia($c['diferencia']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<?php endif; ?>

<?php pagina_fin(['assets/js/caja.js']); ?>
