<?php
/**
 * Layout común: barra lateral con menú por rol, barra superior (migas, estado de caja, usuario)
 * y pie con los scripts. Uso:
 *     pagina_inicio($u, 'Productos', 'productos');  ...contenido...  pagina_fin();
 */

/**
 * Menú por rol (references/04). 'fase' = en qué fase se construye; si el archivo aún no existe se muestra deshabilitado.
 * 'admin' => true: solo lo ve el administrador. Pedido para supportBox: el vendedor solo ve Nueva venta, Mi caja,
 * Mis ventas y Clientes (más «Mi cuenta»: cambiar su clave y la ayuda).
 */
function menu_grupos(): array
{
    return [
        ['grupo' => '', 'items' => [
            ['id' => 'inicio', 'texto' => 'Inicio', 'archivo' => 'index.php', 'icono' => 'home', 'fase' => 2, 'admin' => true],
        ]],
        ['grupo' => 'Ventas', 'items' => [
            ['id' => 'venta_nueva', 'texto' => 'Nueva venta', 'archivo' => 'venta_nueva.php', 'icono' => 'cart', 'fase' => 6, 'atajo' => 'F2'],
            ['id' => 'ventas', 'texto' => 'Historial', 'texto_vendedor' => 'Mis ventas', 'archivo' => 'ventas.php', 'icono' => 'receipt', 'fase' => 7],
            ['id' => 'caja', 'texto' => 'Mi caja', 'archivo' => 'caja_mi.php', 'icono' => 'cash', 'fase' => 5, 'atajo' => 'F4'],
            ['id' => 'cierres', 'texto' => 'Cierres de caja', 'archivo' => 'cierres.php', 'icono' => 'archive', 'fase' => 5, 'admin' => true],
        ]],
        ['grupo' => 'Catálogo', 'items' => [
            ['id' => 'productos', 'texto' => 'Productos', 'archivo' => 'productos.php', 'icono' => 'box', 'fase' => 3, 'admin' => true],
            ['id' => 'categorias', 'texto' => 'Categorías', 'archivo' => 'categorias.php', 'icono' => 'tag', 'fase' => 3, 'admin' => true],
        ]],
        ['grupo' => 'Personas', 'items' => [
            ['id' => 'clientes', 'texto' => 'Clientes', 'archivo' => 'clientes.php', 'icono' => 'users', 'fase' => 4],
            ['id' => 'empleados', 'texto' => 'Empleados', 'archivo' => 'empleados.php', 'icono' => 'badge', 'fase' => 4, 'admin' => true],
        ]],
        ['grupo' => 'Administración', 'items' => [
            ['id' => 'reportes', 'texto' => 'Reportes', 'archivo' => 'reportes.php', 'icono' => 'chart', 'fase' => 8, 'admin' => true],
            ['id' => 'accesos', 'texto' => 'Accesos', 'archivo' => 'accesos.php', 'icono' => 'shield', 'fase' => 4, 'admin' => true],
        ]],
        ['grupo' => 'Mi cuenta', 'items' => [
            ['id' => 'mi_clave', 'texto' => 'Cambiar mi clave', 'archivo' => 'mi_clave.php', 'icono' => 'key', 'fase' => 4],
            ['id' => 'ayuda', 'texto' => 'Ayuda', 'archivo' => 'ayuda.php', 'icono' => 'help', 'fase' => 9, 'atajo' => 'F1'],
        ]],
    ];
}

/** URL de un archivo estático con su fecha de modificación (el navegador no usa una copia vieja tras un cambio) */
function asset(string $ruta): string
{
    $f = __DIR__ . '/../' . $ruta;
    return $ruta . (is_file($f) ? '?v=' . filemtime($f) : '');
}

/** ¿La página ya está construida? (permite mostrar el menú completo desde la Fase 2) */
function pagina_disponible(string $archivo): bool
{
    return is_file(__DIR__ . '/../' . $archivo);
}

/** Datos del menú visibles para este usuario (lo usa también el JS para los atajos) */
function menu_para(array $u): array
{
    $salida = [];
    foreach (menu_grupos() as $g) {
        $items = array_values(array_filter($g['items'], fn($i) => empty($i['admin']) || $u['rol'] === 'ADMIN'));
        if ($u['rol'] !== 'ADMIN') {
            $items = array_map(fn($i) => isset($i['texto_vendedor']) ? ['texto' => $i['texto_vendedor']] + $i : $i, $items);
        }
        if ($items) {
            $salida[] = ['grupo' => $g['grupo'], 'items' => $items];
        }
    }
    return $salida;
}

