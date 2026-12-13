<?php
/**
 * POST JSON {id_cliente, tipo, medio, recibido, items:[{id_producto, cantidad}]} -> registrar_venta() (references/05).
 * Responde {ok:true, id_venta, numero, total, vuelto, ticket} o {ok:false, mensaje}. Todo se recalcula en el servidor:
 * los precios, totales e IGV que muestra el navegador son solo informativos.
 */
require_once __DIR__ . '/includes/api.php';
require_once __DIR__ . '/app/ventas.php';
require_once __DIR__ . '/app/comprobante.php';
require_once __DIR__ . '/includes/ticket.php';

$u = api_usuario();
api_exigir_post();
$d = api_entrada_json();

api_ejecutar(function () use ($u, $d) {
    $pdo = db();
    $items = $d['items'] ?? null;
    exigir(is_array($items) && $items !== [], 'El carrito está vacío: agrega al menos un producto.');
    exigir(count($items) <= 200, 'Demasiados productos en una sola venta (máximo 200 líneas).');
    $limpios = [];
    foreach ($items as $it) {
        $cant = str_replace(',', '.', trim((string) ($it['cantidad'] ?? '')));
        exigir(is_array($it) && (int) ($it['id_producto'] ?? 0) > 0 && preg_match('/^\d{1,7}(\.\d{1,3})?$/', $cant) === 1,
            'Hay una cantidad no válida en el carrito: usa números con hasta 3 decimales.');
        $limpios[] = ['id_producto' => (int) $it['id_producto'], 'cantidad' => $cant];
    }
    $idCliente = (int) ($d['id_cliente'] ?? 0);
    exigir($idCliente > 0, 'Elige el cliente de la venta.');
    $medio = (string) ($d['medio'] ?? '');
    $recibido = null;
    if ($medio === 'EFECTIVO') {
        $r = str_replace(',', '.', trim((string) ($d['recibido'] ?? '')));
        exigir(preg_match('/^\d{1,8}(\.\d{1,2})?$/', $r) === 1, 'Escribe cuánto te pagó el cliente (monto recibido).');
        $recibido = (float) $r;
    }

    $res = registrar_venta($pdo, (int) $u['id_empleado'], $idCliente, (string) ($d['tipo'] ?? ''), $medio, $recibido, $limpios);
    $v = datos_comprobante($pdo, $res['id_venta'], $u);
    return ['id_venta' => $res['id_venta'], 'numero' => $v['numero_texto'], 'total' => $res['total'], 'vuelto' => $res['vuelto'],
            'medio' => $medio, 'ticket' => ticket_html($v)];
});
