<?php
/** Clientes: vendedor y ADMIN registran y editan; solo ADMIN activa/desactiva (references/03). */
require_once __DIR__ . '/includes/funciones.php';
require_once __DIR__ . '/app/personas.php';

$u = requerir_login();
$pdo = db();
$esAdmin = $u['rol'] === 'ADMIN';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_post();
    $accion = $_POST['accion'] ?? '';
    $id = ($_POST['id_cliente'] ?? '') === '' ? null : (int) $_POST['id_cliente'];
    if ($accion === 'guardar') {
        $error = intentar(fn() => guardar_cliente($pdo, $u['id_empleado'], $id, $_POST));
        if ($error === null) {
            flash('ok', $id === null ? 'Cliente registrado.' : 'Datos del cliente actualizados.');
            redirigir('clientes.php');
        }
        reabrir_modal('modal-cliente', $_POST, $error);
    } elseif ($accion === 'estado') {
        $estado = ($_POST['estado'] ?? '') === 'A' ? 'A' : 'I';
        $error = intentar(fn() => cambiar_estado_cliente($pdo, $u['id_empleado'], (int) $id, $estado));
        flash($error === null ? 'ok' : 'error', $error ?? ($estado === 'A' ? 'Cliente activado.' : 'Cliente desactivado: ya no se podrá elegir en Nueva venta.'));
        redirigir('clientes.php');
    }
}

