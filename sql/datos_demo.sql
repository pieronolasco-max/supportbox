-- =====================================================================
-- Datos de ejemplo para PROBAR el sistema (NO son los datos reales del original;
-- el original traía 5 categorías, 10 productos y 4 clientes con la misma estructura).
-- Ejecutar DESPUÉS de schema_mysql.sql y de crear el administrador (php crear_admin.php ...).
-- No crea usuarios con contraseña conocida: los vendedores se crean desde la pantalla Empleados.
-- =====================================================================
USE minimarket;

INSERT INTO categoria (nombre) VALUES ('Abarrotes'), ('Bebidas'), ('Limpieza'), ('Ferretería'), ('Librería');

-- Los productos nacen con stock 0 (regla del sistema); el stock entra como INGRESO más abajo.
INSERT INTO producto (codigo, nombre, id_categoria, unidad_medida, precio_venta, stock_minimo) VALUES
 ('P001', 'Arroz extra (granel)',      1, 'KG',  4.20, 10),
 ('P002', 'Azúcar rubia (granel)',     1, 'KG',  3.80, 10),
 ('P003', 'Aceite vegetal 1 L',        1, 'UND', 9.50,  6),
 ('P004', 'Agua mineral 625 ml',       2, 'UND', 1.50, 24),
 ('P005', 'Gaseosa 1.5 L',             2, 'UND', 6.50, 12),
 ('P006', 'Detergente 500 g',          3, 'UND', 7.90,  6),
 ('P007', 'Lejía 1 L',                 3, 'UND', 4.50,  6),
 ('P008', 'Clavos 2" (granel)',        4, 'KG',  8.00,  3),
 ('P009', 'Cuaderno A4 100 hojas',     5, 'UND', 5.50, 10),
 ('P010', 'Lapicero azul',             5, 'UND', 1.00, 20);

INSERT INTO cliente (tipo_documento, numero_documento, nombre_razon_social, telefono) VALUES
 ('DNI', '45871236',    'Juan Pérez Ramos',           '987654321'),
 ('DNI', '70123456',    'María Torres Quispe',        NULL),
 ('RUC', '20512345678', 'Distribuidora Andina S.A.C.', '014567890'),
 ('CE',  '001234567',   'Carlos Gómez (extranjero)',  NULL);

-- Stock inicial: ingreso con su movimiento (el stock siempre sube por movimiento_stock).
-- Usa al primer administrador existente como responsable.
SET @admin := (SELECT MIN(id_empleado) FROM empleado WHERE rol = 'ADMIN');

UPDATE producto SET stock_actual = 80 WHERE codigo IN ('P001','P002');
UPDATE producto SET stock_actual = 40 WHERE codigo IN ('P003','P004','P005','P006','P007','P009','P010');
UPDATE producto SET stock_actual = 15 WHERE codigo = 'P008';

INSERT INTO movimiento_stock (id_producto, tipo, cantidad, stock_resultante, id_empleado, observacion)
SELECT id_producto, 'INGRESO', stock_actual, stock_actual, @admin, 'Stock inicial'
  FROM producto WHERE stock_actual > 0;
