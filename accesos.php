<?php
/** Auditoría de accesos (solo ADMIN): tabla acceso_log, más recientes primero, con filtro de fechas. */
require_once __DIR__ . '/includes/funciones.php';

$u = pagina_admin('Accesos', 'accesos');
$pdo = db();

$fechaValida = fn($f) => is_string($f) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) && checkdate((int) substr($f, 5, 2), (int) substr($f, 8, 2), (int) substr($f, 0, 4));
$hasta = $fechaValida($_GET['hasta'] ?? null) ? $_GET['hasta'] : date('Y-m-d');
$desde = $fechaValida($_GET['desde'] ?? null) ? $_GET['desde'] : date('Y-m-d', strtotime('-6 days'));
$avisoFechas = null;
if ($desde > $hasta) {
    [$desde, $hasta] = [$hasta, $desde];
    $avisoFechas = 'La fecha «desde» era posterior a «hasta»: se intercambiaron.';
}
$limite = 1000;
$st = $pdo->prepare("SELECT a.fecha, a.usuario, a.resultado, a.origen, CONCAT(e.nombres, ' ', e.apellidos) AS empleado
                       FROM acceso_log a LEFT JOIN empleado e ON e.id_empleado = a.id_empleado
                      WHERE a.fecha >= ? AND a.fecha < DATE_ADD(?, INTERVAL 1 DAY)
                      ORDER BY a.id_acceso DESC LIMIT $limite");
$st->execute([$desde, $hasta]);
$filas = $st->fetchAll();
$bloqueadasAhora = $pdo->query("SELECT CONCAT(nombres, ' ', apellidos) AS n, usuario, bloqueado_hasta FROM empleado WHERE bloqueado_hasta > NOW()")->fetchAll();

const RESULTADOS = [
    'EXITO'               => ['Ingreso correcto', 'ok', 'check', 'exito'],
    'CLAVE_INCORRECTA'    => ['Contraseña incorrecta', 'aviso', 'alert', 'fallido'],
    'USUARIO_INEXISTENTE' => ['Usuario inexistente', 'aviso', 'user', 'fallido'],
    'USUARIO_INACTIVO'    => ['Usuario inactivo', 'neutro', 'ban', 'fallido'],
    'CUENTA_BLOQUEADA'    => ['Intento con cuenta bloqueada', 'error', 'lock', 'bloqueo'],
    'BLOQUEO_APLICADO'    => ['Se bloqueó la cuenta', 'error', 'lock', 'bloqueo'],
];
$cuenta = ['exito' => 0, 'fallido' => 0, 'bloqueo' => 0];
foreach ($filas as $f) {
    $cuenta[RESULTADOS[$f['resultado']][3]]++;
}

pagina_inicio($u, 'Accesos', 'accesos', ['subtitulo' => 'Registro de cada intento de inicio de sesión: quién, cuándo, desde dónde y con qué resultado.']);
?>
<?php if ($bloqueadasAhora): ?>
  <div class="alerta alerta-error"><?= icono('lock') ?><div>
    <strong><?= count($bloqueadasAhora) ?> cuenta(s) bloqueada(s) ahora:</strong>
    <?= e(implode(', ', array_map(fn($b) => $b['n'] . ' (hasta ' . date('H:i', strtotime($b['bloqueado_hasta'])) . ')', $bloqueadasAhora))) ?>.
    <a href="empleados.php">Desbloquear en Empleados</a></div></div>
<?php endif; ?>
<?php if ($avisoFechas): ?><div class="alerta alerta-aviso"><?= icono('info') ?><div><?= e($avisoFechas) ?></div></div><?php endif; ?>

<section class="rejilla rejilla-3" aria-label="Resumen del periodo">
  <div class="tarjeta kpi"><span class="kpi-ico t-ok"><?= icono('check') ?></span><div><div class="kpi-valor"><?= $cuenta['exito'] ?></div><div class="kpi-etiqueta">Ingresos correctos</div></div></div>
  <div class="tarjeta kpi"><span class="kpi-ico t-aviso"><?= icono('alert') ?></span><div><div class="kpi-valor"><?= $cuenta['fallido'] ?></div><div class="kpi-etiqueta">Intentos fallidos</div></div></div>
  <div class="tarjeta kpi"><span class="kpi-ico t-error"><?= icono('lock') ?></span><div><div class="kpi-valor"><?= $cuenta['bloqueo'] ?></div><div class="kpi-etiqueta">Eventos de bloqueo</div></div></div>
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
    <button type="submit" class="btn btn-sec"><?= icono('filter') ?> Aplicar fechas</button>
    <span class="atajos-fecha">
      <a href="accesos.php?desde=<?= date('Y-m-d') ?>&amp;hasta=<?= date('Y-m-d') ?>">Hoy</a> ·
      <a href="accesos.php">7 días</a> ·
      <a href="accesos.php?desde=<?= date('Y-m-d', strtotime('-29 days')) ?>&amp;hasta=<?= date('Y-m-d') ?>">30 días</a>
    </span>
  </form>
  <div class="filtros-rapidos" role="group" aria-label="Filtrar por resultado">
    <button type="button" class="filtro activo" data-filtro="todos" aria-pressed="true">Todos <span><?= count($filas) ?></span></button>
    <button type="button" class="filtro" data-filtro="exito" aria-pressed="false"><?= icono('check') ?> Correctos <span><?= $cuenta['exito'] ?></span></button>
    <button type="button" class="filtro" data-filtro="fallido" aria-pressed="false"><?= icono('alert') ?> Fallidos <span><?= $cuenta['fallido'] ?></span></button>
    <button type="button" class="filtro" data-filtro="bloqueo" aria-pressed="false"><?= icono('lock') ?> Bloqueos <span><?= $cuenta['bloqueo'] ?></span></button>
  </div>
  <div class="barra-filtros">
    <div class="control buscador"><?= icono('search') ?>
      <input type="search" id="buscar" placeholder="Buscar usuario, empleado u origen (IP)…" aria-label="Buscar en accesos" data-buscar autocomplete="off"></div>
    <span class="muted" id="contador" aria-live="polite"></span>
  </div>

  <?php if (!$filas): ?>
    <?= estado_vacio('shield', 'No hay intentos de ingreso en estas fechas', 'Prueba con un rango más amplio, por ejemplo «30 días».') ?>
  <?php else: ?>
    <?php if (count($filas) === $limite): ?><div class="alerta alerta-info"><?= icono('info') ?><div>Se muestran los <?= $limite ?> más recientes del periodo. Acorta el rango de fechas para ver los anteriores.</div></div><?php endif; ?>
    <div class="tabla-wrap" id="tabla-wrap">
      <table class="tabla apilable" id="tabla">
        <thead><tr><th>Fecha y hora</th><th>Usuario escrito</th><th>Empleado</th><th>Resultado</th><th>Origen <?= ayuda_tip('Dirección IP desde donde se intentó ingresar') ?></th></tr></thead>
        <tbody>
        <?php foreach ($filas as $f): [$txt, $tipo, $ico, $grupo] = RESULTADOS[$f['resultado']]; ?>
          <tr data-grupo="<?= $grupo ?>" data-texto="<?= e($f['usuario'] . ' ' . ($f['empleado'] ?? '') . ' ' . $f['origen'] . ' ' . $txt) ?>">
            <td style="white-space:nowrap"><?= e(date('d/m/Y H:i:s', strtotime($f['fecha']))) ?></td>
            <td class="mono"><?= e($f['usuario'] ?? '—') ?></td>
            <td><?= $f['empleado'] ? e($f['empleado']) : '<span class="muted">— no existe —</span>' ?></td>
            <td><?= chip($txt, $tipo, $ico) ?></td>
            <td class="mono muted"><?= e($f['origen'] ?? '') ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div id="sin-resultados" hidden><?= estado_vacio('search', 'Nada coincide con el filtro', 'Cambia el filtro de resultado o la búsqueda.') ?></div>
  <?php endif; ?>
</section>

<?php pagina_fin(['assets/js/accesos.js']); ?>
