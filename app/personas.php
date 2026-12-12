<?php
/**
 * Reglas de clientes, empleados y contraseñas (references/03 y 04). La skill no traía este archivo:
 * se escribió con el mismo patrón que assets/php (PDO, rol validado dentro, ReglaNegocio en español).
 *
 * Reglas del original:
 *  - Cliente siempre identificado: DNI 8 dígitos, RUC 11 dígitos que empieza por 10, 15, 17 o 20, CE 9–12 alfanuméricos.
 *    Único por (tipo, número). Vendedor y ADMIN crean/editan; solo ADMIN activa/desactiva.
 *  - Empleados solo ADMIN. Usuario ^[a-z0-9._]{4,30}$, contraseña 6–40, DNI 8 dígitos.
 *    Nadie cambia su propio rol ni se desactiva a sí mismo. ADMIN desbloquea cuentas y restablece claves.
 *  - Contraseñas con password_hash (la skill reemplaza el SHA-256 del original).
 * Decisiones nuevas (se declaran):
 *  - El nombre de usuario no se cambia después de crearlo (queda ligado a la auditoría de accesos).
 *  - No se desactiva a un empleado que tiene la caja abierta (tendría que cerrarla primero).
 *  - "Cambiar mi clave" pide la contraseña actual y que la nueva sea distinta.
 */
require_once __DIR__ . '/db.php';

/* ---------------- Clientes ---------------- */

/** Devuelve el mensaje de error del documento o '' si es válido */
function error_documento(string $tipo, string $numero): string
{
    return match ($tipo) {
        'DNI' => preg_match('/^\d{8}$/', $numero) ? '' : 'El DNI debe tener exactamente 8 dígitos.',
        'RUC' => !preg_match('/^\d{11}$/', $numero) ? 'El RUC debe tener exactamente 11 dígitos.'
               : (preg_match('/^(10|15|17|20)/', $numero) ? '' : 'El RUC debe empezar por 10, 15, 17 o 20.'),
        'CE'  => preg_match('/^[A-Za-z0-9]{9,12}$/', $numero) ? '' : 'El carné de extranjería debe tener de 9 a 12 letras o números.',
        default => 'Elige el tipo de documento: DNI, RUC o CE.',
    };
}

/** Crea (id null) o edita un cliente. Lo pueden hacer ADMIN y VENDEDOR. Devuelve id_cliente. */
function guardar_cliente(PDO $pdo, int $idEmpleado, ?int $idCliente, array $d): int
{
    exigir_empleado($pdo, $idEmpleado);
    $tipo   = strtoupper(trim((string) ($d['tipo_documento'] ?? '')));
    $numero = strtoupper(preg_replace('/\s+/', '', (string) ($d['numero_documento'] ?? '')));
    $nombre = preg_replace('/\s+/u', ' ', trim((string) ($d['nombre_razon_social'] ?? '')));
    $tel    = trim((string) ($d['telefono'] ?? ''));
    $dir    = preg_replace('/\s+/u', ' ', trim((string) ($d['direccion'] ?? '')));

    $err = error_documento($tipo, $numero);
    exigir($err === '', $err);
    exigir(mb_strlen($nombre) >= 2 && mb_strlen($nombre) <= 150, $tipo === 'RUC'
        ? 'La razón social debe tener entre 2 y 150 caracteres.' : 'El nombre debe tener entre 2 y 150 caracteres.');
    exigir($tel === '' || preg_match('/^[0-9 +\-]{6,15}$/', $tel) === 1, 'Teléfono: de 6 a 15 caracteres (números, espacios, + o -).');
    exigir(mb_strlen($dir) <= 200, 'La dirección admite como máximo 200 caracteres.');

    $otro = fila($pdo, 'SELECT nombre_razon_social FROM cliente WHERE tipo_documento = ? AND numero_documento = ? AND id_cliente <> ?',
        [$tipo, $numero, (int) $idCliente]);
    exigir($otro === null, "Ya existe un cliente con $tipo $numero: " . ($otro['nombre_razon_social'] ?? '') . '.');

    $vals = [$tipo, $numero, $nombre, $tel === '' ? null : $tel, $dir === '' ? null : $dir];
    if ($idCliente === null) {
        $pdo->prepare('INSERT INTO cliente (tipo_documento, numero_documento, nombre_razon_social, telefono, direccion) VALUES (?,?,?,?,?)')->execute($vals);
        return (int) $pdo->lastInsertId();
    }
    exigir(fila($pdo, 'SELECT 1 FROM cliente WHERE id_cliente = ?', [$idCliente]) !== null, 'El cliente no existe.');
    $vals[] = $idCliente;
    $pdo->prepare('UPDATE cliente SET tipo_documento = ?, numero_documento = ?, nombre_razon_social = ?, telefono = ?, direccion = ? WHERE id_cliente = ?')->execute($vals);
    return $idCliente;
}

