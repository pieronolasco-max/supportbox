<?php
/**
 * Reglas de categorías y productos (references/03 y 04). La skill no traía este archivo:
 * se escribió con el mismo patrón que assets/php (funciones que reciben PDO, validan el rol
 * dentro y lanzan ReglaNegocio con mensajes en español).
 *
 * Reglas del original:
 *  - Solo ADMIN crea/edita/activa/desactiva.
 *  - Nombre de categoría único. No se desactiva una categoría con productos activos.
 *  - Producto: código único, precio > 0 (con IGV), unidad UND/KG, se crea con stock 0
 *    (el stock solo sube con registrar_ingreso() de stock.php). Baja = desactivar, nunca borrar.
 * FUNCIONALIDAD NUEVA (pedida para supportBox): marca opcional del producto e ícono/color de categoría.
 * Decisiones nuevas (no estaban en el original, se declaran):
 *  - Código: 1–30 caracteres sin espacios (letras, números, punto, guion, guion bajo), apto para lector de barras.
 *  - No se puede pasar un producto a UND si su stock actual tiene decimales (lo exige el CHECK de la BD).
 *  - No se activa un producto cuya categoría está inactiva.
 */
require_once __DIR__ . '/db.php';

/* ---------------- Categorías ---------------- */

/** FUNCIONALIDAD NUEVA: íconos permitidos para una categoría (nombre interno => descripción) */
function iconos_categoria(): array
{
    return ['caja' => 'General', 'canasta' => 'Abarrotes', 'botella' => 'Bebidas', 'leche' => 'Lácteos', 'limpieza' => 'Limpieza',
            'herramienta' => 'Ferretería', 'lapiz' => 'Librería', 'galleta' => 'Snacks y dulces', 'manzana' => 'Frutas y verduras',
            'pan' => 'Panadería', 'cuidado' => 'Cuidado personal', 'congelado' => 'Congelados'];
}

/** FUNCIONALIDAD NUEVA: paleta de colores de categoría (todos con buen contraste sobre blanco) */
function colores_categoria(): array
{
    return ['#0f766e' => 'Verde azulado', '#1d4ed8' => 'Azul', '#0369a1' => 'Celeste', '#7c3aed' => 'Violeta', '#be185d' => 'Rosa',
            '#b91c1c' => 'Rojo', '#c2410c' => 'Naranja', '#b45309' => 'Ámbar', '#15803d' => 'Verde', '#475569' => 'Gris'];
}

function guardar_categoria(PDO $pdo, int $idAdmin, ?int $idCategoria, string $nombre, string $icono = 'caja', string $color = '#0f766e'): int
{
    exigir_admin($pdo, $idAdmin);
    $nombre = preg_replace('/\s+/u', ' ', trim($nombre));
    exigir(mb_strlen($nombre) >= 2 && mb_strlen($nombre) <= 60, 'El nombre de la categoría debe tener entre 2 y 60 caracteres.');
    exigir(isset(iconos_categoria()[$icono]), 'Elige un ícono de la lista.');
    exigir(isset(colores_categoria()[strtolower($color)]), 'Elige un color de la paleta.');
    $color = strtolower($color);
    $existe = fila($pdo, 'SELECT id_categoria FROM categoria WHERE nombre = ? AND id_categoria <> ?', [$nombre, (int) $idCategoria]);
    exigir($existe === null, "Ya existe una categoría llamada \"$nombre\".");
    if ($idCategoria === null) {
        $pdo->prepare('INSERT INTO categoria (nombre, icono, color) VALUES (?,?,?)')->execute([$nombre, $icono, $color]);
        return (int) $pdo->lastInsertId();
    }
    exigir(fila($pdo, 'SELECT 1 FROM categoria WHERE id_categoria = ?', [$idCategoria]) !== null, 'La categoría no existe.');
    $pdo->prepare('UPDATE categoria SET nombre = ?, icono = ?, color = ? WHERE id_categoria = ?')->execute([$nombre, $icono, $color, $idCategoria]);
    return $idCategoria;
}

/** FUNCIONALIDAD NUEVA: marcas ya registradas (para sugerirlas al escribir) */
function marcas_registradas(PDO $pdo): array
{
    return $pdo->query('SELECT DISTINCT marca FROM producto WHERE marca IS NOT NULL ORDER BY marca')->fetchAll(PDO::FETCH_COLUMN);
}

function cambiar_estado_categoria(PDO $pdo, int $idAdmin, int $idCategoria, string $estado): void
{
    exigir_admin($pdo, $idAdmin);
    exigir(in_array($estado, ['A', 'I'], true), 'Estado no válido.');
    $c = fila($pdo, 'SELECT nombre FROM categoria WHERE id_categoria = ?', [$idCategoria]);
    exigir($c !== null, 'La categoría no existe.');
    if ($estado === 'I') {
        $activos = (int) valor($pdo, "SELECT COUNT(*) FROM producto WHERE id_categoria = ? AND estado = 'A'", [$idCategoria]);
        exigir($activos === 0, "No se puede desactivar \"{$c['nombre']}\": tiene $activos producto(s) activo(s). Desactívalos o cámbialos de categoría primero.");
    }
    $pdo->prepare('UPDATE categoria SET estado = ? WHERE id_categoria = ?')->execute([$estado, $idCategoria]);
}

/* ---------------- Productos ---------------- */

/**
 * Crea (idProducto null) o edita un producto. $d: codigo, nombre, id_categoria, unidad_medida, precio_venta, stock_minimo.
 * El stock NO se toca aquí.
 */
