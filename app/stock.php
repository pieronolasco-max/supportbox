<?php
require_once __DIR__ . '/db.php';

/**
 * Ingreso de stock (solo ADMIN). Los productos nacen con stock 0: el stock solo sube por aquí
 * y baja por ventas; cada cambio deja una fila en movimiento_stock.
 */
function registrar_ingreso(PDO $pdo, int $idAdmin, int $idProducto, $cantidad, string $observacion = ''): void
{
    transaccion($pdo, function () use ($pdo, $idAdmin, $idProducto, $cantidad, $observacion) {
        exigir_admin($pdo, $idAdmin);
        $p = fila($pdo, 'SELECT unidad_medida, stock_actual, estado FROM producto WHERE id_producto = ? FOR UPDATE', [$idProducto]);
        exigir($p !== null, 'El producto no existe.');
        exigir($p['estado'] === 'A', 'El producto está inactivo.');
        $cant = cantidad_texto($cantidad);
        exigir(milesimas($cant) > 0, 'La cantidad debe ser mayor a 0.');
        exigir($p['unidad_medida'] !== 'UND' || milesimas($cant) % 1000 === 0,
            'Los productos por unidad solo admiten cantidades enteras.');
        $nuevo = valor($pdo, 'SELECT CAST(? AS DECIMAL(12,3)) + CAST(? AS DECIMAL(12,3))', [$p['stock_actual'], $cant]);
        $pdo->prepare('UPDATE producto SET stock_actual = ? WHERE id_producto = ?')->execute([$nuevo, $idProducto]);
        $obs = mb_substr(trim($observacion) ?: 'Ingreso manual', 0, 200);
        $pdo->prepare("INSERT INTO movimiento_stock (id_producto, tipo, cantidad, stock_resultante, id_empleado, observacion)
                       VALUES (?, 'INGRESO', ?, ?, ?, ?)")
            ->execute([$idProducto, $cant, $nuevo, $idAdmin, $obs]);
    });
}
