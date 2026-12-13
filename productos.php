<?php
/**
 * Productos (solo ADMIN: el vendedor solo ve Nueva venta, Mi caja, Mis ventas y Clientes; consulta productos en Nueva venta).
 * Crear, editar, ingresar stock y activar/desactivar (cada función de negocio vuelve a validar el rol).
 * FUNCIONALIDAD NUEVA: marca, foto del producto (redimensionada con GD) y ficha con foto grande.
 */
require_once __DIR__ . '/includes/funciones.php';
require_once __DIR__ . '/app/catalogo.php';
require_once __DIR__ . '/app/stock.php';

$u = pagina_admin('Productos', 'productos');
$pdo = db();
$esAdmin = true;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Guardar con foto se envía por JavaScript (barra de progreso y reintento): responde JSON en lugar de redirigir
    $ajax = ($_SERVER['HTTP_X_SB_AJAX'] ?? '') === '1';
    $json = function (array $r, int $codigo = 200): never {
        http_response_code($codigo);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($r, JSON_UNESCAPED_UNICODE);
        exit;
    };
    // Si el envío supera post_max_size, PHP descarta TODO el formulario (también el token): se explica la causa real
    if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $msg = 'La foto es demasiado grande para el servidor. Elige una de máximo 5 MB.';
        if ($ajax) $json(['ok' => false, 'mensaje' => $msg], 413);
        flash('error', $msg);
        redirigir('productos.php');
    }
    if ($ajax && !(isset($_POST['csrf'], $_SESSION['csrf']) && hash_equals($_SESSION['csrf'], (string) $_POST['csrf']))) {
        $json(['ok' => false, 'recargar' => true, 'mensaje' => 'La página estaba abierta hace mucho y caducó por seguridad. Recárgala (F5) y vuelve a elegir la foto.'], 400);
    }
    validar_post();
    $accion = $_POST['accion'] ?? '';
    $id = ($_POST['id_producto'] ?? '') === '' ? null : (int) $_POST['id_producto'];

    if ($accion === 'guardar') {
        $nuevoId = null;
        $prep = null;
        $conFoto = isset($_FILES['foto']) && $_FILES['foto']['error'] !== UPLOAD_ERR_NO_FILE;
        $error = intentar(function () use ($pdo, $u, $id, &$nuevoId, &$prep) {
            $prep = foto_preparar($_FILES['foto'] ?? null);   // primero la foto: si no sirve, no se guarda nada
            $nuevoId = guardar_producto($pdo, $u['id_empleado'], $id, $_POST);
            if ($prep !== null) {
                foto_colocar($pdo, $u['id_empleado'], $nuevoId, $prep);
            } elseif (($_POST['quitar_foto'] ?? '') === '1') {
                foto_quitar($pdo, $u['id_empleado'], $nuevoId);
            } else {
                foto_seguir_codigo($pdo, $nuevoId);   // si cambió el código, la foto se renombra
            }
        });
        foto_descartar($error === null ? null : $prep);
        if ($error === null && !empty($prep['aviso'])) {
            flash('aviso', $prep['aviso']);
        }
        if ($error === null) {
            $destino = $id === null ? 'productos.php?ingresar=' . $nuevoId : 'productos.php';
            flash('ok', $id === null ? 'Producto creado con stock 0. Ahora ingresa su stock inicial.' : 'Producto actualizado.');
            if ($ajax) $json(['ok' => true, 'url' => $destino]);
            redirigir($destino);
        }
        if ($ajax) $json(['ok' => false, 'mensaje' => $error], 422);   // el navegador conserva la foto: no hay que volver a elegirla
        reabrir_modal('modal-producto', $_POST, $error . ($conFoto ? ' Por seguridad, el navegador no conserva la foto elegida: vuelve a elegirla.' : ''));
    } elseif ($accion === 'ingreso') {
        $error = intentar(fn() => registrar_ingreso($pdo, $u['id_empleado'], (int) $id, (string) ($_POST['cantidad'] ?? ''), (string) ($_POST['observacion'] ?? '')));
        if ($error === null) {
            $p = fila($pdo, 'SELECT nombre, unidad_medida, stock_actual FROM producto WHERE id_producto = ?', [$id]);
            flash('ok', 'Ingresaron ' . cantidad_fmt(cantidad_texto($_POST['cantidad']), $p['unidad_medida']) . ' ' . $p['unidad_medida']
                . ' de «' . $p['nombre'] . '». Stock actual: ' . cantidad_fmt($p['stock_actual'], $p['unidad_medida']) . ' ' . $p['unidad_medida'] . '.');
            redirigir('productos.php');
        }
        reabrir_modal('modal-ingreso', $_POST, $error);
    } elseif ($accion === 'estado') {
        $estado = ($_POST['estado'] ?? '') === 'A' ? 'A' : 'I';
        $error = intentar(fn() => cambiar_estado_producto($pdo, $u['id_empleado'], (int) $id, $estado));
        flash($error === null ? 'ok' : 'error', $error ?? ($estado === 'A' ? 'Producto activado.' : 'Producto desactivado: ya no aparecerá en Nueva venta.'));
        redirigir('productos.php');
    }
}

