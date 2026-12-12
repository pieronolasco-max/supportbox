<?php
/**
 * Categorías (solo ADMIN): crear, editar, activar/desactivar. No se desactiva con productos activos.
 * FUNCIONALIDAD NUEVA: ícono y color por categoría (se usan en toda la app y en la ilustración de productos sin foto).
 */
require_once __DIR__ . '/includes/funciones.php';
require_once __DIR__ . '/app/catalogo.php';

$u = pagina_admin('Categorías', 'categorias');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_post();
    $accion = $_POST['accion'] ?? '';
    $id = ($_POST['id_categoria'] ?? '') === '' ? null : (int) $_POST['id_categoria'];
    if ($accion === 'guardar') {
        $error = intentar(fn() => guardar_categoria($pdo, $u['id_empleado'], $id, (string) ($_POST['nombre'] ?? ''),
            (string) ($_POST['icono'] ?? 'caja'), (string) ($_POST['color'] ?? '#0f766e')));
        if ($error === null) {
            flash('ok', $id === null ? 'Categoría creada.' : 'Categoría actualizada.');
            redirigir('categorias.php');
        }
        reabrir_modal('modal-categoria', $_POST, $error);
    } elseif ($accion === 'estado') {
        $estado = $_POST['estado'] === 'A' ? 'A' : 'I';
        $error = intentar(fn() => cambiar_estado_categoria($pdo, $u['id_empleado'], (int) $id, $estado));
        flash($error === null ? 'ok' : 'error', $error ?? ($estado === 'A' ? 'Categoría activada.' : 'Categoría desactivada.'));
        redirigir('categorias.php');
    }
}

