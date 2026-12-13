<?php
/**
 * Nueva venta (references/04, la pantalla clave). Para vender hay que tener la caja propia abierta.
 * Flujo del original: cliente -> comprobante (factura solo a RUC) -> productos (Enter con código exacto agrega:
 * lector de barras) -> carrito -> medio de pago (vuelto en vivo si es efectivo) -> Cobrar (api_vender.php).
 * FUNCIONALIDAD NUEVA: cuadrícula de tarjetas con foto, nombre, marca y precio; filtros por categoría con su ícono y
 * color; ficha del producto con «Agregar al carrito»; registrar cliente sin salir; borrador que sobrevive a una
 * recarga; montos rápidos de pago; ticket en pantalla listo para imprimir.
 */
require_once __DIR__ . '/includes/funciones.php';
require_once __DIR__ . '/app/catalogo.php';

$u = requerir_login();
$pdo = db();
$miCaja = caja_abierta_de($pdo, (int) $u['id_empleado']);

if ($miCaja === null) {
    $otra = caja_abierta_negocio($pdo);
    pagina_inicio($u, 'Nueva venta', 'venta_nueva', ['subtitulo' => 'Para vender necesitas tu caja abierta.']);
    echo '<section class="tarjeta">';
    echo $otra
        ? estado_vacio('lock', 'La caja está abierta por ' . $otra['empleado'],
            'Solo puede haber una caja abierta en el negocio. Pídele que la cierre para abrir la tuya y empezar a vender.')
        : estado_vacio('cash', 'Abre tu caja para empezar a vender',
            'Cada venta se registra en la caja de quien la cobra. Ábrela con el monto de apertura y vuelve aquí.',
            '<a class="btn btn-grande" href="caja_mi.php">' . icono('cash') . ' Ir a Mi caja <kbd class="kbd-btn">F4</kbd></a>');
    echo '</section>';
    pagina_fin();
    exit;
}

