<?php
/**
 * Ayudantes para los endpoints JSON (api_*.php): siempre responden JSON, con sesión y token CSRF verificados.
 * Las reglas de negocio siguen en app/: aquí solo se traduce la petición y la respuesta.
 */
require_once __DIR__ . '/funciones.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function api_responder(array $datos, int $codigo = 200): never
{
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

/** Usuario con sesión iniciada o 401 */
function api_usuario(): array
{
    $u = usuario_actual();
    if ($u === null) {
        api_responder(['ok' => false, 'mensaje' => 'Tu sesión terminó. Vuelve a iniciar sesión.'], 401);
    }
    return $u;
}

/** Solo POST con el token CSRF (cabecera X-CSRF o campo csrf) */
function api_exigir_post(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        api_responder(['ok' => false, 'mensaje' => 'Método no permitido.'], 405);
    }
    $token = (string) ($_SERVER['HTTP_X_CSRF'] ?? ($_POST['csrf'] ?? ''));
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $token)) {
        api_responder(['ok' => false, 'mensaje' => 'La página caducó por seguridad. Recárgala (F5) e inténtalo de nuevo.'], 400);
    }
}

/** Cuerpo JSON de la petición como arreglo (o [] si no es JSON válido) */
function api_entrada_json(): array
{
    $d = json_decode((string) file_get_contents('php://input'), true);
    return is_array($d) ? $d : [];
}

/** Ejecuta la función de negocio: ReglaNegocio -> {ok:false, mensaje} (422); fallo técnico -> 500 genérico */
function api_ejecutar(callable $fn): never
{
    try {
        api_responder(['ok' => true] + $fn());
    } catch (ReglaNegocio $e) {
        api_responder(['ok' => false, 'mensaje' => $e->getMessage()], 422);
    } catch (Throwable $e) {
        error_log((string) $e);
        api_responder(['ok' => false, 'mensaje' => 'Ocurrió un error inesperado. No se registró nada; inténtalo de nuevo.'], 500);
    }
}
