<?php
/**
 * Datos completos de una venta para mostrar o imprimir su comprobante (ticket de 80 mm).
 * Lo usan api_vender.php (al cobrar) y venta_ver.php (ver y reimprimir). Solo lectura.
 * Permisos: el vendedor solo puede ver sus propias ventas; el ADMIN, todas.
 */
require_once __DIR__ . '/db.php';

function datos_comprobante(PDO $pdo, int $idVenta, array $usuario): ?array
{
    $v = fila($pdo, "SELECT v.*, c.tipo, c.serie, c.numero, c.fecha_emision,
                            cl.tipo_documento, cl.numero_documento, cl.nombre_razon_social, cl.direccion,
                            CONCAT(e.nombres, ' ', e.apellidos) AS cajero,
                            pg.medio_pago, pg.monto_recibido, pg.vuelto,
                            CONCAT(ea.nombres, ' ', ea.apellidos) AS anulado_por
                       FROM venta v
                       JOIN comprobante c ON c.id_venta = v.id_venta
                       JOIN cliente cl ON cl.id_cliente = v.id_cliente
                       JOIN empleado e ON e.id_empleado = v.id_empleado
                       LEFT JOIN pago pg ON pg.id_venta = v.id_venta
                       LEFT JOIN empleado ea ON ea.id_empleado = v.id_empleado_anula
                      WHERE v.id_venta = ?", [$idVenta]);
    if ($v === null || ($usuario['rol'] !== 'ADMIN' && (int) $v['id_empleado'] !== (int) $usuario['id_empleado'])) {
        return null;
    }
    $st = $pdo->prepare('SELECT d.cantidad, d.precio_unitario, d.subtotal, p.codigo, p.nombre, p.marca, p.unidad_medida
                           FROM detalle_venta d JOIN producto p ON p.id_producto = d.id_producto
                          WHERE d.id_venta = ? ORDER BY d.id_detalle');
    $st->execute([$idVenta]);
    $v['items'] = $st->fetchAll();
    $v['numero_texto'] = $v['serie'] . '-' . str_pad((string) $v['numero'], 8, '0', STR_PAD_LEFT);
    return $v;
}
