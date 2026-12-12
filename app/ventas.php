<?php
require_once __DIR__ . '/db.php';

const MEDIOS_PAGO = ['EFECTIVO', 'TARJETA', 'YAPE_PLIN', 'TRANSFERENCIA'];

/**
 * Registra una venta COMPLETA en una sola transacción (equivale a pkg_venta.crear + agregar_item + finalizar).
 *
 * @param array $items lista de ['id_producto'=>int, 'cantidad'=>número]
 * @return array ['id_venta','serie','numero','total','igv','subtotal','vuelto']
 *
 * Reglas (idénticas al original):
 *  - Cualquier empleado activo puede vender, pero SOLO con su caja abierta.
 *  - El cliente debe existir y estar activo (siempre identificado).
 *  - Producto activo; cantidad > 0; por UNIDAD solo enteros; sin repetir producto; stock suficiente.
 *  - Precios con IGV incluido (18 %): igv = total / 1.18 * 0.18 ; subtotal = total - igv.
 *  - Factura solo a clientes con RUC. Boleta a cualquiera.
 *  - EFECTIVO: monto recibido >= total, vuelto = recibido - total. Otros medios: se cobra el total exacto.
 *  - Cada producto vendido descuenta stock y deja un movimiento SALIDA_VENTA.
 *  - Correlativo del comprobante: se bloquea la fila de serie_comprobante hasta el COMMIT (sin números repetidos).
 * Los productos se bloquean en orden de id_producto para evitar bloqueos cruzados entre ventas simultáneas.
 */
