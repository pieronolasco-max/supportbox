-- supportBox · DATOS DE EJEMPLO PARA INFINITYFREE (opcional). Igual que sql/datos_demo.sql, sin "USE".
-- Ejecutar después de 01_esquema.sql y de crear el administrador (sql/crear_admin.sql).

-- =====================================================================
-- Datos de ejemplo para PROBAR supportBox (NO son los datos reales del original).
-- Ejecutar DESPUÉS de schema_mysql.sql y de crear el administrador (sql/crear_admin.sql, o php app/crear_admin.php ...).
-- No crea usuarios con contraseña conocida: los vendedores se crean desde la pantalla Empleados.
-- supportBox (funcionalidad nueva): marcas peruanas reales y precios referenciales de bodega
-- (cada marca es un producto distinto, con su propio código, precio y stock), e íconos/colores de categoría.
-- Las fotos no se incluyen: se suben desde Productos (sin foto se muestra la ilustración de la categoría).
-- =====================================================================

INSERT INTO categoria (nombre, icono, color) VALUES
 ('Abarrotes',  'canasta',     '#b45309'),
 ('Bebidas',    'botella',     '#1d4ed8'),
 ('Limpieza',   'limpieza',    '#0369a1'),
 ('Ferretería', 'herramienta', '#475569'),
 ('Librería',   'lapiz',       '#7c3aed'),
 ('Lácteos',    'leche',       '#0f766e');

-- Los productos nacen con stock 0 (regla del sistema); el stock entra como INGRESO más abajo.
INSERT INTO producto (codigo, nombre, marca, id_categoria, unidad_medida, precio_venta, stock_minimo) VALUES
 ('P001', 'Arroz extra (granel)',   NULL,            1, 'KG',   4.20, 10),
 ('P002', 'Azúcar rubia (granel)',  NULL,            1, 'KG',   3.80, 10),
 ('P003', 'Aceite vegetal 1 L',     'Primor',        1, 'UND', 11.50,  6),
 ('P011', 'Aceite vegetal 1 L',     'Cocinero',      1, 'UND', 10.20,  6),
 ('P012', 'Aceite vegetal 1 L',     'Cil',           1, 'UND',  9.80,  6),
 ('P013', 'Fideo spaghetti 500 g',  'Don Vittorio',  1, 'UND',  4.50, 10),
 ('P004', 'Agua sin gas 625 ml',    'San Luis',      2, 'UND',  1.50, 24),
 ('P014', 'Agua sin gas 625 ml',    'Cielo',         2, 'UND',  1.20, 24),
 ('P005', 'Gaseosa 1.5 L',          'Inca Kola',     2, 'UND',  7.50, 12),
 ('P015', 'Gaseosa 1.5 L',          'Kola Real',     2, 'UND',  5.00, 12),
 ('P006', 'Detergente 500 g',       'Bolívar',       3, 'UND',  7.90,  6),
 ('P016', 'Detergente 500 g',       'Opal',          3, 'UND',  6.50,  6),
 ('P017', 'Jabón de lavar 230 g',   'Bolívar',       3, 'UND',  3.20, 10),
 ('P007', 'Lejía 1 L',              'Sapolio',       3, 'UND',  3.90,  6),
 ('P008', 'Clavos 2" (granel)',     NULL,            4, 'KG',   8.00,  3),
 ('P009', 'Cuaderno A4 100 hojas',  'Justus',        5, 'UND',  5.50, 10),
 ('P010', 'Lapicero azul',          'Faber-Castell', 5, 'UND',  1.00, 20),
 ('P018', 'Leche evaporada 400 g',  'Gloria',        6, 'UND',  4.30, 24),
 ('P019', 'Yogurt fresa 1 L',       'Gloria',        6, 'UND',  7.90,  6);

INSERT INTO cliente (tipo_documento, numero_documento, nombre_razon_social, telefono) VALUES
 ('DNI', '45871236',    'Juan Pérez Ramos',           '987654321'),
 ('DNI', '70123456',    'María Torres Quispe',        NULL),
 ('RUC', '20512345678', 'Distribuidora Andina S.A.C.', '014567890'),
 ('CE',  '001234567',   'Carlos Gómez (extranjero)',  NULL);

-- Stock inicial: ingreso con su movimiento (el stock siempre sube por movimiento_stock).
-- Usa al primer administrador existente como responsable.
SET @admin := (SELECT MIN(id_empleado) FROM empleado WHERE rol = 'ADMIN');

UPDATE producto SET stock_actual = 80 WHERE codigo IN ('P001','P002');
UPDATE producto SET stock_actual = 40 WHERE unidad_medida = 'UND';
UPDATE producto SET stock_actual = 15 WHERE codigo = 'P008';
UPDATE producto SET stock_actual = 5  WHERE codigo = 'P019';   -- para ver un "stock bajo" en la demo

INSERT INTO movimiento_stock (id_producto, tipo, cantidad, stock_resultante, id_empleado, observacion)
SELECT id_producto, 'INGRESO', stock_actual, stock_actual, @admin, 'Stock inicial'
  FROM producto WHERE stock_actual > 0;
