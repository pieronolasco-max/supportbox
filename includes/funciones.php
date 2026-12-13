<?php
/**
 * Utilidades de presentación de supportBox (no contienen reglas de negocio: esas viven en app/).
 * Cada página hace:  require_once __DIR__ . '/includes/funciones.php';
 */
require_once __DIR__ . '/../app/auth.php';

// Publicado con HTTPS (InfinityFree con SSL activo): la cookie de sesión solo viaja cifrada.
// Se configura aquí, antes de session_start(), para no modificar la lógica copiada de la skill (app/auth.php).
if ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') {
    ini_set('session.cookie_secure', '1');
}
ini_set('session.use_strict_mode', '1');   // no acepta identificadores de sesión inventados

/**
 * Último recurso ante un fallo técnico no capturado (p. ej. la base de datos no responde al publicar):
 * el detalle va al log de PHP y el usuario ve un mensaje claro, sin rutas ni datos internos.
 * Las APIs (api_*.php) responden JSON para que el aviso salga en pantalla.
 */
set_exception_handler(function (Throwable $e): void {
    error_log('supportBox: ' . $e);
    // Códigos de MySQL/MariaDB al conectar: acceso denegado, base inexistente, servidor caído o inalcanzable
    $conexion = $e instanceof PDOException && in_array((int) $e->getCode(), [1044, 1045, 1049, 2002, 2003, 2005, 2006], true);
    $msg = $conexion
        ? 'No se pudo conectar a la base de datos. Revisa los datos de app/config.php y que MySQL esté en marcha.'
        : 'Ocurrió un error inesperado. Inténtalo de nuevo; si se repite, avisa al administrador.';
    if (!headers_sent()) http_response_code($conexion ? 503 : 500);
    $esApi = str_starts_with(basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')), 'api_');
    if ($esApi) {
        if (!headers_sent()) header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'mensaje' => $msg], JSON_UNESCAPED_UNICODE);
        return;
    }
    if (!headers_sent()) header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . e(APP_NOMBRE) . '</title><style>body{font-family:system-ui,sans-serif;background:#f1f5f9;color:#0f172a;display:grid;place-items:center;min-height:100vh;margin:0}'
        . 'main{background:#fff;border-radius:14px;padding:2rem;max-width:30rem;box-shadow:0 4px 18px rgba(15,23,42,.08)}h1{font-size:1.2rem;margin-top:0}a{color:#0f766e;font-weight:600}</style></head>'
        . '<body><main><h1>' . e(APP_NOMBRE) . ' no está disponible en este momento</h1><p>' . e($msg) . '</p><p><a href="index.php">Reintentar</a></p></main></body></html>';
});

/** Escapa texto para HTML. Usar SIEMPRE al imprimir datos de la BD o del usuario. */
function e($texto): string
{
    return htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
}

/** S/ 1,234.50 */
function soles($monto): string
{
    return 'S/ ' . number_format((float) $monto, 2, '.', ',');
}

/** Cantidad: entera para UND, hasta 3 decimales para KG */
function cantidad_fmt($cantidad, string $unidad = 'UND'): string
{
    if ($unidad === 'UND') {
        return number_format((float) $cantidad, 0, '.', ',');
    }
    return rtrim(rtrim(number_format((float) $cantidad, 3, '.', ','), '0'), '.');
}

function fecha_fmt(?string $fecha, bool $conHora = true): string
{
    if ($fecha === null || $fecha === '') {
        return '—';
    }
    return date($conHora ? 'd/m/Y H:i' : 'd/m/Y', strtotime($fecha));
}

/* ---------------- Mensajes "flash" (se muestran como toasts en la siguiente página) ---------------- */

/** $tipo: ok | error | info | aviso */
function flash(string $tipo, string $mensaje): void
{
    iniciar_sesion_segura();
    $_SESSION['flash'][] = ['tipo' => $tipo, 'mensaje' => $mensaje];
}