$clientes = $pdo->query("SELECT c.*, COUNT(v.id_venta) AS compras, MAX(v.fecha_venta) AS ultima
                           FROM cliente c LEFT JOIN venta v ON v.id_cliente = c.id_cliente AND v.estado = 'EMITIDA'
                          GROUP BY c.id_cliente ORDER BY c.estado, c.nombre_razon_social")->fetchAll();
$cuenta = ['activos' => 0, 'inactivos' => 0, 'DNI' => 0, 'RUC' => 0, 'CE' => 0];
$paraJs = [];
foreach ($clientes as $c) {
    $cuenta[$c['estado'] === 'A' ? 'activos' : 'inactivos']++;
    $cuenta[$c['tipo_documento']]++;
    $paraJs[(int) $c['id_cliente']] = [
        'id_cliente' => (int) $c['id_cliente'], 'tipo_documento' => $c['tipo_documento'], 'numero_documento' => $c['numero_documento'],
        'nombre_razon_social' => $c['nombre_razon_social'], 'telefono' => $c['telefono'] ?? '', 'direccion' => $c['direccion'] ?? '',
    ];
}

pagina_inicio($u, 'Clientes', 'clientes', [
    'subtitulo' => 'Toda venta se emite a un cliente identificado (DNI, RUC o carné de extranjería).',
    'acciones'  => '<button type="button" class="btn" data-nuevo-cliente>' . icono('plus') . ' Nuevo cliente <kbd class="kbd-btn">N</kbd></button>',
    'atajos'    => [['tecla' => 'N', 'texto' => 'Nuevo cliente']],
]);
?>
<section class="tarjeta">
  <div class="filtros-rapidos" role="group" aria-label="Filtros rápidos">
    <button type="button" class="filtro activo" data-filtro="activos" aria-pressed="true"><?= icono('users') ?> Activos <span><?= $cuenta['activos'] ?></span></button>
    <button type="button" class="filtro" data-filtro="DNI" aria-pressed="false">DNI <span><?= $cuenta['DNI'] ?></span></button>
    <button type="button" class="filtro" data-filtro="RUC" aria-pressed="false" data-tip="Solo a clientes con RUC se les puede emitir factura">RUC <span><?= $cuenta['RUC'] ?></span></button>
    <button type="button" class="filtro" data-filtro="CE" aria-pressed="false">CE <span><?= $cuenta['CE'] ?></span></button>
    <button type="button" class="filtro" data-filtro="inactivos" aria-pressed="false"><?= icono('archive') ?> Inactivos <span><?= $cuenta['inactivos'] ?></span></button>
    <button type="button" class="filtro" data-filtro="todos" aria-pressed="false">Todos <span><?= count($clientes) ?></span></button>
  </div>
  <div class="barra-filtros">
    <div class="control buscador">
      <?= icono('search') ?>
      <input type="search" id="buscar" placeholder="Buscar por documento, nombre o teléfono…" aria-label="Buscar cliente" data-buscar autocomplete="off">
    </div>
    <span class="muted" id="contador" aria-live="polite"></span>
  </div>

  <?php if (!$clientes): ?>
    <?= estado_vacio('users', 'Todavía no hay clientes', 'Registra el primero con su DNI, RUC o carné de extranjería.',
        '<button type="button" class="btn" data-nuevo-cliente>' . icono('plus') . ' Registrar cliente</button>') ?>
  <?php else: ?>
    <div class="tabla-wrap" id="tabla-wrap">
      <table class="tabla apilable" id="tabla">
        <thead><tr><th>Documento</th><th>Nombre o razón social</th><th>Teléfono</th><th class="num">Compras</th><th>Estado</th><th class="acciones">Acciones</th></tr></thead>
        <tbody>
        <?php foreach ($clientes as $c): $activo = $c['estado'] === 'A'; $id = (int) $c['id_cliente']; ?>
          <tr class="<?= $activo ? '' : 'inactivo' ?>" data-id="<?= $id ?>" data-estado="<?= e($c['estado']) ?>" data-tipo="<?= e($c['tipo_documento']) ?>"
              data-texto="<?= e($c['numero_documento'] . ' ' . $c['nombre_razon_social'] . ' ' . ($c['telefono'] ?? '') . ' ' . ($c['direccion'] ?? '')) ?>">
            <td><span class="chip chip-<?= $c['tipo_documento'] === 'RUC' ? 'info' : 'neutro' ?>"><?= e($c['tipo_documento']) ?></span> <span class="mono"><?= e($c['numero_documento']) ?></span></td>
            <td class="col-nombre"><strong><?= e($c['nombre_razon_social']) ?></strong><?php if ($c['direccion']): ?><small class="muted bloque"><?= e($c['direccion']) ?></small><?php endif; ?></td>
            <td><?= $c['telefono'] ? e($c['telefono']) : '<span class="muted">—</span>' ?></td>
            <td class="num"><?php if ((int) $c['compras'] > 0): ?><span data-tip="Última compra: <?= e(fecha_fmt($c['ultima'])) ?>"><?= (int) $c['compras'] ?></span><?php else: ?><span class="muted">0</span><?php endif; ?></td>
            <td><?= $activo ? chip('Activo', 'ok', 'check') : chip('Inactivo', 'neutro', 'ban') ?></td>
            <td class="acciones">
              <button type="button" class="btn-icono" data-editar="<?= $id ?>" aria-label="Editar <?= e($c['nombre_razon_social']) ?>" data-tip="Editar datos" data-tip-lado="abajo-izq"><?= icono('edit') ?></button>
              <?php if ($esAdmin): ?>
              <form method="post" class="en-linea"
                    data-confirm="<?= $activo ? '«' . e($c['nombre_razon_social']) . '» ya no podrá elegirse en nuevas ventas. Sus ventas anteriores se conservan.' : '«' . e($c['nombre_razon_social']) . '» volverá a poder elegirse en las ventas.' ?>"
                    data-confirm-titulo="<?= $activo ? '¿Desactivar cliente?' : '¿Activar cliente?' ?>" data-confirm-ok="<?= $activo ? 'Sí, desactivar' : 'Sí, activar' ?>"
                    data-confirm-tipo="<?= $activo ? 'peligro' : 'normal' ?>">
                <?= csrf_campo() ?>
                <input type="hidden" name="accion" value="estado"><input type="hidden" name="id_cliente" value="<?= $id ?>">
                <input type="hidden" name="estado" value="<?= $activo ? 'I' : 'A' ?>">
                <button type="submit" class="btn-icono" aria-label="<?= $activo ? 'Desactivar' : 'Activar' ?> <?= e($c['nombre_razon_social']) ?>" data-tip="<?= $activo ? 'Desactivar' : 'Activar' ?>" data-tip-lado="abajo-izq"><?= icono('power') ?></button>
              </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div id="sin-resultados" hidden>
      <?= estado_vacio('search', 'Ningún cliente coincide', 'Si es un cliente nuevo, regístralo ahora.',
          '<button type="button" class="btn" data-nuevo-cliente data-desde-busqueda>' . icono('plus') . ' Registrar cliente</button> <button type="button" class="btn btn-sec" data-limpiar-filtros>Quitar filtros</button>') ?>
    </div>
  <?php endif; ?>
</section>

<?php include __DIR__ . '/includes/modal_cliente.php'; ?>

<?php pagina_fin(['assets/js/cliente_form.js', 'assets/js/clientes.js'], ['clientes' => $paraJs, 'abrirNuevo' => isset($_GET['nuevo'])]); ?>