/** Solo ADMIN */
function cambiar_estado_cliente(PDO $pdo, int $idAdmin, int $idCliente, string $estado): void
{
    exigir_admin($pdo, $idAdmin);
    exigir(in_array($estado, ['A', 'I'], true), 'Estado no válido.');
    exigir(fila($pdo, 'SELECT 1 FROM cliente WHERE id_cliente = ?', [$idCliente]) !== null, 'El cliente no existe.');
    $pdo->prepare('UPDATE cliente SET estado = ? WHERE id_cliente = ?')->execute([$estado, $idCliente]);
}

/* ---------------- Empleados (solo ADMIN) ---------------- */

function validar_clave_nueva(string $clave): void
{
    $n = mb_strlen($clave);
    exigir($n >= 6 && $n <= 40, 'La contraseña debe tener entre 6 y 40 caracteres.');
}

function validar_datos_empleado(array $d): array
{
    $dni = trim((string) ($d['dni'] ?? ''));
    $nom = preg_replace('/\s+/u', ' ', trim((string) ($d['nombres'] ?? '')));
    $ape = preg_replace('/\s+/u', ' ', trim((string) ($d['apellidos'] ?? '')));
    $tel = trim((string) ($d['telefono'] ?? ''));
    $rol = (string) ($d['rol'] ?? '');
    exigir(preg_match('/^\d{8}$/', $dni) === 1, 'El DNI debe tener exactamente 8 dígitos.');
    exigir(mb_strlen($nom) >= 2 && mb_strlen($nom) <= 80, 'Los nombres deben tener entre 2 y 80 caracteres.');
    exigir(mb_strlen($ape) >= 2 && mb_strlen($ape) <= 80, 'Los apellidos deben tener entre 2 y 80 caracteres.');
    exigir($tel === '' || preg_match('/^[0-9 +\-]{6,15}$/', $tel) === 1, 'Teléfono: de 6 a 15 caracteres (números, espacios, + o -).');
    exigir(in_array($rol, ['ADMIN', 'VENDEDOR'], true), 'Elige el rol: Administrador o Vendedor.');
    return [$dni, $nom, $ape, $tel === '' ? null : $tel, $rol];
}

function crear_empleado(PDO $pdo, int $idAdmin, array $d): int
{
    exigir_admin($pdo, $idAdmin);
    [$dni, $nom, $ape, $tel, $rol] = validar_datos_empleado($d);
    $usuario = trim((string) ($d['usuario'] ?? ''));
    $clave = (string) ($d['clave'] ?? '');
    exigir(preg_match('/^[a-z0-9._]{4,30}$/', $usuario) === 1, 'Usuario: 4 a 30 caracteres (minúsculas sin tilde, números, punto o guion bajo).');
    validar_clave_nueva($clave);
    exigir(fila($pdo, 'SELECT 1 FROM empleado WHERE usuario = ?', [$usuario]) === null, "El usuario \"$usuario\" ya está en uso.");
    $otro = fila($pdo, "SELECT CONCAT(nombres, ' ', apellidos) AS n FROM empleado WHERE dni = ?", [$dni]);
    exigir($otro === null, "El DNI $dni ya está registrado para " . ($otro['n'] ?? '') . '.');
    $pdo->prepare('INSERT INTO empleado (dni, nombres, apellidos, telefono, usuario, clave_hash, rol) VALUES (?,?,?,?,?,?,?)')
        ->execute([$dni, $nom, $ape, $tel, $usuario, password_hash($clave, PASSWORD_DEFAULT), $rol]);
    return (int) $pdo->lastInsertId();
}

