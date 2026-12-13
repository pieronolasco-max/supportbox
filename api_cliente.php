<?php
/**
 * POST (formulario del modal de cliente) -> guardar_cliente(). Lo usa Nueva venta para registrar un cliente
 * sin salir de la venta. Responde {ok:true, cliente:{...}} o {ok:false, mensaje}.
 */
require_once __DIR__ . '/includes/api.php';
require_once __DIR__ . '/app/personas.php';

$u = api_usuario();
api_exigir_post();

api_ejecutar(function () use ($u) {
    $pdo = db();
    $id = guardar_cliente($pdo, (int) $u['id_empleado'], null, $_POST);
    $c = fila($pdo, 'SELECT id_cliente, tipo_documento, numero_documento, nombre_razon_social, telefono, direccion, estado FROM cliente WHERE id_cliente = ?', [$id]);
    $c['id_cliente'] = (int) $c['id_cliente'];
    return ['cliente' => $c];
});