function registrar_venta(PDO $pdo, int $idEmpleado, int $idCliente, string $tipoComprobante,
                         string $medioPago, ?float $montoRecibido, array $items): array
{
    return transaccion($pdo, function () use ($pdo, $idEmpleado, $idCliente, $tipoComprobante, $medioPago, $montoRecibido, $items) {
        exigir_empleado($pdo, $idEmpleado);

        $tipo  = strtoupper(trim($tipoComprobante));
        $medio = strtoupper(trim($medioPago));
        exigir($items !== [], 'La venta no tiene productos.');
        exigir(in_array($tipo, ['BOLETA', 'FACTURA'], true), 'Tipo de comprobante inválido: use BOLETA o FACTURA.');
        exigir(in_array($medio, MEDIOS_PAGO, true), 'Medio de pago inválido.');

        // 1) Caja abierta del empleado (sin caja no se vende)
        $idCaja = valor($pdo, "SELECT id_caja FROM caja WHERE id_empleado = ? AND estado = 'ABIERTA'", [$idEmpleado]);
        exigir($idCaja !== null, 'Para vender debes tener tu caja abierta. Ábrela en "Mi caja".');

        // 2) Cliente activo
        $cliente = fila($pdo, "SELECT tipo_documento FROM cliente WHERE id_cliente = ? AND estado = 'A'", [$idCliente]);
        exigir($cliente !== null, 'El cliente no existe o está inactivo.');
        exigir($tipo !== 'FACTURA' || $cliente['tipo_documento'] === 'RUC',
            'La factura solo se emite a clientes con RUC. Use boleta para este cliente.');

        // 3) Cabecera con totales en 0 (se completan al final)
        $pdo->prepare('INSERT INTO venta (id_cliente, id_empleado, id_caja) VALUES (?,?,?)')
            ->execute([$idCliente, $idEmpleado, $idCaja]);
        $idVenta = (int) $pdo->lastInsertId();

        // 4) Productos: validar, guardar detalle y descontar stock
        usort($items, fn($a, $b) => (int) $a['id_producto'] <=> (int) $b['id_producto']);
        $vistos = [];
        $total = '0.00';
        foreach ($items as $it) {
            $idP = (int) $it['id_producto'];
            $p = fila($pdo, 'SELECT nombre, unidad_medida, precio_venta, stock_actual, estado FROM producto WHERE id_producto = ? FOR UPDATE', [$idP]);
            exigir($p !== null, 'El producto no existe.');
            exigir($p['estado'] === 'A', 'El producto "' . $p['nombre'] . '" está inactivo.');

            $cant = cantidad_texto($it['cantidad']);
            exigir(milesimas($cant) > 0, 'La cantidad debe ser mayor a 0.');
            exigir($p['unidad_medida'] !== 'UND' || milesimas($cant) % 1000 === 0,
                'El producto "' . $p['nombre'] . '" se vende por unidad: la cantidad debe ser entera.');
            exigir(!isset($vistos[$idP]), 'El producto "' . $p['nombre'] . '" ya está en la venta.');
            $vistos[$idP] = true;
            exigir(milesimas($p['stock_actual']) >= milesimas($cant),
                'Stock insuficiente de "' . $p['nombre'] . '": disponible ' . rtrim(rtrim($p['stock_actual'], '0'), '.') . '.');

            $nuevo = valor($pdo, 'SELECT CAST(? AS DECIMAL(12,3)) - CAST(? AS DECIMAL(12,3))', [$p['stock_actual'], $cant]);
            // Importe de la línea en DECIMAL exacto (no en float)
            $importe = valor($pdo, 'SELECT ROUND(CAST(? AS DECIMAL(10,3)) * CAST(? AS DECIMAL(10,2)), 2)', [$cant, $p['precio_venta']]);

            $pdo->prepare('INSERT INTO detalle_venta (id_venta, id_producto, cantidad, precio_unitario, subtotal) VALUES (?,?,?,?,?)')
                ->execute([$idVenta, $idP, $cant, $p['precio_venta'], $importe]);
            $pdo->prepare('UPDATE producto SET stock_actual = ? WHERE id_producto = ?')->execute([$nuevo, $idP]);
            $pdo->prepare("INSERT INTO movimiento_stock (id_producto, tipo, cantidad, stock_resultante, id_venta, id_empleado, observacion)
                           VALUES (?, 'SALIDA_VENTA', -?, ?, ?, ?, ?)")
                ->execute([$idP, $cant, $nuevo, $idVenta, $idEmpleado, 'Venta #' . $idVenta]);
            $total = valor($pdo, 'SELECT CAST(? AS DECIMAL(12,2)) + CAST(? AS DECIMAL(12,2))', [$total, $importe]);
        }

        // 5) Totales con IGV incluido
        $igv = valor($pdo, 'SELECT ROUND(CAST(? AS DECIMAL(12,2)) / 1.18 * 0.18, 2)', [$total]);
        $subtotal = valor($pdo, 'SELECT CAST(? AS DECIMAL(12,2)) - CAST(? AS DECIMAL(12,2))', [$total, $igv]);

        // 6) Pago
        if ($medio === 'EFECTIVO') {
            exigir($montoRecibido !== null && centimos($montoRecibido) >= centimos($total),
                'El monto recibido (S/ ' . number_format((float) $montoRecibido, 2, '.', '') . ') es menor al total (S/ ' . $total . ').');
            $recibido = number_format($montoRecibido, 2, '.', '');
            $vuelto = valor($pdo, 'SELECT CAST(? AS DECIMAL(12,2)) - CAST(? AS DECIMAL(12,2))', [$recibido, $total]);
        } else {
            $recibido = $total;
            $vuelto = '0.00';
        }
        $pdo->prepare('INSERT INTO pago (id_venta, medio_pago, monto_recibido, vuelto) VALUES (?,?,?,?)')
            ->execute([$idVenta, $medio, $recibido, $vuelto]);

        // 7) Comprobante: el UPDATE bloquea la serie hasta el COMMIT
        $upd = $pdo->prepare('UPDATE serie_comprobante SET ultimo_numero = ultimo_numero + 1 WHERE tipo = ?');
        $upd->execute([$tipo]);
        exigir($upd->rowCount() > 0, 'No hay una serie configurada para ' . $tipo . '.');
        $s = fila($pdo, 'SELECT serie, ultimo_numero FROM serie_comprobante WHERE tipo = ?', [$tipo]);
        $pdo->prepare('INSERT INTO comprobante (id_venta, tipo, serie, numero) VALUES (?,?,?,?)')
            ->execute([$idVenta, $tipo, $s['serie'], $s['ultimo_numero']]);

        $pdo->prepare('UPDATE venta SET subtotal = ?, igv = ?, total = ? WHERE id_venta = ?')
            ->execute([$subtotal, $igv, $total, $idVenta]);

        return ['id_venta' => $idVenta, 'serie' => $s['serie'], 'numero' => (int) $s['ultimo_numero'],
                'total' => $total, 'igv' => $igv, 'subtotal' => $subtotal, 'vuelto' => $vuelto];
    });
}

/**
 * Anula una venta (solo ADMIN): devuelve el stock y marca venta, pago y comprobante como ANULADOS.
 * Motivo obligatorio (máx. 200). Una venta anulada no se puede volver a anular.
 */
function anular_venta(PDO $pdo, int $idAdmin, int $idVenta, string $motivo): void
{
    transaccion($pdo, function () use ($pdo, $idAdmin, $idVenta, $motivo) {
        exigir_admin($pdo, $idAdmin);
        $motivo = trim($motivo);
        exigir($motivo !== '' && mb_strlen($motivo) <= 200, 'El motivo de anulación es obligatorio (máximo 200 caracteres).');

        $v = fila($pdo, 'SELECT estado FROM venta WHERE id_venta = ? FOR UPDATE', [$idVenta]);
        exigir($v !== null, 'La venta no existe.');
        exigir($v['estado'] !== 'ANULADA', 'La venta ya está anulada.');

        $det = $pdo->prepare('SELECT id_producto, cantidad FROM detalle_venta WHERE id_venta = ? ORDER BY id_producto');
        $det->execute([$idVenta]);
        foreach ($det->fetchAll() as $d) {
            $stock = valor($pdo, 'SELECT stock_actual FROM producto WHERE id_producto = ? FOR UPDATE', [$d['id_producto']]);
            $nuevo = valor($pdo, 'SELECT CAST(? AS DECIMAL(12,3)) + CAST(? AS DECIMAL(12,3))', [$stock, $d['cantidad']]);
            $pdo->prepare('UPDATE producto SET stock_actual = ? WHERE id_producto = ?')->execute([$nuevo, $d['id_producto']]);
            $pdo->prepare("INSERT INTO movimiento_stock (id_producto, tipo, cantidad, stock_resultante, id_venta, id_empleado, observacion)
                           VALUES (?, 'ANULACION', ?, ?, ?, ?, ?)")
                ->execute([$d['id_producto'], $d['cantidad'], $nuevo, $idVenta, $idAdmin, 'Anulación de venta #' . $idVenta]);
        }
        $pdo->prepare("UPDATE venta SET estado = 'ANULADA', fecha_anulacion = NOW(), id_empleado_anula = ?, motivo_anulacion = ? WHERE id_venta = ?")
            ->execute([$idAdmin, $motivo, $idVenta]);
        $pdo->prepare("UPDATE comprobante SET estado = 'ANULADO' WHERE id_venta = ?")->execute([$idVenta]);
        $pdo->prepare("UPDATE pago SET estado = 'ANULADO' WHERE id_venta = ?")->execute([$idVenta]);
    });
}