/**
 * Imprime <head>, barra lateral y barra superior.
 * $opc: 'subtitulo' => texto bajo el título, 'acciones' => HTML de botones a la derecha del título,
 *       'atajos' => [['tecla'=>'F8','texto'=>'Cobrar'], ...] propios de la página (aparecen en el panel "?").
 */
function pagina_inicio(array $u, string $titulo, string $activo, array $opc = []): void
{
    $pdo = db();
    $menu = menu_para($u);
    $grupoActivo = '';
    $atajosNav = [];
    foreach ($menu as $g) {
        foreach ($g['items'] as $i) {
            if ($i['id'] === $activo) {
                $grupoActivo = $g['grupo'];
            }
            if (!empty($i['atajo']) && pagina_disponible($i['archivo'])) {
                $atajosNav[$i['atajo']] = ['url' => $i['archivo'], 'texto' => $i['texto']];
            }
        }
    }
    $miCaja = caja_abierta_de($pdo, (int) $u['id_empleado']);
    $otraCaja = $miCaja === null ? caja_abierta_negocio($pdo) : null;
    $iniciales = mb_strtoupper(implode('', array_map(fn($p) => mb_substr($p, 0, 1), array_slice(preg_split('/\s+/', trim($u['nombre'])), 0, 2))));
    $GLOBALS['__pagina'] = ['atajos' => $opc['atajos'] ?? [], 'atajosNav' => $atajosNav];
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf" content="<?= e(csrf_token()) ?>">
<title><?= e($titulo) ?> · <?= e(APP_NOMBRE) ?></title>
<link rel="icon" href="assets/img/logo.svg" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('assets/css/estilos.css')) ?>">
</head>
<body class="app">
<a class="saltar" href="#contenido">Saltar al contenido</a>
<div id="barra-carga" aria-hidden="true"></div>

<aside class="lateral" id="lateral" aria-label="Menú principal">
  <a class="logo-app" href="index.php" title="Ir al inicio">
    <img src="assets/img/logo.svg" alt="" width="38" height="38">
    <span><?= e(APP_NOMBRE) ?></span>
  </a>
  <nav class="menu">
  <?php foreach ($menu as $g): ?>
    <?php if ($g['grupo'] !== ''): ?><div class="menu-grupo"><?= e($g['grupo']) ?></div><?php endif; ?>
    <?php foreach ($g['items'] as $i):
        $listo = pagina_disponible($i['archivo']);
        $esActivo = $i['id'] === $activo; ?>
      <?php if ($listo): ?>
        <a class="menu-item<?= $esActivo ? ' activo' : '' ?>" href="<?= e($i['archivo']) ?>"<?= $esActivo ? ' aria-current="page"' : '' ?>>
          <?= icono($i['icono']) ?><span><?= e($i['texto']) ?></span>
          <?php if (!empty($i['admin'])): ?><span class="menu-admin" data-tip="Solo administrador" data-tip-lado="derecha">★</span><?php endif; ?>
          <?php if (!empty($i['atajo'])): ?><kbd><?= e($i['atajo']) ?></kbd><?php endif; ?>
        </a>
      <?php else: ?>
        <span class="menu-item deshabilitado" aria-disabled="true" data-tip="Disponible en la Fase <?= (int) $i['fase'] ?>" data-tip-lado="derecha">
          <?= icono($i['icono']) ?><span><?= e($i['texto']) ?></span><small>Pronto</small>
        </span>
      <?php endif; ?>
    <?php endforeach; ?>
  <?php endforeach; ?>
  </nav>
  <div class="lateral-pie">
    <div class="usuario-mini">
      <span class="avatar" aria-hidden="true"><?= e($iniciales) ?></span>
      <span><strong><?= e($u['nombre']) ?></strong><small><?= $u['rol'] === 'ADMIN' ? 'Administrador' : 'Vendedor' ?></small></span>
    </div>
    <form method="post" action="logout.php" data-confirm="¿Quieres cerrar tu sesión en <?= e(APP_NOMBRE) ?>?" data-confirm-titulo="Cerrar sesión" data-confirm-ok="Sí, cerrar sesión">
      <?= csrf_campo() ?>
      <button type="submit" class="btn btn-fantasma btn-bloque" data-tip="Salir del sistema (necesitas tener la caja cerrada)"><?= icono('logout') ?> Cerrar sesión</button>
    </form>
  </div>
</aside>
<div class="lateral-fondo" data-cerrar-menu></div>

