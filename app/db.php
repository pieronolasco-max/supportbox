<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/errores.php';

/** Conexión PDO única. Siempre con excepciones y UTF-8; la hora de la sesión de MySQL queda en Lima. */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NOMBRE . ';charset=utf8mb4',
            DB_USER, DB_CLAVE,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
             PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
             PDO::ATTR_EMULATE_PREPARES => false]
        );
        $pdo->exec("SET time_zone = '" . MYSQL_TZ . "'");
    }
    return $pdo;
}

/** Ejecuta $fn dentro de UNA transacción: si algo falla, ROLLBACK y no queda nada guardado. */
function transaccion(PDO $pdo, callable $fn)
{
    $pdo->beginTransaction();
    try {
        $r = $fn();
        $pdo->commit();
        return $r;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** Una fila o null */
function fila(PDO $pdo, string $sql, array $params = []): ?array
{
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $f = $st->fetch();
    return $f === false ? null : $f;
}

/** Un solo valor (la primera columna de la primera fila) */
function valor(PDO $pdo, string $sql, array $params = [])
{
    $f = fila($pdo, $sql, $params);
    return $f === null ? null : array_values($f)[0];
}

/** Empleado activo o error. Devuelve la fila. */
function exigir_empleado(PDO $pdo, int $idEmpleado): array
{
    $e = fila($pdo, "SELECT id_empleado, rol FROM empleado WHERE id_empleado = ? AND estado = 'A'", [$idEmpleado]);
    exigir($e !== null, 'Empleado no válido o inactivo.');
    return $e;
}

function exigir_admin(PDO $pdo, int $idEmpleado): void
{
    $e = exigir_empleado($pdo, $idEmpleado);
    exigir($e['rol'] === 'ADMIN', 'Solo el administrador puede realizar esta operación.');
}

/** "12.5" / "12,5" / 12.5 -> número con 3 decimales como texto: "12.500" */
function cantidad_texto($x): string
{
    $n = round((float) str_replace(',', '.', (string) $x), 3);
    return number_format($n, 3, '.', '');
}

/** Para comparar cantidades sin errores de coma flotante (3 decimales -> enteros) */
function milesimas($x): int
{
    return (int) round(((float) $x) * 1000);
}

/** Para comparar dinero sin errores de coma flotante (2 decimales -> céntimos) */
function centimos($x): int
{
    return (int) round(((float) $x) * 100);
}
