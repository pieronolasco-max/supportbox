<?php
/** JSON con los movimientos de stock de un producto (solo ADMIN). Lo usa el modal "Kárdex" de productos.php */
require_once __DIR__ . '/includes/funciones.php';
require_once __DIR__ . '/app/catalogo.php';

header('Content-Type: application/json; charset=utf-8');
$u = usuario_actual();
if ($u === null) {
    http_response_code(401);
    exit(json_encode(['ok' => false, 'mensaje' => 'Tu sesión terminó. Vuelve a iniciar sesión.']));
}
if ($u['rol'] !== 'ADMIN') {
    http_response_code(403);
    exit(json_encode(['ok' => false, 'mensaje' => 'Solo el administrador puede ver los movimientos de stock.']));
}
try {
    $pdo = db();
    $id = (int) ($_GET['id'] ?? 0);
    $p = fila($pdo, 'SELECT id_producto, codigo, nombre, unidad_medida, stock_actual FROM producto WHERE id_producto = ?', [$id]);
    if ($p === null) {
        exit(json_encode(['ok' => false, 'mensaje' => 'El producto no existe.']));
    }
    echo json_encode(['ok' => true, 'producto' => $p, 'movimientos' => movimientos_producto($pdo, $id)], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log((string) $e);
    http_response_code(500);
    echo json_encode(['ok' => false, 'mensaje' => 'Ocurrió un error inesperado.']);
}