$productos = $pdo->query("SELECT p.*, c.nombre AS categoria, c.estado AS estado_cat, c.icono AS cat_icono, c.color AS cat_color
                            FROM producto p JOIN categoria c ON c.id_categoria = p.id_categoria
                           ORDER BY p.estado, p.nombre, p.marca")->fetchAll();
$categorias = $pdo->query('SELECT id_categoria, nombre, icono, color, estado FROM categoria ORDER BY nombre')->fetchAll();
$marcas = marcas_registradas($pdo);

$cuenta = ['activos' => 0, 'bajo' => 0, 'agotado' => 0, 'inactivos' => 0];
$paraJs = [];
foreach ($productos as &$p) {
    $p['nivel'] = milesimas($p['stock_actual']) === 0 ? 'agotado' : (milesimas($p['stock_actual']) <= milesimas($p['stock_minimo']) ? 'bajo' : 'ok');
    if ($p['estado'] === 'A') {
        $cuenta['activos']++;
        if ($p['nivel'] !== 'ok') {
            $cuenta['bajo']++;
        }
        if ($p['nivel'] === 'agotado') {
            $cuenta['agotado']++;
        }
    } else {
        $cuenta['inactivos']++;
    }
    $paraJs[(int) $p['id_producto']] = datos_ficha($p);
}
unset($p);

$acciones = '<button type="button" class="btn" data-nuevo-producto>' . icono('plus') . ' Nuevo producto <kbd class="kbd-btn">N</kbd></button>';
pagina_inicio($u, 'Productos', 'productos', [
    'subtitulo' => 'Catálogo, precios (con IGV), fotos y stock. Toca un producto para ver su ficha.',
    'acciones'  => $acciones,
    'atajos'    => [['tecla' => 'N', 'texto' => 'Nuevo producto']],
]);

function chip_stock(array $p): string
{
    $txt = cantidad_fmt($p['stock_actual'], $p['unidad_medida']) . ' ' . $p['unidad_medida'];
    $tip = 'Mínimo: ' . cantidad_fmt($p['stock_minimo'], $p['unidad_medida']) . ' ' . $p['unidad_medida'];
    return match ($p['nivel']) {
        'agotado' => '<span data-tip="' . e($tip) . '">' . chip('Agotado', 'error', 'alert') . '</span>',
        'bajo'    => '<span data-tip="Stock bajo. ' . e($tip) . '">' . chip($txt, 'aviso', 'alert') . '</span>',
        default   => '<span data-tip="' . e($tip) . '">' . chip($txt, 'ok') . '</span>',
    };
}
?>
<section class="tarjeta">
  <div class="filtros-rapidos" role="group" aria-label="Filtros rápidos">
    <button type="button" class="filtro activo" data-filtro="activos" aria-pressed="true"><?= icono('box') ?> Activos <span><?= $cuenta['activos'] ?></span></button>
    <button type="button" class="filtro" data-filtro="bajo" aria-pressed="false"><?= icono('alert') ?> Stock bajo <span><?= $cuenta['bajo'] ?></span></button>
    <button type="button" class="filtro" data-filtro="agotado" aria-pressed="false"><?= icono('ban') ?> Agotados <span><?= $cuenta['agotado'] ?></span></button>
    <button type="button" class="filtro" data-filtro="inactivos" aria-pressed="false"><?= icono('archive') ?> Inactivos <span><?= $cuenta['inactivos'] ?></span></button>
    <button type="button" class="filtro" data-filtro="todos" aria-pressed="false">Todos <span><?= count($productos) ?></span></button>
  </div>
  <div class="barra-filtros">
    <div class="control buscador">
      <?= icono('search') ?>
      <input type="search" id="buscar" placeholder="Buscar por código, nombre o marca…" aria-label="Buscar producto" data-buscar autocomplete="off">
    </div>
    <select id="filtro-categoria" aria-label="Filtrar por categoría">
      <option value="">Todas las categorías</option>
      <?php foreach ($categorias as $c): ?><option value="<?= (int) $c['id_categoria'] ?>"><?= e($c['nombre']) ?></option><?php endforeach; ?>
    </select>
    <span class="muted" id="contador" aria-live="polite"></span>
  </div>

  <?php if (!$productos): ?>
    <?= estado_vacio('box', 'Todavía no hay productos', $esAdmin ? 'Crea el primero. Nacerá con stock 0 y luego le ingresas stock.' : 'El administrador aún no registró productos.',
        $esAdmin ? '<button type="button" class="btn" data-nuevo-producto>' . icono('plus') . ' Crear producto</button>' : '') ?>
  <?php else: ?>
    <div class="tabla-wrap" id="tabla-wrap">
      <table class="tabla apilable" id="tabla">
        <thead><tr>
          <th>Código</th><th>Producto</th><th>Categoría</th>
          <th class="num">Precio <?= ayuda_tip('Precio de venta con IGV (18 %) incluido') ?></th>
          <th class="num">Stock</th><th>Estado</th><?php if ($esAdmin): ?><th class="acciones">Acciones</th><?php endif; ?>
        </tr></thead>
        <tbody>
        <?php foreach ($productos as $p): $activo = $p['estado'] === 'A'; $id = (int) $p['id_producto']; ?>
          <tr class="<?= $activo ? '' : 'inactivo' ?>" data-id="<?= $id ?>" data-texto="<?= e($p['codigo'] . ' ' . $p['nombre'] . ' ' . $p['marca'] . ' ' . $p['categoria']) ?>"
              data-cat="<?= (int) $p['id_categoria'] ?>" data-estado="<?= e($p['estado']) ?>" data-nivel="<?= e($p['nivel']) ?>">
            <td class="mono"><?= e($p['codigo']) ?></td>
            <td class="col-nombre"><div class="prod-celda">
              <button type="button" class="prod-abrir" data-ficha="<?= $id ?>" aria-label="Ver ficha de <?= e($p['nombre']) ?>" data-tip="Ver ficha"><?= foto_producto($p) ?></button>
              <div><?= nombre_producto($p) ?><small><?= $p['unidad_medida'] === 'KG' ? 'Se vende por kg' : 'Se vende por unidad' ?></small></div></div></td>
            <td><?= cat_chip(['nombre' => $p['categoria'], 'icono' => $p['cat_icono'], 'color' => $p['cat_color']]) ?><?= $p['estado_cat'] === 'I' ? ' ' . chip('inactiva', 'neutro') : '' ?></td>
            <td class="num"><?= e(soles($p['precio_venta'])) ?></td>
            <td class="num"><?= chip_stock($p) ?></td>
            <td><?= $activo ? chip('Activo', 'ok', 'check') : chip('Inactivo', 'neutro', 'ban') ?></td>
            <?php if ($esAdmin): ?>
            <td class="acciones">
              <button type="button" class="btn-icono" data-editar="<?= $id ?>" aria-label="Editar <?= e($p['nombre']) ?>" data-tip="Editar datos y precio" data-tip-lado="abajo-izq"><?= icono('edit') ?></button>
              <?php if ($activo): ?>
                <button type="button" class="btn-icono" data-ingresar="<?= $id ?>" aria-label="Ingresar stock de <?= e($p['nombre']) ?>" data-tip="Ingresar stock" data-tip-lado="abajo-izq"><?= icono('plus') ?></button>
              <?php else: ?>
                <span class="btn-icono" aria-disabled="true" style="opacity:.35" data-tip="Activa el producto para ingresar stock" data-tip-lado="abajo-izq"><?= icono('plus') ?></span>
              <?php endif; ?>
              <button type="button" class="btn-icono" data-kardex="<?= $id ?>" aria-label="Movimientos de <?= e($p['nombre']) ?>" data-tip="Ver movimientos (kárdex)" data-tip-lado="abajo-izq"><?= icono('clock') ?></button>
              <form method="post" class="en-linea"
                    data-confirm="<?= $activo ? '«' . e($p['nombre']) . '» dejará de aparecer en Nueva venta. Su historial se conserva y puedes reactivarlo cuando quieras.' : '«' . e($p['nombre']) . '» volverá a estar disponible para vender.' ?>"
                    data-confirm-titulo="<?= $activo ? '¿Desactivar producto?' : '¿Activar producto?' ?>"
                    data-confirm-ok="<?= $activo ? 'Sí, desactivar' : 'Sí, activar' ?>" data-confirm-tipo="<?= $activo ? 'peligro' : 'normal' ?>">
                <?= csrf_campo() ?>
                <input type="hidden" name="accion" value="estado"><input type="hidden" name="id_producto" value="<?= $id ?>">
                <input type="hidden" name="estado" value="<?= $activo ? 'I' : 'A' ?>">
                <button type="submit" class="btn-icono" aria-label="<?= $activo ? 'Desactivar' : 'Activar' ?> <?= e($p['nombre']) ?>" data-tip="<?= $activo ? 'Desactivar' : 'Activar' ?>" data-tip-lado="abajo-izq"><?= icono('power') ?></button>
              </form>
            </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div id="sin-resultados" hidden>
      <?= estado_vacio('search', 'Ningún producto coincide', 'Prueba con otra palabra, otra categoría o el filtro «Todos».',
          '<button type="button" class="btn btn-sec" data-limpiar-filtros>Quitar filtros</button>') ?>
    </div>
  <?php endif; ?>
</section>

<?php if ($esAdmin): ?>
<!-- Crear / editar producto -->
<dialog class="modal ancho" id="modal-producto" aria-labelledby="mp-titulo">
  <form method="post" data-validar enctype="multipart/form-data">
    <?= csrf_campo() ?>
    <input type="hidden" name="accion" value="guardar">
    <input type="hidden" name="id_producto" value="">
    <input type="hidden" name="quitar_foto" value="">
    <div class="modal-cab"><span class="modal-ico t-acento"><?= icono('box') ?></span><h2 id="mp-titulo">Nuevo producto</h2>
      <button type="button" class="btn-icono" data-cerrar-modal aria-label="Cerrar"><?= icono('x') ?></button></div>
    <div class="modal-cuerpo">
      <div class="alerta alerta-error modal-error" role="alert" hidden></div>
      <div class="form-rejilla">
        <div class="campo">
          <label for="p-codigo">Código <span class="req" aria-hidden="true">*</span> <?= ayuda_tip('Puedes escanearlo con el lector de código de barras. Sin espacios.') ?></label>
          <div class="control"><input type="text" id="p-codigo" name="codigo" required maxlength="30" pattern="[A-Za-z0-9._\-]{1,30}" autocomplete="off"
                 data-msg-patron="Sin espacios: solo letras, números, punto o guion." data-msg-requerido="Escribe o escanea el código." data-validador="codigoUnico"></div>
          <small class="ayuda">Ejemplo: P011 o 7750182000123</small>
        </div>
        <div class="campo">
          <label for="p-categoria">Categoría <span class="req" aria-hidden="true">*</span></label>
          <select id="p-categoria" name="id_categoria" required data-msg-requerido="Elige una categoría.">
            <option value="">Elige…</option>
            <?php foreach ($categorias as $c): ?>
              <option value="<?= (int) $c['id_categoria'] ?>" data-icono="<?= e($c['icono']) ?>" data-color="<?= e(color_css($c['color'])) ?>" <?= $c['estado'] === 'I' ? 'disabled data-inactiva' : '' ?>><?= e($c['nombre']) ?><?= $c['estado'] === 'I' ? ' (inactiva)' : '' ?></option>
            <?php endforeach; ?>
          </select>
          <?php if (pagina_disponible('categorias.php')): ?><small class="ayuda">¿No está? <a href="categorias.php">Crear categoría</a></small><?php endif; ?>
        </div>
        <div class="campo completo">
          <label for="p-nombre">Nombre <span class="req" aria-hidden="true">*</span></label>
          <div class="control"><input type="text" id="p-nombre" name="nombre" required minlength="2" maxlength="120" data-contador autocomplete="off"
                 data-msg-requerido="Escribe el nombre del producto."></div>
          <small class="ayuda">Como aparecerá en la boleta. Ejemplo: Aceite vegetal 1 L</small>
        </div>
        <div class="campo">
          <label for="p-marca">Marca <span class="nuevo" data-tip="Funcionalidad nueva">Nuevo</span> <?= ayuda_tip('Opcional. Cada marca es un producto distinto, con su propio código, precio y stock (ej.: Aceite 1 L Primor y Aceite 1 L Cocinero).') ?></label>
          <div class="control"><input type="text" id="p-marca" name="marca" maxlength="60" list="lista-marcas" autocomplete="off" placeholder="Sin marca (granel)"></div>
          <datalist id="lista-marcas"><?php foreach ($marcas as $m): ?><option value="<?= e($m) ?>"><?php endforeach; ?></datalist>
          <small class="ayuda" id="ayuda-marca">Escribe y elige una de las <?= count($marcas) ?> marcas registradas, o una nueva.</small>
        </div>
        <div class="campo completo campo-foto-bloque">
          <span class="etiqueta">Foto <span class="nuevo" data-tip="Funcionalidad nueva: el vendedor reconoce el producto por su imagen">Nuevo</span> <?= ayuda_tip('Desde la cámara, la galería o un archivo. Antes de enviarla se endereza, se reduce a 600 px y se convierte a JPG o WEBP, así sube rápido incluso con datos móviles.') ?></span>
          <!-- Funcionalidad nueva: cámara / galería en celular y tablet; arrastrar y soltar en PC -->
          <div class="campo-foto" id="campo-foto">
            <div class="foto-vista-wrap">
              <div id="p-foto-vista"></div>
              <div class="foto-procesando" id="p-foto-procesando" hidden><span class="spinner"></span><span>Preparando…</span></div>
            </div>
            <div class="foto-acciones">
              <p class="foto-soltar solo-puntero"><?= icono('upload') ?> Arrastra una foto aquí</p>
              <div class="botones">
                <label class="btn btn-sec btn-foto solo-tactil" for="p-foto-camara"><?= icono('camera') ?> Tomar foto</label>
                <input type="file" id="p-foto-camara" accept="image/*" capture="environment" class="input-oculto" tabindex="-1">
                <label class="btn btn-sec btn-foto" for="p-foto"><?= icono('image') ?> <span class="solo-tactil">Elegir de la galería</span><span class="solo-puntero" id="p-foto-texto">Elegir archivo</span></label>
                <input type="file" id="p-foto" name="foto" accept="image/*" class="input-oculto">
                <button type="button" class="btn btn-fantasma btn-foto" id="p-foto-quitar" hidden><?= icono('trash') ?> Quitar foto</button>
              </div>
            </div>
          </div>
          <div class="foto-progreso" id="p-foto-progreso" hidden>
            <div class="barra" role="progressbar" aria-label="Subida de la foto" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span></span></div>
            <small id="p-foto-progreso-texto">Subiendo…</small>
          </div>
          <div class="alerta alerta-error foto-fallo" id="p-foto-fallo" role="alert" hidden>
            <?= icono('alert') ?><div><span id="p-foto-fallo-texto"></span>
              <div class="foto-fallo-botones"><button type="button" class="btn btn-foto" id="p-foto-reintentar"><?= icono('refresh') ?> Reintentar</button></div></div>
          </div>
          <small class="ayuda" id="p-foto-ayuda">Opcional. Sin foto se muestra el ícono de su categoría.</small>
          <small class="msg" id="p-foto-error" role="alert"></small>
        </div>
        <fieldset class="campo completo segmentado-campo">
          <legend class="etiqueta">Unidad de medida <span class="req" aria-hidden="true">*</span></legend>
          <div class="segmentado">
            <label><input type="radio" name="unidad_medida" value="UND" checked><span><strong>UND · por unidad</strong><small>Se vende en cantidades enteras (1, 2, 3…)</small></span></label>
            <label><input type="radio" name="unidad_medida" value="KG"><span><strong>KG · por peso</strong><small>Admite decimales (0.250 kg, 1.5 kg…)</small></span></label>
          </div>
          <small class="ayuda" id="aviso-unidad"></small>
        </fieldset>
        <div class="campo">
          <label for="p-precio">Precio de venta <span class="req" aria-hidden="true">*</span> <?= ayuda_tip('El precio ya incluye el IGV de 18 %. El sistema separa la base y el IGV al vender.') ?></label>
          <div class="control prefijo"><span>S/</span><input type="number" id="p-precio" name="precio_venta" required min="0.01" max="99999999.99" step="0.01" inputmode="decimal"
                 data-msg-min="El precio debe ser mayor a 0." data-msg-requerido="Escribe el precio." data-msg-step="Usa como máximo 2 decimales (céntimos)."></div>
          <small class="ayuda" id="desglose-igv">Incluye IGV 18 %.</small>
        </div>
        <div class="campo">
          <label for="p-minimo">Stock mínimo <?= ayuda_tip('Cuando el stock llegue a este número o menos, el producto se marca como «stock bajo».') ?></label>
          <div class="control"><input type="number" id="p-minimo" name="stock_minimo" min="0" step="1" value="0" inputmode="decimal"></div>
          <small class="ayuda" id="unidad-minimo">En unidades.</small>
        </div>
        <div class="completo alerta alerta-info" id="nota-stock" style="margin:0"><?= icono('info') ?><div>El producto se crea con <strong>stock 0</strong>. Después de guardarlo podrás ingresar su stock inicial.</div></div>
      </div>
    </div>
    <div class="modal-pie">
      <span class="izq"><kbd>Ctrl</kbd>+<kbd>Enter</kbd> guardar</span>
      <button type="button" class="btn btn-sec" data-cerrar-modal>Cancelar</button>
      <button type="submit" class="btn"><?= icono('check') ?> Guardar</button>
    </div>
  </form>
</dialog>

<!-- Íconos de categoría para la ilustración "sin foto" de la vista previa -->
<?php foreach (array_keys(iconos_categoria()) as $ico): ?><template id="ico-cat-<?= e($ico) ?>"><?= icono($ico) ?></template><?php endforeach; ?>

<!-- Ingreso de stock -->
<dialog class="modal" id="modal-ingreso" aria-labelledby="mi-titulo">
  <form method="post" data-validar>
    <?= csrf_campo() ?>
    <input type="hidden" name="accion" value="ingreso">
    <input type="hidden" name="id_producto" value="">
    <div class="modal-cab"><span class="modal-ico t-ok"><?= icono('plus') ?></span><h2 id="mi-titulo">Ingresar stock</h2>
      <button type="button" class="btn-icono" data-cerrar-modal aria-label="Cerrar"><?= icono('x') ?></button></div>
    <div class="modal-cuerpo">
      <div class="alerta alerta-error modal-error" role="alert" hidden></div>
      <div class="resumen-producto">
        <strong id="mi-nombre"></strong>
        <span class="muted" id="mi-actual"></span>
      </div>
      <div class="campo">
        <label for="mi-cantidad">Cantidad que ingresa <span class="req" aria-hidden="true">*</span></label>
        <div class="control sufijo"><input type="number" id="mi-cantidad" name="cantidad" required min="1" step="1" inputmode="decimal"
               data-msg-requerido="Escribe cuánto ingresa." data-msg-min="La cantidad debe ser mayor a 0."><span id="mi-unidad">UND</span></div>
        <small class="ayuda" id="mi-resultado">El stock solo sube por aquí y baja con las ventas.</small>
      </div>
      <div class="campo">
        <label for="mi-obs">Observación</label>
        <textarea id="mi-obs" name="observacion" maxlength="200" data-contador placeholder="Ejemplo: Compra a proveedor, factura F001-123"></textarea>
      </div>
    </div>
    <div class="modal-pie">
      <span class="izq"><kbd>Ctrl</kbd>+<kbd>Enter</kbd> registrar</span>
      <button type="button" class="btn btn-sec" data-cerrar-modal>Cancelar</button>
      <button type="submit" class="btn"><?= icono('check') ?> Registrar ingreso</button>
    </div>
  </form>
</dialog>

<!-- Kárdex (movimientos) -->
<dialog class="modal ancho" id="modal-kardex" aria-labelledby="mk-titulo">
  <div class="modal-cab"><span class="modal-ico t-info"><?= icono('clock') ?></span><h2 id="mk-titulo">Movimientos de stock</h2>
    <button type="button" class="btn-icono" data-cerrar-modal aria-label="Cerrar"><?= icono('x') ?></button></div>
  <div class="modal-cuerpo" id="mk-cuerpo"></div>
  <div class="modal-pie"><span class="izq">Últimos 100 movimientos, más recientes primero</span><button type="button" class="btn btn-sec" data-cerrar-modal>Cerrar</button></div>
</dialog>
<?php endif; ?>

<?php require __DIR__ . '/includes/ficha_producto.php'; ?>

<?php pagina_fin(['assets/js/ficha.js', 'assets/js/productos.js'], ['productos' => $paraJs, 'esAdmin' => $esAdmin, 'ingresar' => (int) ($_GET['ingresar'] ?? 0), 'filtroInicial' => ($_GET['stock'] ?? '') === 'bajo' ? 'bajo' : 'activos',
    'fotoMaxBytes' => FOTO_MAX_BYTES, 'gd' => gd_disponible()]); ?>