function guardar_producto(PDO $pdo, int $idAdmin, ?int $idProducto, array $d): int
{
    exigir_admin($pdo, $idAdmin);
    $codigo = trim((string) ($d['codigo'] ?? ''));
    $nombre = preg_replace('/\s+/u', ' ', trim((string) ($d['nombre'] ?? '')));
    $marca  = preg_replace('/\s+/u', ' ', trim((string) ($d['marca'] ?? '')));
    $idCat  = (int) ($d['id_categoria'] ?? 0);
    $unidad = (string) ($d['unidad_medida'] ?? '');
    $precio = str_replace(',', '.', trim((string) ($d['precio_venta'] ?? '')));
    $minimo = str_replace(',', '.', trim((string) ($d['stock_minimo'] ?? '0')));
    if ($minimo === '') {
        $minimo = '0';
    }

    exigir(preg_match('/^[A-Za-z0-9._-]{1,30}$/', $codigo) === 1, 'Código: de 1 a 30 caracteres, sin espacios (letras, números, punto o guion).');
    exigir(mb_strlen($nombre) >= 2 && mb_strlen($nombre) <= 120, 'El nombre del producto debe tener entre 2 y 120 caracteres.');
    exigir(mb_strlen($marca) <= 60, 'La marca admite como máximo 60 caracteres.');
    // Si la marca ya existe con otra escritura ("primor" / "PRIMOR"), se usa la registrada: así no se duplican marcas
    if ($marca !== '') {
        $marca = (string) (valor($pdo, 'SELECT marca FROM producto WHERE marca = ? LIMIT 1', [$marca]) ?? $marca);
    }
    $marca = $marca === '' ? null : $marca;
    exigir(in_array($unidad, ['UND', 'KG'], true), 'Elige la unidad de medida: UND (por unidad) o KG (por peso).');
    exigir(preg_match('/^\d{1,8}(\.\d{1,2})?$/', $precio) === 1 && centimos($precio) > 0, 'El precio debe ser mayor a 0 y tener como máximo 2 decimales.');
    exigir(preg_match('/^\d{1,9}(\.\d{1,3})?$/', $minimo) === 1, 'El stock mínimo debe ser 0 o más (hasta 3 decimales).');
    exigir($unidad !== 'UND' || milesimas($minimo) % 1000 === 0, 'Para productos por unidad, el stock mínimo debe ser un número entero.');

    $cat = fila($pdo, 'SELECT estado FROM categoria WHERE id_categoria = ?', [$idCat]);
    exigir($cat !== null, 'Elige una categoría.');
    $otro = fila($pdo, 'SELECT nombre FROM producto WHERE codigo = ? AND id_producto <> ?', [$codigo, (int) $idProducto]);
    exigir($otro === null, "El código \"$codigo\" ya lo usa el producto \"" . ($otro['nombre'] ?? '') . '".');

    if ($idProducto === null) {
        exigir($cat['estado'] === 'A', 'La categoría elegida está inactiva.');
        $pdo->prepare('INSERT INTO producto (codigo, nombre, marca, id_categoria, unidad_medida, precio_venta, stock_minimo) VALUES (?,?,?,?,?,?,?)')
            ->execute([$codigo, $nombre, $marca, $idCat, $unidad, $precio, cantidad_texto($minimo)]);
        return (int) $pdo->lastInsertId();
    }

    $p = fila($pdo, 'SELECT id_categoria, unidad_medida, stock_actual FROM producto WHERE id_producto = ?', [$idProducto]);
    exigir($p !== null, 'El producto no existe.');
    exigir($cat['estado'] === 'A' || (int) $p['id_categoria'] === $idCat, 'La categoría elegida está inactiva.');
    exigir($unidad !== 'UND' || milesimas($p['stock_actual']) % 1000 === 0,
        'No se puede cambiar a UND: el stock actual (' . rtrim(rtrim($p['stock_actual'], '0'), '.') . ') tiene decimales.');
    $pdo->prepare('UPDATE producto SET codigo = ?, nombre = ?, marca = ?, id_categoria = ?, unidad_medida = ?, precio_venta = ?, stock_minimo = ? WHERE id_producto = ?')
        ->execute([$codigo, $nombre, $marca, $idCat, $unidad, $precio, cantidad_texto($minimo), $idProducto]);
    return $idProducto;
}

function cambiar_estado_producto(PDO $pdo, int $idAdmin, int $idProducto, string $estado): void
{
    exigir_admin($pdo, $idAdmin);
    exigir(in_array($estado, ['A', 'I'], true), 'Estado no válido.');
    $p = fila($pdo, 'SELECT p.nombre, c.estado AS estado_cat, c.nombre AS categoria
                       FROM producto p JOIN categoria c ON c.id_categoria = p.id_categoria WHERE p.id_producto = ?', [$idProducto]);
    exigir($p !== null, 'El producto no existe.');
    if ($estado === 'A') {
        exigir($p['estado_cat'] === 'A', "No se puede activar: su categoría \"{$p['categoria']}\" está inactiva.");
    }
    $pdo->prepare('UPDATE producto SET estado = ? WHERE id_producto = ?')->execute([$estado, $idProducto]);
}

/** Movimientos de stock (kárdex) de un producto, más recientes primero */
function movimientos_producto(PDO $pdo, int $idProducto, int $limite = 100): array
{
    $st = $pdo->prepare("SELECT m.fecha_mov, m.tipo, m.cantidad, m.stock_resultante, m.observacion, m.id_venta,
                                e.usuario, CONCAT(cp.serie, '-', LPAD(cp.numero, 8, '0')) AS comprobante
                           FROM movimiento_stock m
                           JOIN empleado e ON e.id_empleado = m.id_empleado
                      LEFT JOIN comprobante cp ON cp.id_venta = m.id_venta
                          WHERE m.id_producto = ?
                       ORDER BY m.id_movimiento DESC LIMIT " . max(1, min(500, $limite)));
    $st->execute([$idProducto]);
    return $st->fetchAll();
}