function editar_empleado(PDO $pdo, int $idAdmin, int $idEmpleado, array $d): void
{
    exigir_admin($pdo, $idAdmin);
    $e = fila($pdo, 'SELECT rol FROM empleado WHERE id_empleado = ?', [$idEmpleado]);
    exigir($e !== null, 'El empleado no existe.');
    [$dni, $nom, $ape, $tel, $rol] = validar_datos_empleado($d);
    exigir($idEmpleado !== $idAdmin || $rol === $e['rol'], 'No puedes cambiar tu propio rol.');
    $otro = fila($pdo, "SELECT CONCAT(nombres, ' ', apellidos) AS n FROM empleado WHERE dni = ? AND id_empleado <> ?", [$dni, $idEmpleado]);
    exigir($otro === null, "El DNI $dni ya está registrado para " . ($otro['n'] ?? '') . '.');
    $pdo->prepare('UPDATE empleado SET dni = ?, nombres = ?, apellidos = ?, telefono = ?, rol = ? WHERE id_empleado = ?')
        ->execute([$dni, $nom, $ape, $tel, $rol, $idEmpleado]);
}

function cambiar_estado_empleado(PDO $pdo, int $idAdmin, int $idEmpleado, string $estado): void
{
    exigir_admin($pdo, $idAdmin);
    exigir(in_array($estado, ['A', 'I'], true), 'Estado no válido.');
    exigir(fila($pdo, 'SELECT 1 FROM empleado WHERE id_empleado = ?', [$idEmpleado]) !== null, 'El empleado no existe.');
    if ($estado === 'I') {
        exigir($idEmpleado !== $idAdmin, 'No puedes desactivarte a ti mismo.');
        exigir(fila($pdo, "SELECT 1 FROM caja WHERE id_empleado = ? AND estado = 'ABIERTA'", [$idEmpleado]) === null,
            'No se puede desactivar: este empleado tiene la caja abierta. Debe cerrarla primero.');
    }
    $pdo->prepare('UPDATE empleado SET estado = ? WHERE id_empleado = ?')->execute([$estado, $idEmpleado]);
}

/** Quita el bloqueo por intentos fallidos (UPDATE indicado en references/03) */
function desbloquear_empleado(PDO $pdo, int $idAdmin, int $idEmpleado): void
{
    exigir_admin($pdo, $idAdmin);
    exigir(fila($pdo, 'SELECT 1 FROM empleado WHERE id_empleado = ?', [$idEmpleado]) !== null, 'El empleado no existe.');
    $pdo->prepare('UPDATE empleado SET bloqueado_hasta = NULL, intentos_fallidos = 0 WHERE id_empleado = ?')->execute([$idEmpleado]);
}

/** El ADMIN pone una contraseña nueva a otro empleado (y de paso lo desbloquea) */
function restablecer_clave(PDO $pdo, int $idAdmin, int $idEmpleado, string $nueva): void
{
    exigir_admin($pdo, $idAdmin);
    exigir(fila($pdo, 'SELECT 1 FROM empleado WHERE id_empleado = ?', [$idEmpleado]) !== null, 'El empleado no existe.');
    validar_clave_nueva($nueva);
    $pdo->prepare('UPDATE empleado SET clave_hash = ?, intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id_empleado = ?')
        ->execute([password_hash($nueva, PASSWORD_DEFAULT), $idEmpleado]);
}

/** "Cambiar mi clave": cualquier empleado activo, con su contraseña actual */
function cambiar_mi_clave(PDO $pdo, int $idEmpleado, string $actual, string $nueva, string $confirmar): void
{
    exigir_empleado($pdo, $idEmpleado);
    $hash = (string) valor($pdo, 'SELECT clave_hash FROM empleado WHERE id_empleado = ?', [$idEmpleado]);
    exigir(password_verify($actual, $hash), 'La contraseña actual no es correcta.');
    validar_clave_nueva($nueva);
    exigir($nueva === $confirmar, 'La confirmación no coincide con la contraseña nueva.');
    exigir(!password_verify($nueva, $hash), 'La contraseña nueva debe ser distinta de la actual.');
    $pdo->prepare('UPDATE empleado SET clave_hash = ? WHERE id_empleado = ?')->execute([password_hash($nueva, PASSWORD_DEFAULT), $idEmpleado]);
}
