<?php
/**
 * Utilidades de presentación de supportBox (no contienen reglas de negocio: esas viven en app/).
 * Cada página hace:  require_once __DIR__ . '/includes/funciones.php';
 */
require_once __DIR__ . '/../app/auth.php';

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

require_once __DIR__ . '/layout.php';