function tomar_flashes(): array
{
    iniciar_sesion_segura();
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/** Post/Redirect/Get */
function redirigir(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/** URL de la página actual (para volver a ella tras un POST) */
function url_actual(): string
{
    return basename($_SERVER['SCRIPT_NAME']) . (empty($_SERVER['QUERY_STRING']) ? '' : '?' . $_SERVER['QUERY_STRING']);
}

/**
 * Valida el token CSRF de un POST. Si caducó, en vez de la pantalla en blanco de csrf_validar()
 * avisa con un mensaje claro y vuelve a la página. Después llama igualmente a csrf_validar().
 */
function validar_post(?string $volverA = null): void
{
    iniciar_sesion_segura();
    $ok = isset($_POST['csrf'], $_SESSION['csrf']) && hash_equals($_SESSION['csrf'], (string) $_POST['csrf']);
    if (!$ok) {
        flash('error', 'La página estaba abierta hace mucho y caducó por seguridad. Vuelve a intentarlo.');
        redirigir($volverA ?? url_actual());
    }
    csrf_validar();
}

/**
 * Ejecuta una operación de negocio con el patrón de references/05:
 * ReglaNegocio -> su mensaje tal cual; cualquier otro error -> se registra y mensaje genérico.
 * Devuelve null si salió bien o el texto del error.
 */
function intentar(callable $fn): ?string
{
    try {
        $fn();
        return null;
    } catch (ReglaNegocio $e) {
        return $e->getMessage();
    } catch (Throwable $e) {
        error_log((string) $e);
        return 'Ocurrió un error inesperado.';
    }
}

/**
 * Página de inicio según el rol. Pedido para supportBox: el vendedor solo usa Nueva venta, Mi caja, Mis ventas y Clientes,
 * así que entra directo a Nueva venta (o a lo que ya esté construido de esa lista).
 */
function inicio_de(array $u): string
{
    if ($u['rol'] === 'ADMIN') {
        return 'index.php';
    }
    foreach (['venta_nueva.php', 'caja_mi.php', 'ventas.php'] as $p) {
        if (pagina_disponible($p)) {
            return $p;
        }
    }
    return 'clientes.php';
}

/** Medios de pago del original: clave => [texto, ícono]. Mismo orden en Mi caja, Cierres y Nueva venta. */
function medios_pago(): array
{
    return ['EFECTIVO' => ['Efectivo', 'cash'], 'TARJETA' => ['Tarjeta', 'card'],
            'YAPE_PLIN' => ['Yape / Plin', 'phone'], 'TRANSFERENCIA' => ['Transferencia', 'bank']];
}

/** Duración legible entre una fecha y ahora: «2 h 15 min», «40 min» */
function duracion_desde(string $fecha, ?string $hasta = null): string
{
    $min = max(0, intdiv(($hasta ? strtotime($hasta) : time()) - strtotime($fecha), 60));
    if ($min < 60) {
        return $min . ' min';
    }
    if ($min < 1440) {
        return intdiv($min, 60) . ' h' . ($min % 60 ? ' ' . ($min % 60) . ' min' : '');
    }
    return intdiv($min, 1440) . ' d ' . intdiv($min % 1440, 60) . ' h';
}

/** Chip de diferencia de caja: cuadra / sobra / falta */
function chip_diferencia($dif): string
{
    $c = centimos((string) $dif);
    if ($c === 0) {
        return chip('Cuadra', 'ok', 'check');
    }
    return $c > 0 ? chip('Sobra ' . soles(abs($c) / 100), 'info', 'plus') : chip('Falta ' . soles(abs($c) / 100), 'error', 'alert');
}

/** Caja ABIERTA del empleado (o null) */
function caja_abierta_de(PDO $pdo, int $idEmpleado): ?array
{
    return fila($pdo, "SELECT * FROM caja WHERE id_empleado = ? AND estado = 'ABIERTA'", [$idEmpleado]);
}

/** Caja ABIERTA de cualquier empleado (solo hay una en todo el negocio) */
function caja_abierta_negocio(PDO $pdo): ?array
{
    return fila($pdo, "SELECT c.*, CONCAT(e.nombres, ' ', e.apellidos) AS empleado
                         FROM caja c JOIN empleado e ON e.id_empleado = c.id_empleado
                        WHERE c.estado = 'ABIERTA'");
}

/**
 * Página solo para ADMIN. Muestra un aviso amigable dentro del layout (en vez de una pantalla en blanco)
 * y además deja la validación original de requerir_admin() como respaldo.
 */
function pagina_admin(string $titulo, string $activo): array
{
    $u = requerir_login();
    if ($u['rol'] !== 'ADMIN') {
        http_response_code(403);
        pagina_inicio($u, $titulo, $activo);
        echo estado_vacio('lock', 'Esta sección es solo para el administrador',
            'Tu usuario es de tipo vendedor. Si necesitas hacer esta operación, pídesela a un administrador.',
            '<a class="btn" href="index.php">' . icono('home') . ' Volver al inicio</a>');
        pagina_fin();
        exit;
    }
    return requerir_admin();
}

/* ---------------- Íconos SVG (trazo, 24×24) ---------------- */

function icono(string $nombre, string $clase = ''): string
{
    static $p = [
        'home'     => '<path d="M3 10.5 12 3l9 7.5V21h-6v-6H9v6H3z"/>',
        'cart'     => '<circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l2.7 12.4a1 1 0 0 0 1 .8h9.6a1 1 0 0 0 1-.8L21 7H6"/>',
        'receipt'  => '<path d="M5 3h14v18l-3-2-2 2-2-2-2 2-2-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
        'cash'     => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="3"/><path d="M6 12h.01M18 12h.01"/>',
        'archive'  => '<rect x="3" y="4" width="18" height="5" rx="1"/><path d="M5 9v11h14V9M10 13h4"/>',
        'box'      => '<path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="M3 8l9 5 9-5M12 13v8"/>',
        'tag'      => '<path d="M3 3h8l10 10-8 8L3 11z"/><circle cx="7.5" cy="7.5" r="1.5"/>',
        'users'    => '<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0"/><path d="M16 4a4 4 0 0 1 0 8M22 21a7 7 0 0 0-4-6.3"/>',
        'badge'    => '<rect x="4" y="3" width="16" height="18" rx="2"/><circle cx="12" cy="10" r="3"/><path d="M8 17a4 4 0 0 1 8 0"/>',
        'chart'    => '<path d="M3 3v18h18"/><path d="M7 15v-4M12 15V7M17 15v-7"/>',
        'shield'   => '<path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6z"/>',
        'key'      => '<circle cx="7.5" cy="15.5" r="4.5"/><path d="M11 12 21 2M17 6l3 3M15 8l2 2"/>',
        'help'     => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.7v.5M12 17h.01"/>',
        'logout'   => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
        'menu'     => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'x'        => '<path d="M18 6 6 18M6 6l12 12"/>',
        'check'    => '<path d="M20 6 9 17l-5-5"/>',
        'alert'    => '<path d="M12 3 2 21h20z"/><path d="M12 10v4M12 18h.01"/>',
        'info'     => '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7h.01"/>',
        'eye'      => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'eyeoff'   => '<path d="M3 3l18 18M10.6 5.1A10 10 0 0 1 12 5c6.5 0 10 7 10 7a17 17 0 0 1-3.3 4.2M6.6 6.6A17 17 0 0 0 2 12s3.5 7 10 7a9.6 9.6 0 0 0 5.4-1.6M9.9 9.9a3 3 0 0 0 4.2 4.2"/>',
        'user'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'lock'     => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'keyboard' => '<rect x="2" y="6" width="20" height="12" rx="2"/><path d="M6 10h.01M10 10h.01M14 10h.01M18 10h.01M7 14h10"/>',
        'search'   => '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
        'plus'     => '<path d="M12 5v14M5 12h14"/>',
        'minus'    => '<path d="M5 12h14"/>',
        'edit'     => '<path d="M4 20h4L20 8l-4-4L4 16z"/>',
        'trash'    => '<path d="M3 6h18M8 6V4h8v2M6 6l1 15h10l1-15"/>',
        'inbox'    => '<path d="M3 13h5l1 3h6l1-3h5"/><path d="M5 5h14l2 8v6H3v-6z"/>',
        'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'power'    => '<path d="M12 3v9"/><path d="M6.3 6.3a8 8 0 1 0 11.4 0"/>',
        'unlock'   => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 7.5-2"/>',
        'printer'  => '<path d="M6 9V3h12v6"/><rect x="3" y="9" width="18" height="8" rx="2"/><path d="M7 14h10v7H7z"/>',
        'ban'      => '<circle cx="12" cy="12" r="9"/><path d="m5.6 5.6 12.8 12.8"/>',
        'arrow-l'  => '<path d="M19 12H5M12 19l-7-7 7-7"/>',
        'down'     => '<path d="M12 5v14M19 12l-7 7-7-7"/>',
        'filter'   => '<path d="M3 4h18l-7 9v6l-4 2v-8z"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
        'card'     => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/>',
        'phone'    => '<rect x="6" y="2" width="12" height="20" rx="2"/><path d="M11 18h2"/>',
        'bank'     => '<path d="M3 10 12 4l9 6M5 10v8M9.5 10v8M14.5 10v8M19 10v8M3 21h18"/>',
        'scale'    => '<path d="M12 3v18M7 21h10M5 7h14M5 7l-3 7a3 3 0 0 0 6 0zM19 7l-3 7a3 3 0 0 0 6 0z"/>',
        'image'    =>'<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-5-5L5 21"/>',
        'camera'   => '<path d="M4 8h3l2-3h6l2 3h3a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1z"/><circle cx="12" cy="13.5" r="3.5"/>',
        'upload'   => '<path d="M12 16V4M7 9l5-5 5 5M4 20h16"/>',
        'refresh'  => '<path d="M20 11a8 8 0 1 0-2.3 5.7M20 4v7h-7"/>',
        // Íconos de categoría (ver iconos_categoria() en app/catalogo.php)
        'caja'        => '<path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="M3 8l9 5 9-5M12 13v8"/>',
        'canasta'     => '<path d="M3 10h18l-2 10H5z"/><path d="M8 10l4-6 4 6M9 14v3M12 14v3M15 14v3"/>',
        'botella'     => '<path d="M10 2h4v3l1.5 3v12a2 2 0 0 1-2 2h-3a2 2 0 0 1-2-2V8L10 5z"/><path d="M8.5 13h7"/>',
        'leche'       => '<path d="M8 2h8v3l2 4v13H6V9l2-4z"/><path d="M6 9h12M10 14h4"/>',
        'limpieza'    => '<path d="M12 3l1.8 4.7 4.7 1.8-4.7 1.8L12 16l-1.8-4.7L5.5 9.5l4.7-1.8z"/><path d="M19 15l.8 2.2 2.2.8-2.2.8L19 21l-.8-2.2-2.2-.8 2.2-.8z"/>',
        'herramienta' => '<path d="M14 4l6 6-3 3-6-6z"/><path d="M11 7 3 15a2 2 0 0 0 3 3l8-8"/>',
        'lapiz'       => '<path d="M4 20l1-5L16 4l4 4L9 19z"/><path d="M13 7l4 4"/>',
        'galleta'     => '<circle cx="12" cy="12" r="9"/><path d="M8.5 9h.01M14 8h.01M15.5 13.5h.01M10 15h.01M12 11.5h.01"/>',
        'manzana'     => '<path d="M12 7c-2-2-7-1.5-7 4 0 4 3 9 5 9 1 0 1.3-.5 2-.5s1 .5 2 .5c2 0 5-5 5-9 0-5.5-5-6-7-4z"/><path d="M12 7c0-2 1-4 3-4"/>',
        'pan'         => '<path d="M4 11a4 4 0 0 1 3-6h10a4 4 0 0 1 3 6v9H4z"/><path d="M9 11v9M15 11v9"/>',
        'cuidado'     => '<path d="M12 3s6 6.5 6 11a6 6 0 0 1-12 0c0-4.5 6-11 6-11z"/>',
        'congelado'   => '<path d="M12 2v20M4 7l16 10M20 7 4 17"/>',
    ];
    $svg = $p[$nombre] ?? $p['info'];
    return '<svg class="ico ' . e($clase) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $svg . '</svg>';
}

/** Bloque de "estado vacío": ícono + título + explicación + acción sugerida */
function estado_vacio(string $icono, string $titulo, string $texto = '', string $accionHtml = ''): string
{
    return '<div class="vacio">' . icono($icono, 'vacio-ico')
        . '<h3>' . e($titulo) . '</h3>'
        . ($texto !== '' ? '<p>' . e($texto) . '</p>' : '')
        . ($accionHtml !== '' ? '<div class="vacio-accion">' . $accionHtml . '</div>' : '')
        . '</div>';
}

/** Etiqueta de estado con color e ícono (no depende solo del color) */
function chip(string $texto, string $tipo = 'neutro', string $ico = ''): string
{
    return '<span class="chip chip-' . e($tipo) . '">' . ($ico !== '' ? icono($ico) : '') . e($texto) . '</span>';
}

/** Icono "?" con tooltip para explicar un campo o una regla */
function ayuda_tip(string $texto): string
{
    return '<span class="tip-ico" tabindex="0" role="note" data-tip="' . e($texto) . '" aria-label="' . e($texto) . '">?</span>';
}

/* ---------------- FUNCIONALIDAD NUEVA: categorías con ícono/color, marca y fotos ---------------- */
require_once __DIR__ . '/../app/fotos.php';

/** Color seguro para un atributo style (viene de la BD, que ya lo restringe con un CHECK) */
function color_css(?string $c): string
{
    return is_string($c) && preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? $c : '#0f766e';
}

/** Chip de categoría: ícono en su color + nombre. $c: nombre, icono, color */
function cat_chip(array $c, bool $conNombre = true): string
{
    return '<span class="cat-chip" style="--c:' . color_css($c['color'] ?? null) . '"' . ($conNombre ? '' : ' data-tip="' . e($c['nombre'] ?? '') . '"') . '>'
        . '<span class="cat-ico">' . icono($c['icono'] ?? 'caja') . '</span>' . ($conNombre ? e($c['nombre'] ?? '') : '') . '</span>';
}

/**
 * Foto del producto, o una ilustración con el ícono y color de su categoría si no tiene.
 * $p: nombre, foto, cat_icono, cat_color, categoria. $tam: mini | media | grande.
 */
function foto_producto(array $p, string $tam = 'mini'): string
{
    $url = foto_url($p['foto'] ?? null);
    $px = ['mini' => 44, 'media' => 160, 'grande' => 360][$tam] ?? 44;
    if ($url !== null) {
        return '<img class="foto foto-' . e($tam) . '" src="' . e($url) . '" alt="Foto de ' . e($p['nombre']) . '" loading="lazy" decoding="async" width="' . $px . '" height="' . $px . '">';
    }
    return '<span class="foto foto-' . e($tam) . ' sin-foto" style="--c:' . color_css($p['cat_color'] ?? null) . '" role="img" aria-label="Sin foto (' . e($p['categoria'] ?? 'producto') . ')">'
        . icono($p['cat_icono'] ?? 'caja') . '</span>';
}

/** Nombre del producto con su marca al lado */
function nombre_producto(array $p): string
{
    return '<strong>' . e($p['nombre']) . '</strong>' . (!empty($p['marca']) ? ' <span class="prod-marca">' . e($p['marca']) . '</span>' : '');
}

/**
 * Datos de un producto para la ficha y las listas en JS (SB.abrirFicha). $p debe traer los campos de producto
 * y categoria, cat_icono, cat_color. Incluye el HTML ya armado de la foto (o ilustración) y del chip de categoría.
 */
function datos_ficha(array $p): array
{
    return [
        'id_producto' => (int) $p['id_producto'], 'codigo' => $p['codigo'], 'nombre' => $p['nombre'], 'marca' => $p['marca'],
        'id_categoria' => (int) $p['id_categoria'], 'unidad_medida' => $p['unidad_medida'], 'precio_venta' => $p['precio_venta'],
        'stock_actual' => $p['stock_actual'], 'stock_minimo' => rtrim(rtrim($p['stock_minimo'], '0'), '.'), 'estado' => $p['estado'],
        'foto_url' => foto_url($p['foto'] ?? null),
        'foto_html_grande' => foto_producto($p, 'grande'), 'foto_html' => foto_producto($p, 'media'),
        'cat_html' => cat_chip(['nombre' => $p['categoria'], 'icono' => $p['cat_icono'], 'color' => $p['cat_color']]),
    ];
}

require_once __DIR__ . '/layout.php';
