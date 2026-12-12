-- =====================================================================
-- supportBox · Migración 001b (OPCIONAL, solo para bases que cargaron el datos_demo.sql antiguo)
-- Pone marcas peruanas a los 10 productos de ejemplo y agrega las demás marcas del nuevo datos_demo.sql.
-- Solo toca productos cuyo código Y nombre siguen siendo los de la demo; productos propios no se modifican.
-- Requiere haber ejecutado antes migracion_001_marca_fotos.sql. Se puede ejecutar más de una vez.
-- =====================================================================

UPDATE producto SET marca = 'Primor',         precio_venta = 11.50 WHERE codigo = 'P003' AND nombre = 'Aceite vegetal 1 L'    AND marca IS NULL;
UPDATE producto SET marca = 'San Luis',       nombre = 'Agua sin gas 625 ml', precio_venta = 1.50 WHERE codigo = 'P004' AND nombre = 'Agua mineral 625 ml' AND marca IS NULL;
UPDATE producto SET marca = 'Inca Kola',      precio_venta = 7.50  WHERE codigo = 'P005' AND nombre = 'Gaseosa 1.5 L'         AND marca IS NULL;
UPDATE producto SET marca = 'Bolívar',        precio_venta = 7.90  WHERE codigo = 'P006' AND nombre = 'Detergente 500 g'      AND marca IS NULL;
UPDATE producto SET marca = 'Sapolio',        precio_venta = 3.90  WHERE codigo = 'P007' AND nombre = 'Lejía 1 L'             AND marca IS NULL;
UPDATE producto SET marca = 'Justus',         precio_venta = 5.50  WHERE codigo = 'P009' AND nombre = 'Cuaderno A4 100 hojas' AND marca IS NULL;
UPDATE producto SET marca = 'Faber-Castell',  precio_venta = 1.00  WHERE codigo = 'P010' AND nombre = 'Lapicero azul'         AND marca IS NULL;

INSERT IGNORE INTO categoria (nombre, icono, color) VALUES ('Lácteos', 'leche', '#0f766e');

-- Nuevas marcas (mismos datos que sql/datos_demo.sql). INSERT IGNORE: si el código ya existe, no se toca.
INSERT IGNORE INTO producto (codigo, nombre, marca, id_categoria, unidad_medida, precio_venta, stock_minimo)
SELECT d.codigo, d.nombre, d.marca, c.id_categoria, d.unidad, d.precio, d.minimo
  FROM (SELECT 'P011' codigo, 'Aceite vegetal 1 L' nombre, 'Cocinero' marca, 'Abarrotes' cat, 'UND' unidad, 10.20 precio, 6 minimo
        UNION ALL SELECT 'P012', 'Aceite vegetal 1 L',   'Cil',          'Abarrotes', 'UND',  9.80, 6
        UNION ALL SELECT 'P013', 'Fideo spaghetti 500 g','Don Vittorio', 'Abarrotes', 'UND',  4.50, 10
        UNION ALL SELECT 'P014', 'Agua sin gas 625 ml',  'Cielo',        'Bebidas',   'UND',  1.20, 24
        UNION ALL SELECT 'P015', 'Gaseosa 1.5 L',        'Kola Real',    'Bebidas',   'UND',  5.00, 12
        UNION ALL SELECT 'P016', 'Detergente 500 g',     'Opal',         'Limpieza',  'UND',  6.50, 6
        UNION ALL SELECT 'P017', 'Jabón de lavar 230 g', 'Bolívar',      'Limpieza',  'UND',  3.20, 10
        UNION ALL SELECT 'P018', 'Leche evaporada 400 g','Gloria',       'Lácteos',   'UND',  4.30, 24
        UNION ALL SELECT 'P019', 'Yogurt fresa 1 L',     'Gloria',       'Lácteos',   'UND',  7.90, 6) d
  JOIN categoria c ON c.nombre = d.cat;

-- Stock inicial de los productos nuevos (como en la demo, con su movimiento INGRESO)
SET @admin := (SELECT MIN(id_empleado) FROM empleado WHERE rol = 'ADMIN');
UPDATE producto SET stock_actual = 30
 WHERE codigo IN ('P011','P012','P013','P014','P015','P016','P017','P018','P019') AND stock_actual = 0
   AND NOT EXISTS (SELECT 1 FROM movimiento_stock m WHERE m.id_producto = producto.id_producto);
INSERT INTO movimiento_stock (id_producto, tipo, cantidad, stock_resultante, id_empleado, observacion)
SELECT p.id_producto, 'INGRESO', p.stock_actual, p.stock_actual, @admin, 'Stock inicial'
  FROM producto p
 WHERE p.codigo IN ('P011','P012','P013','P014','P015','P016','P017','P018','P019') AND p.stock_actual > 0
   AND NOT EXISTS (SELECT 1 FROM movimiento_stock m WHERE m.id_producto = p.id_producto);
