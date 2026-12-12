-- supportBox · MIGRACIÓN 001 PARA INFINITYFREE: solo si ya instalaste una versión anterior allí.

-- =====================================================================
-- supportBox · Migración 001 (FUNCIONALIDAD NUEVA, no estaba en el original)
--   * producto.marca  : marca comercial opcional (cada marca = un producto con su código, precio y stock)
--   * producto.foto   : nombre del archivo de la foto en img/productos/ (NULL = sin foto)
--   * categoria.icono / categoria.color : ícono y color de la categoría en toda la app
-- Es segura para una base con datos: solo AGREGA columnas (no borra ni cambia filas existentes)
-- y se puede ejecutar más de una vez (IF NOT EXISTS, MariaDB ≥ 10.0).
-- XAMPP:        phpMyAdmin → base "minimarket" → pestaña SQL → pegar este archivo.
-- InfinityFree: igual, en phpMyAdmin de tu base if0_..._minimarket (la línea USE no hace falta allí).
-- =====================================================================

ALTER TABLE producto
  ADD COLUMN IF NOT EXISTS marca VARCHAR(60) NULL AFTER nombre,
  ADD COLUMN IF NOT EXISTS foto  VARCHAR(80) NULL AFTER estado;

ALTER TABLE producto ADD INDEX IF NOT EXISTS ix_producto_marca (marca);

ALTER TABLE categoria
  ADD COLUMN IF NOT EXISTS icono VARCHAR(20) NOT NULL DEFAULT 'caja' AFTER nombre,
  ADD COLUMN IF NOT EXISTS color CHAR(7)     NOT NULL DEFAULT '#0f766e' AFTER icono;

-- El CHECK se agrega solo si no existe (MariaDB no tiene ADD CONSTRAINT IF NOT EXISTS para CHECK)
SET @hay := (SELECT COUNT(*) FROM information_schema.table_constraints
              WHERE table_schema = DATABASE() AND table_name = 'categoria' AND constraint_name = 'ck_categoria_color');
SET @sql := IF(@hay = 0, "ALTER TABLE categoria ADD CONSTRAINT ck_categoria_color CHECK (color REGEXP '^#[0-9a-fA-F]{6}$')", 'DO 0');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Íconos y colores sugeridos para las categorías de ejemplo (solo si aún tienen el valor por defecto)
UPDATE categoria SET icono = 'canasta',     color = '#b45309' WHERE nombre = 'Abarrotes'  AND icono = 'caja';
UPDATE categoria SET icono = 'botella',     color = '#1d4ed8' WHERE nombre = 'Bebidas'    AND icono = 'caja';
UPDATE categoria SET icono = 'limpieza',    color = '#0369a1' WHERE nombre = 'Limpieza'   AND icono = 'caja';
UPDATE categoria SET icono = 'herramienta', color = '#475569' WHERE nombre = 'Ferretería' AND icono = 'caja';
UPDATE categoria SET icono = 'lapiz',       color = '#7c3aed' WHERE nombre = 'Librería'   AND icono = 'caja';
UPDATE categoria SET icono = 'leche',       color = '#0f766e' WHERE nombre = 'Lácteos'    AND icono = 'caja';