$categorias = $pdo->query("SELECT c.id_categoria, c.nombre, c.icono, c.color, c.estado,
                                  COUNT(p.id_producto) AS total,
                                  COALESCE(SUM(p.estado = 'A'), 0) AS activos
                             FROM categoria c LEFT JOIN producto p ON p.id_categoria = c.id_categoria
                            GROUP BY c.id_categoria, c.nombre, c.icono, c.color, c.estado
                            ORDER BY c.estado, c.nombre")->fetchAll();
$nombres = array_map(fn($c) => ['id' => (int) $c['id_categoria'], 'nombre' => $c['nombre']], $categorias);

pagina_inicio($u, 'Categorías', 'categorias', [
    'subtitulo' => 'Agrupan los productos del catálogo.',
    'acciones'  => '<button type="button" class="btn" data-nueva-categoria>' . icono('plus') . ' Nueva categoría <kbd class="kbd-btn">N</kbd></button>',
    'atajos'    => [['tecla' => 'N', 'texto' => 'Nueva categoría']],
]);
?>
<section class="tarjeta">
  <div class="barra-filtros">
    <div class="control buscador">
      <?= icono('search') ?>
      <input type="search" id="buscar" placeholder="Buscar categoría…" aria-label="Buscar categoría" data-buscar autocomplete="off">
    </div>
    <span class="muted" id="contador" aria-live="polite"></span>
  </div>

  <?php if (!$categorias): ?>
    <?= estado_vacio('tag', 'Todavía no hay categorías', 'Crea la primera para poder registrar productos (por ejemplo: Abarrotes, Bebidas, Limpieza).',
        '<button type="button" class="btn" data-nueva-categoria>' . icono('plus') . ' Crear categoría</button>') ?>
  <?php else: ?>
    <div class="tabla-wrap" id="tabla-wrap">
      <table class="tabla apilable" id="tabla">
        <thead><tr><th>Nombre</th><th class="num">Productos activos</th><th class="num">Total productos</th><th>Estado</th><th class="acciones">Acciones</th></tr></thead>
        <tbody>
        <?php foreach ($categorias as $c): $activa = $c['estado'] === 'A'; ?>
          <tr class="<?= $activa ? '' : 'inactivo' ?>" data-texto="<?= e($c['nombre']) ?>">
            <td class="col-nombre"><?= cat_chip($c) ?></td>
            <td class="num"><?= (int) $c['activos'] ?></td>
            <td class="num"><?= (int) $c['total'] ?></td>
            <td><?= $activa ? chip('Activa', 'ok', 'check') : chip('Inactiva', 'neutro', 'ban') ?></td>
            <td class="acciones">
              <button type="button" class="btn btn-sec btn-chico" data-editar='<?= e(json_encode(['id_categoria' => (int) $c['id_categoria'], 'nombre' => $c['nombre'], 'icono' => $c['icono'], 'color' => $c['color']], JSON_UNESCAPED_UNICODE)) ?>'
                      data-tip="Cambiar nombre, ícono o color"><?= icono('edit') ?> Editar</button>
              <form method="post" class="en-linea"
                    data-confirm="<?= $activa ? 'La categoría «' . e($c['nombre']) . '» dejará de aparecer al crear productos.' : 'La categoría «' . e($c['nombre']) . '» volverá a estar disponible.' ?>"
                    data-confirm-titulo="<?= $activa ? '¿Desactivar categoría?' : '¿Activar categoría?' ?>"
                    data-confirm-ok="<?= $activa ? 'Sí, desactivar' : 'Sí, activar' ?>" data-confirm-tipo="<?= $activa ? 'peligro' : 'normal' ?>">
                <?= csrf_campo() ?>
                <input type="hidden" name="accion" value="estado">
                <input type="hidden" name="id_categoria" value="<?= (int) $c['id_categoria'] ?>">
                <input type="hidden" name="estado" value="<?= $activa ? 'I' : 'A' ?>">
                <?php if ($activa && (int) $c['activos'] > 0): ?>
                  <span data-tip="No se puede desactivar: tiene <?= (int) $c['activos'] ?> producto(s) activo(s). Desactívalos o cámbialos de categoría primero." data-tip-lado="abajo-izq">
                    <button type="button" class="btn btn-fantasma btn-chico" disabled><?= icono('ban') ?> Desactivar</button></span>
                <?php else: ?>
                  <button type="submit" class="btn <?= $activa ? 'btn-fantasma' : 'btn-sec' ?> btn-chico"><?= icono($activa ? 'ban' : 'check') ?> <?= $activa ? 'Desactivar' : 'Activar' ?></button>
                <?php endif; ?>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div id="sin-resultados" hidden>
      <?= estado_vacio('search', 'Ninguna categoría coincide con tu búsqueda', 'Revisa lo escrito o borra la búsqueda para ver todas.') ?>
    </div>
  <?php endif; ?>
</section>

<dialog class="modal" id="modal-categoria" aria-labelledby="mc-titulo">
  <form method="post" data-validar>
    <?= csrf_campo() ?>
    <input type="hidden" name="accion" value="guardar">
    <input type="hidden" name="id_categoria" value="">
    <div class="modal-cab"><span class="modal-ico t-acento"><?= icono('tag') ?></span><h2 id="mc-titulo">Nueva categoría</h2>
      <button type="button" class="btn-icono" data-cerrar-modal aria-label="Cerrar"><?= icono('x') ?></button></div>
    <div class="modal-cuerpo">
      <div class="alerta alerta-error modal-error" role="alert" hidden></div>
      <div class="campo">
        <label for="cat-nombre">Nombre <span class="req" aria-hidden="true">*</span></label>
        <div class="control"><input type="text" id="cat-nombre" name="nombre" required minlength="2" maxlength="60" data-contador
               data-validador="categoriaUnica" data-msg-requerido="Escribe el nombre de la categoría." autocomplete="off"></div>
        <small class="ayuda">Ejemplo: Abarrotes, Bebidas, Limpieza. No puede repetirse.</small>
      </div>
      <fieldset class="campo">
        <legend>Ícono <span class="nuevo" data-tip="Funcionalidad nueva: ayuda a reconocer la categoría de un vistazo">Nuevo</span></legend>
        <div class="selector-icono" style="--c:#0f766e">
          <?php foreach (iconos_categoria() as $ico => $desc): ?>
            <label data-tip="<?= e($desc) ?>"><input type="radio" name="icono" value="<?= e($ico) ?>" <?= $ico === 'caja' ? 'checked' : '' ?> aria-label="<?= e($desc) ?>"><span><?= icono($ico) ?></span></label>
          <?php endforeach; ?>
        </div>
      </fieldset>
      <fieldset class="campo">
        <legend>Color</legend>
        <div class="selector-color">
          <?php foreach (colores_categoria() as $hex => $desc): ?>
            <label data-tip="<?= e($desc) ?>"><input type="radio" name="color" value="<?= e($hex) ?>" <?= $hex === '#0f766e' ? 'checked' : '' ?> aria-label="<?= e($desc) ?>"><span style="--c:<?= e($hex) ?>"></span></label>
          <?php endforeach; ?>
        </div>
      </fieldset>
      <div class="vista-cat" aria-live="polite"><span class="muted">Así se verá:</span> <span id="cat-vista"><?= cat_chip(['nombre' => 'Nueva categoría', 'icono' => 'caja', 'color' => '#0f766e']) ?></span></div>
    </div>
    <div class="modal-pie">
      <span class="izq"><kbd>Ctrl</kbd>+<kbd>Enter</kbd> guardar</span>
      <button type="button" class="btn btn-sec" data-cerrar-modal>Cancelar</button>
      <button type="submit" class="btn"><?= icono('check') ?> Guardar</button>
    </div>
  </form>
</dialog>

<?php pagina_fin(['assets/js/categorias.js'], ['categorias' => $nombres]); ?>