$productos = $pdo->query("SELECT p.*, c.nombre AS categoria, c.icono AS cat_icono, c.color AS cat_color
                            FROM producto p JOIN categoria c ON c.id_categoria = p.id_categoria
                           WHERE p.estado = 'A'
                           ORDER BY (p.stock_actual = 0), p.nombre, p.marca")->fetchAll();
$categorias = [];
$paraJs = [];
foreach ($productos as $p) {
    $paraJs[(int) $p['id_producto']] = datos_ficha($p);
    $ic = (int) $p['id_categoria'];
    $categorias[$ic] ??= ['id' => $ic, 'nombre' => $p['categoria'], 'icono' => $p['cat_icono'], 'color' => $p['cat_color'], 'n' => 0];
    $categorias[$ic]['n']++;
}
// Orden alfabético de la BD (respeta tildes: «Lácteos» va antes de «Limpieza»)
$orden = array_flip($pdo->query('SELECT id_categoria FROM categoria ORDER BY nombre')->fetchAll(PDO::FETCH_COLUMN));
uksort($categorias, fn($a, $b) => $orden[$a] <=> $orden[$b]);

$clientes = [];
foreach ($pdo->query('SELECT id_cliente, tipo_documento, numero_documento, nombre_razon_social, estado FROM cliente ORDER BY nombre_razon_social') as $c) {
    $c['id_cliente'] = (int) $c['id_cliente'];
    $clientes[$c['id_cliente']] = $c;
}

$medios = medios_pago();
pagina_inicio($u, 'Nueva venta', 'venta_nueva', [
    'subtitulo' => 'Toca un producto o escanea su código. Caja abierta desde las ' . date('H:i', strtotime($miCaja['fecha_apertura'])) . '.',
    'atajos' => [
        ['tecla' => 'F3', 'texto' => 'Buscar producto (o escanear)'],
        ['tecla' => 'F8', 'texto' => 'Buscar cliente'],
        ['tecla' => 'F9', 'texto' => 'Cobrar'],
        ['tecla' => 'Alt+1', 'texto' => 'Pago en efectivo (Alt+2 tarjeta, Alt+3 Yape/Plin, Alt+4 transferencia)'],
    ],
]);
?>
<div class="pos">
  <!-- ================= Catálogo ================= -->
  <section class="tarjeta pos-catalogo" aria-label="Productos">
    <div class="control buscador buscador-grande">
      <?= icono('search') ?>
      <input type="search" id="buscar-prod" placeholder="Nombre, marca o código…" aria-label="Buscar producto o escanear código"
             autocomplete="off" data-buscar data-autofoco>
      <kbd class="kbd-campo">F3</kbd>
    </div>
    <small class="ayuda pos-ayuda"><?= icono('info') ?> Con el lector de código de barras: escanea y se agrega solo (Enter con el código exacto).</small>

    <div class="cat-filtros" role="group" aria-label="Filtrar por categoría">
      <button type="button" class="cat-filtro activo" data-cat="" aria-pressed="true"><span class="cat-ico" style="--c:#0f172a"><?= icono('box') ?></span>Todas <span class="n"><?= count($productos) ?></span></button>
      <?php foreach ($categorias as $c): ?>
        <button type="button" class="cat-filtro" data-cat="<?= $c['id'] ?>" aria-pressed="false" style="--c:<?= e(color_css($c['color'])) ?>">
          <span class="cat-ico"><?= icono($c['icono']) ?></span><?= e($c['nombre']) ?> <span class="n"><?= $c['n'] ?></span></button>
      <?php endforeach; ?>
    </div>

    <?php if (!$productos): ?>
      <?= estado_vacio('box', 'No hay productos activos para vender', 'Pide al administrador que registre productos e ingrese su stock.') ?>
    <?php else: ?>
      <div class="grilla" id="grilla">
        <?php foreach ($productos as $p):
            $id = (int) $p['id_producto'];
            $agotado = milesimas($p['stock_actual']) === 0;
            $bajo = !$agotado && milesimas($p['stock_actual']) <= milesimas($p['stock_minimo']); ?>
          <article class="prod-card<?= $agotado ? ' agotado' : '' ?>" data-id="<?= $id ?>" data-cat="<?= (int) $p['id_categoria'] ?>"
                   data-texto="<?= e($p['codigo'] . ' ' . $p['nombre'] . ' ' . $p['marca'] . ' ' . $p['categoria']) ?>" style="--c:<?= e(color_css($p['cat_color'])) ?>">
            <button type="button" class="prod-card-ver" data-ficha="<?= $id ?>" aria-label="Ver ficha de <?= e($p['nombre'] . ' ' . $p['marca']) ?>">
              <?= foto_producto($p, 'media') ?>
              <span class="prod-card-cant" hidden></span>
            </button>
            <div class="prod-card-info">
              <span class="prod-card-nombre"><?= e($p['nombre']) ?></span>
              <?php if ($p['marca']): ?><span class="prod-marca"><?= e($p['marca']) ?></span><?php endif; ?>
              <span class="prod-card-precio"><?= e(soles($p['precio_venta'])) ?><?= $p['unidad_medida'] === 'KG' ? '<small> / kg</small>' : '' ?></span>
              <span class="prod-card-stock <?= $agotado ? 'agotado' : ($bajo ? 'bajo' : '') ?>">
                <?= $agotado ? 'Agotado' : 'Stock: ' . e(cantidad_fmt($p['stock_actual'], $p['unidad_medida'])) . ' ' . e($p['unidad_medida']) ?></span>
            </div>
            <button type="button" class="prod-card-agregar" data-agregar="<?= $id ?>" <?= $agotado ? 'disabled' : '' ?>
                    aria-label="Agregar <?= e($p['nombre'] . ' ' . $p['marca']) ?> al carrito"><?= icono($agotado ? 'ban' : 'plus') ?> <?= $agotado ? 'Agotado' : 'Agregar' ?></button>
          </article>
        <?php endforeach; ?>
      </div>
      <div id="sin-productos" hidden>
        <?= estado_vacio('search', 'Ningún producto coincide', 'Revisa lo escrito, prueba con la marca o elige «Todas» las categorías.',
            '<button type="button" class="btn btn-sec" id="limpiar-busqueda">Quitar filtros</button>') ?>
      </div>
    <?php endif; ?>
  </section>

  <!-- ================= Carrito y cobro ================= -->
  <aside class="tarjeta pos-carrito" id="carrito-panel" aria-label="Venta en curso">
    <!-- Cliente -->
    <div class="pos-bloque">
      <div class="pos-titulo"><span><?= icono('user') ?> Cliente <span class="req" aria-hidden="true">*</span></span><kbd>F8</kbd></div>
      <div class="cliente-elegido" id="cliente-elegido" hidden>
        <span class="cliente-ico"><?= icono('user') ?></span>
        <div><strong id="ce-nombre"></strong><small id="ce-doc" class="mono"></small></div>
        <button type="button" class="btn btn-sec btn-chico" id="cliente-cambiar">Cambiar</button>
      </div>
      <div class="cliente-buscar" id="cliente-buscar">
        <div class="control buscador">
          <?= icono('search') ?>
          <input type="text" id="buscar-cliente" placeholder="DNI, RUC o nombre…" autocomplete="off" role="combobox"
                 aria-expanded="false" aria-controls="lista-clientes" aria-autocomplete="list" aria-label="Buscar cliente por documento o nombre">
        </div>
        <ul class="lista-clientes" id="lista-clientes" role="listbox" aria-label="Clientes encontrados" hidden></ul>
        <button type="button" class="btn btn-sec btn-chico" id="cliente-nuevo" data-tip="Registrar un cliente sin salir de la venta"><?= icono('plus') ?> Nuevo</button>
      </div>
    </div>

    <!-- Comprobante -->
    <fieldset class="pos-bloque">
      <legend class="pos-titulo"><span><?= icono('receipt') ?> Comprobante</span></legend>
      <div class="segmentado comprobante">
        <label><input type="radio" name="tipo" value="BOLETA" checked><span><strong>Boleta</strong><small>Cualquier cliente</small></span></label>
        <label id="op-factura" data-tip="La factura solo se emite a clientes con RUC"><input type="radio" name="tipo" value="FACTURA" disabled><span><strong>Factura</strong><small>Solo clientes con RUC</small></span></label>
      </div>
    </fieldset>

    <!-- Carrito -->
    <div class="pos-bloque">
      <div class="pos-titulo"><span><?= icono('cart') ?> Carrito <span class="chip chip-neutro" id="carrito-n">0</span></span>
        <button type="button" class="enlace" id="vaciar" hidden>Vaciar</button></div>
      <ul class="carrito" id="carrito" aria-live="polite"></ul>
      <div class="carrito-vacio" id="carrito-vacio">
        <?= icono('cart') ?><p><strong>El carrito está vacío</strong><br>Toca «Agregar» en un producto o escanea su código.</p>
      </div>
    </div>

    <!-- Totales -->
    <dl class="pos-totales">
      <dt>Op. gravada <?= ayuda_tip('Base imponible: total sin IGV. Los precios ya incluyen el IGV; el servidor recalcula todo al cobrar.') ?></dt><dd id="t-base">S/ 0.00</dd>
      <dt>IGV 18 %</dt><dd id="t-igv">S/ 0.00</dd>
      <dt class="total">Total</dt><dd class="total" id="t-total">S/ 0.00</dd>
    </dl>

    <!-- Pago -->
    <fieldset class="pos-bloque">
      <legend class="pos-titulo"><span><?= icono('cash') ?> Medio de pago</span></legend>
      <div class="medios-pago">
        <?php $i = 0; foreach ($medios as $clave => [$texto, $ico]): $i++; ?>
          <label data-tip="Alt+<?= $i ?>"><input type="radio" name="medio" value="<?= e($clave) ?>" <?= $i === 1 ? 'checked' : '' ?>><span><?= icono($ico) ?><?= e($texto) ?></span></label>
        <?php endforeach; ?>
      </div>
      <div class="efectivo" id="panel-efectivo">
        <div class="campo">
          <label for="recibido">Recibido del cliente</label>
          <div class="control prefijo control-grande"><span>S/</span><input type="number" id="recibido" min="0" step="0.01" inputmode="decimal" placeholder="0.00"></div>
        </div>
        <div class="montos-rapidos" id="montos-rapidos" aria-label="Montos rápidos"></div>
        <div class="vuelto" id="vuelto" aria-live="polite"><span>Vuelto</span><strong>S/ 0.00</strong></div>
      </div>
    </fieldset>

    <button type="button" class="btn btn-grande btn-bloque btn-cobrar" id="cobrar"><?= icono('check') ?> <span id="cobrar-texto">Cobrar</span> <kbd class="kbd-btn">F9</kbd></button>
    <p class="pendientes" id="pendientes" aria-live="polite"></p>
  </aside>
</div>

<!-- Barra inferior en móvil: lleva al carrito -->
<a href="#carrito-panel" class="barra-carrito" id="barra-carrito" hidden><?= icono('cart') ?> <span id="bc-texto">Ver carrito</span></a>

<!-- Venta registrada: ticket listo para imprimir -->
<dialog class="modal modal-venta" id="modal-venta" aria-labelledby="mv-titulo">
  <div class="modal-cab no-imprimir"><span class="modal-ico t-ok"><?= icono('check') ?></span><h2 id="mv-titulo">Venta registrada</h2></div>
  <div class="modal-cuerpo">
    <div class="vuelto-final no-imprimir" id="mv-vuelto" hidden></div>
    <div id="mv-ticket"></div>
  </div>
  <div class="modal-pie no-imprimir">
    <button type="button" class="btn btn-sec" id="mv-imprimir"><?= icono('printer') ?> Imprimir <kbd class="kbd-btn">P</kbd></button>
    <button type="button" class="btn" id="mv-nueva"><?= icono('cart') ?> Nueva venta <kbd class="kbd-btn">Enter</kbd></button>
  </div>
</dialog>

<?php require __DIR__ . '/includes/ficha_producto.php'; ?>
<?php $modalClienteAjax = true; require __DIR__ . '/includes/modal_cliente.php'; ?>

<?php pagina_fin(['assets/js/ficha.js', 'assets/js/cliente_form.js', 'assets/js/venta_nueva.js'], [
    'productos' => $paraJs, 'clientes' => $clientes, 'idCaja' => (int) $miCaja['id_caja'], 'idEmpleado' => (int) $u['id_empleado'],
]); ?>
