<?php
require_once __DIR__ . '/db.php';

/** Efectivo fijo con que arranca la caja (configuracion.FONDO_CAJA, por defecto 100) */
function fondo_caja(PDO $pdo): string
{
    return (string) (valor($pdo, "SELECT valor FROM configuracion WHERE clave = 'FONDO_CAJA'") ?? '100');
}

/**
 * Monto con que abre la próxima caja (versión simplificada, un solo punto de venta):
 *  - Primer turno, o el último turno cerró en un día anterior  -> fondo fijo.
 *  - El último turno cerró HOY                                 -> sigue con el efectivo contado al cerrar.
 * El original, además, registraba en cierre_dia el excedente sobre el fondo ("retiro") con un job a las 23:59.
 * Aquí ese retiro NO se registra (ver references/07-alcance-y-simplificaciones.md).
 */
function monto_proxima_apertura(PDO $pdo): string
{
    $u = fila($pdo, "SELECT efectivo_contado, DATE(fecha_cierre) AS dia FROM caja WHERE estado = 'CERRADA' ORDER BY fecha_cierre DESC, id_caja DESC LIMIT 1");
    if ($u === null || $u['dia'] < date('Y-m-d')) {
        return fondo_caja($pdo);
    }
    return $u['efectivo_contado'];
}

/** Abre la caja del empleado. Devuelve id_caja. */
function abrir_caja(PDO $pdo, int $idEmpleado): int
{
    return transaccion($pdo, function () use ($pdo, $idEmpleado) {
        exigir_empleado($pdo, $idEmpleado);
        // Bloquea el "punto de venta" (aquí: las cajas abiertas) para que dos personas no abran a la vez
        $abiertas = $pdo->query("SELECT c.id_empleado, CONCAT(e.nombres, ' ', e.apellidos) AS cajero
                                   FROM caja c JOIN empleado e ON e.id_empleado = c.id_empleado
                                  WHERE c.estado = 'ABIERTA' FOR UPDATE")->fetchAll();
        foreach ($abiertas as $a) {
            exigir((int) $a['id_empleado'] !== $idEmpleado, 'Ya tienes una caja abierta. Ciérrala antes de abrir otra.');
            throw new ReglaNegocio('La caja ya está abierta por ' . $a['cajero'] . '.');
        }
        try {
            $pdo->prepare('INSERT INTO caja (id_empleado, monto_inicial) VALUES (?, ?)')
                ->execute([$idEmpleado, monto_proxima_apertura($pdo)]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {   // índice único uq_caja_abierta: carrera entre dos aperturas
                throw new ReglaNegocio('La caja ya está abierta.');
            }
            throw $e;
        }
        return (int) $pdo->lastInsertId();
    });
}

/** Ventas EMITIDAS (no anuladas) de una caja, por medio de pago */
function totales_caja(PDO $pdo, int $idCaja): array
{
    return fila($pdo, "
        SELECT COUNT(v.id_venta) AS n,
               COALESCE(SUM(CASE WHEN pg.medio_pago = 'EFECTIVO'      THEN v.total END), 0) AS efectivo,
               COALESCE(SUM(CASE WHEN pg.medio_pago = 'TARJETA'       THEN v.total END), 0) AS tarjeta,
               COALESCE(SUM(CASE WHEN pg.medio_pago = 'YAPE_PLIN'     THEN v.total END), 0) AS yape_plin,
               COALESCE(SUM(CASE WHEN pg.medio_pago = 'TRANSFERENCIA' THEN v.total END), 0) AS transferencia
          FROM venta v JOIN pago pg ON pg.id_venta = v.id_venta
         WHERE v.id_caja = ? AND v.estado = 'EMITIDA'", [$idCaja]);
}

/**
 * Cierra la caja abierta del empleado.
 * Efectivo esperado = monto de apertura + ventas en EFECTIVO. Con diferencia, la observación es obligatoria.
 * (La aplicación no debe dejar cerrar sesión con la caja abierta.)
 */
function cerrar_caja(PDO $pdo, int $idEmpleado, float $efectivoContado, string $observacion = ''): array
{
    return transaccion($pdo, function () use ($pdo, $idEmpleado, $efectivoContado, $observacion) {
        exigir_empleado($pdo, $idEmpleado);
        exigir($efectivoContado >= 0 && $efectivoContado <= 10000000, 'Ingresa el efectivo contado (0 o más).');
        $contado = number_format($efectivoContado, 2, '.', '');

        $c = fila($pdo, "SELECT id_caja, monto_inicial FROM caja WHERE id_empleado = ? AND estado = 'ABIERTA' FOR UPDATE", [$idEmpleado]);
        exigir($c !== null, 'No tienes una caja abierta.');

        $t = totales_caja($pdo, (int) $c['id_caja']);
        $esperado = valor($pdo, 'SELECT CAST(? AS DECIMAL(12,2)) + CAST(? AS DECIMAL(12,2))', [$c['monto_inicial'], $t['efectivo']]);
        $dif = valor($pdo, 'SELECT CAST(? AS DECIMAL(12,2)) - CAST(? AS DECIMAL(12,2))', [$contado, $esperado]);
        $obs = mb_substr(trim($observacion), 0, 200);
        exigir(centimos($dif) === 0 || $obs !== '',
            'Hay una diferencia de S/ ' . $dif . ' entre lo esperado y lo contado. Escribe una observación para cerrar.');

        $pdo->prepare("UPDATE caja SET fecha_cierre = NOW(), num_ventas = ?, total_efectivo = ?, total_tarjeta = ?,
                              total_yape_plin = ?, total_transferencia = ?, efectivo_esperado = ?, efectivo_contado = ?,
                              diferencia = ?, observacion = ?, estado = 'CERRADA' WHERE id_caja = ?")
            ->execute([$t['n'], $t['efectivo'], $t['tarjeta'], $t['yape_plin'], $t['transferencia'],
                       $esperado, $contado, $dif, $obs === '' ? null : $obs, $c['id_caja']]);
        return ['id_caja' => (int) $c['id_caja'], 'esperado' => $esperado, 'contado' => $contado, 'diferencia' => $dif];
    });
}