<div class="principal">
  <header class="superior">
    <button type="button" class="btn-icono solo-movil" id="btn-menu" aria-label="Abrir menú" aria-controls="lateral" aria-expanded="false"><?= icono('menu') ?></button>
    <nav class="migas" aria-label="Estás en">
      <a href="index.php"><?= icono('home') ?><span class="sr">Inicio</span></a>
      <?php if ($grupoActivo !== ''): ?><span class="sep">/</span><span><?= e($grupoActivo) ?></span><?php endif; ?>
      <?php if ($activo !== 'inicio'): ?><span class="sep">/</span><strong><?= e($titulo) ?></strong><?php endif; ?>
    </nav>
    <div class="superior-der">
      <?php $urlCaja = pagina_disponible('caja_mi.php') ? 'caja_mi.php' : null; ?>
      <?php if ($miCaja): ?>
        <a class="estado-caja abierta" <?= $urlCaja ? 'href="' . $urlCaja . '"' : '' ?> data-tip="Abriste tu caja el <?= e(fecha_fmt($miCaja['fecha_apertura'])) ?> con <?= e(soles($miCaja['monto_inicial'])) ?>">
          <span class="punto"></span>Caja abierta <small>desde <?= e(date('H:i', strtotime($miCaja['fecha_apertura']))) ?></small></a>
      <?php elseif ($otraCaja): ?>
        <span class="estado-caja ocupada" data-tip="Solo puede haber una caja abierta en el negocio. La tiene <?= e($otraCaja['empleado']) ?>.">
          <span class="punto"></span>Caja en uso <small>por <?= e(explode(' ', $otraCaja['empleado'])[0]) ?></small></span>
      <?php else: ?>
        <a class="estado-caja cerrada" <?= $urlCaja ? 'href="' . $urlCaja . '"' : '' ?> data-tip="Para vender necesitas abrir tu caja">
          <span class="punto"></span>Caja cerrada</a>
      <?php endif; ?>
      <button type="button" class="btn-icono" data-abrir-atajos aria-label="Atajos de teclado" data-tip="Atajos de teclado (?)" data-tip-lado="abajo-izq"><?= icono('keyboard') ?></button>
      <?php if (pagina_disponible('ayuda.php')): ?>
        <a class="btn-icono" href="ayuda.php" aria-label="Ayuda" data-tip="Ayuda (F1)" data-tip-lado="abajo-izq"><?= icono('help') ?></a>
      <?php endif; ?>
    </div>
  </header>

  <main id="contenido" tabindex="-1">
    <div class="titulo-pagina">
      <div>
        <h1><?= e($titulo) ?></h1>
        <?php if (!empty($opc['subtitulo'])): ?><p class="subtitulo"><?= e($opc['subtitulo']) ?></p><?php endif; ?>
      </div>
      <?php if (!empty($opc['acciones'])): ?><div class="titulo-acciones"><?= $opc['acciones'] ?></div><?php endif; ?>
    </div>
<?php
}

/**
 * Cuando el servidor rechaza un formulario de un modal: en vez de perder lo escrito,
 * la página se vuelve a mostrar con el modal abierto, los valores y el mensaje.
 */
function reabrir_modal(string $idModal, array $valores, string $error): void
{
    unset($valores['csrf']);
    $GLOBALS['__reabrir'] = ['modal' => $idModal, 'valores' => $valores, 'error' => $error];
}

/**
 * Cierra el layout: toasts pendientes, datos para el JS y scripts.
 * $scripts = ['assets/js/productos.js', ...]; $extra = datos que la página pasa a su JS (SB.datos.*).
 */
function pagina_fin(array $scripts = [], array $extra = []): void
{
    $datos = array_merge($extra, [
        'flashes'   => tomar_flashes(),
        'atajos'    => $GLOBALS['__pagina']['atajos'] ?? [],
        'atajosNav' => $GLOBALS['__pagina']['atajosNav'] ?? [],
        'reabrir'   => $GLOBALS['__reabrir'] ?? null,
    ]);
    ?>
  </main>
  <footer class="pie">
    <span><?= e(APP_NOMBRE) ?> · Sistema de ventas</span>
    <span>Pulsa <kbd>?</kbd> para ver los atajos de teclado</span>
  </footer>
</div>
<div id="toasts" class="toasts" role="status" aria-live="polite"></div>
<script type="application/json" id="datos-pagina"><?= json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="<?= e(asset('assets/js/app.js')) ?>"></script>
<?php foreach ($scripts as $s): ?>
<script src="<?= e(asset($s)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
<?php
}
