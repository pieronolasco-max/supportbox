<?php
require_once __DIR__ . '/db.php';

/**
 * Login con control de intentos fallidos (mismas reglas que pkg_seguridad.login del original):
 *  - 5 contraseñas incorrectas seguidas bloquean la cuenta 15 minutos.
 *  - Cada intento (exitoso o no) queda en acceso_log.
 *  - Mensaje genérico para usuario inexistente / inactivo / clave mala (no revela cuál fue).
 * En MySQL no hay transacciones autónomas: el contador se guarda FUERA de cualquier
 * transacción abierta (aquí no hay ninguna), así que el UPDATE no se pierde.
 * Devuelve ['id_empleado'=>, 'nombre'=>, 'rol'=>] o lanza ReglaNegocio.
 */
function login(PDO $pdo, string $usuario, string $clave): array
{
    $usuario = mb_substr(trim($usuario), 0, 60);
    $generico = 'Usuario o contraseña incorrectos, o usuario inactivo.';
    $origen = $_SERVER['REMOTE_ADDR'] ?? 'cli';

    $e = fila($pdo, 'SELECT * FROM empleado WHERE usuario = ?', [$usuario]);
    if ($e === null) {
        registrar_acceso($pdo, $usuario, null, 'USUARIO_INEXISTENTE', $origen);
        throw new ReglaNegocio($generico);
    }
    if ($e['estado'] !== 'A') {
        registrar_acceso($pdo, $usuario, (int) $e['id_empleado'], 'USUARIO_INACTIVO', $origen);
        throw new ReglaNegocio($generico);
    }
    if ($e['bloqueado_hasta'] !== null && strtotime($e['bloqueado_hasta']) > time()) {
        $min = max(1, (int) ceil((strtotime($e['bloqueado_hasta']) - time()) / 60));
        registrar_acceso($pdo, $usuario, (int) $e['id_empleado'], 'CUENTA_BLOQUEADA', $origen);
        throw new ReglaNegocio("La cuenta está bloqueada por intentos fallidos. Intenta de nuevo en $min minuto(s) o pide a un administrador que la desbloquee.");
    }
    if (!password_verify($clave, $e['clave_hash'])) {
        $id = (int) $e['id_empleado'];
        $pdo->prepare('UPDATE empleado SET intentos_fallidos = intentos_fallidos + 1 WHERE id_empleado = ?')->execute([$id]);
        registrar_acceso($pdo, $usuario, $id, 'CLAVE_INCORRECTA', $origen);
        if ((int) valor($pdo, 'SELECT intentos_fallidos FROM empleado WHERE id_empleado = ?', [$id]) >= MAX_INTENTOS) {
            $pdo->prepare('UPDATE empleado SET intentos_fallidos = 0, bloqueado_hasta = DATE_ADD(NOW(), INTERVAL ' . (int) MINUTOS_BLOQUEO . ' MINUTE) WHERE id_empleado = ?')->execute([$id]);
            registrar_acceso($pdo, $usuario, $id, 'BLOQUEO_APLICADO', $origen);
            throw new ReglaNegocio('Demasiados intentos fallidos: la cuenta se bloqueó por ' . MINUTOS_BLOQUEO . ' minutos.');
        }
        throw new ReglaNegocio($generico);
    }
    $pdo->prepare('UPDATE empleado SET intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id_empleado = ? AND (intentos_fallidos > 0 OR bloqueado_hasta IS NOT NULL)')
        ->execute([$e['id_empleado']]);
    registrar_acceso($pdo, $usuario, (int) $e['id_empleado'], 'EXITO', $origen);
    return ['id_empleado' => (int) $e['id_empleado'], 'nombre' => $e['nombres'] . ' ' . $e['apellidos'], 'rol' => $e['rol']];
}

function registrar_acceso(PDO $pdo, string $usuario, ?int $idEmpleado, string $resultado, string $origen): void
{
    $pdo->prepare('INSERT INTO acceso_log (usuario, id_empleado, resultado, origen) VALUES (?,?,?,?)')
        ->execute([mb_substr($usuario, 0, 60), $idEmpleado, $resultado, mb_substr($origen, 0, 64)]);
}

/* ---------------- Sesión y permisos (usar al inicio de cada página) ---------------- */

function iniciar_sesion_segura(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax']);
    }
}

/** Guarda al usuario en la sesión después de login() */
function abrir_sesion(array $usuario): void
{
    iniciar_sesion_segura();
    session_regenerate_id(true);   // evita fijación de sesión
    $_SESSION['usuario'] = $usuario;
}

function usuario_actual(): ?array
{
    iniciar_sesion_segura();
    return $_SESSION['usuario'] ?? null;
}

function requerir_login(): array
{
    $u = usuario_actual();
    if ($u === null) {
        header('Location: login.php');
        exit;
    }
    return $u;
}

/** Páginas solo para el administrador (además, cada función de negocio vuelve a validar el rol) */
function requerir_admin(): array
{
    $u = requerir_login();
    if ($u['rol'] !== 'ADMIN') {
        http_response_code(403);
        exit('No tienes permiso para ver esta página.');
    }
    return $u;
}

/* ---------------- CSRF (el original lo traía activado con Spring Security) ---------------- */

function csrf_token(): string
{
    iniciar_sesion_segura();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_campo(): string
{
    return '<input type="hidden" name="csrf" value="' . htmlspecialchars(csrf_token()) . '">';
}

function csrf_validar(): void
{
    iniciar_sesion_segura();
    $ok = isset($_POST['csrf'], $_SESSION['csrf']) && hash_equals($_SESSION['csrf'], (string) $_POST['csrf']);
    if (!$ok) {
        http_response_code(400);
        exit('Solicitud no válida (token de seguridad). Recarga la página.');
    }
}
