-- =====================================================================
-- supportBox · ESQUEMA PARA INFINITYFREE (o cualquier hosting donde la base ya está creada)
-- Igual que sql/schema_mysql.sql pero SIN "CREATE DATABASE" ni "USE": en InfinityFree la base se crea
-- desde el panel (nombre tipo if0_12345678_minimarket) y no se tiene permiso para crearla por SQL.
-- Uso: phpMyAdmin del hosting -> elegir tu base -> pestaña Importar o SQL -> este archivo.
-- =====================================================================

-- =====================================================================
-- Sistema de ventas para minimarket (XAMPP: MariaDB/MySQL)
-- Adaptado del esquema Oracle de "Comercial Kevin" (01_instalar_sistema.sql,
-- 01b_caja_reportes.sql). Mismas tablas y reglas, versión simplificada:
--   * UN solo punto de venta (sin tablas punto_venta ni cierre_dia).
--   * Sin tablas de auditoría automática (ver references/07-alcance.md).
--   * supportBox agrega (funcionalidad nueva): producto.marca, producto.foto, categoria.icono y categoria.color
--     (para una base existente usar sql/migracion_001_marca_fotos.sql).
-- Ejecutar en phpMyAdmin (pestaña SQL) o:  mysql -u root < schema_mysql.sql
-- Probado en MariaDB 10.11. Requiere MariaDB >= 10.4 (CHECK y columnas generadas STORED).
-- =====================================================================


-- ---------------------------------------------------------------------
-- CATEGORIA
-- ---------------------------------------------------------------------
CREATE TABLE categoria (
  id_categoria  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre        VARCHAR(60)  NOT NULL,
  icono         VARCHAR(20)  NOT NULL DEFAULT 'caja',   -- supportBox (nuevo): ícono de la categoría
  color         CHAR(7)      NOT NULL DEFAULT '#0f766e', -- supportBox (nuevo): color de la categoría
  estado        CHAR(1)      NOT NULL DEFAULT 'A',
  PRIMARY KEY (id_categoria),
  UNIQUE KEY uq_categoria_nombre (nombre),
  CONSTRAINT ck_categoria_estado CHECK (estado IN ('A','I')),
  CONSTRAINT ck_categoria_color  CHECK (color REGEXP '^#[0-9a-fA-F]{6}$')
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- PRODUCTO  (unidad_medida: UND = por unidad, KG = por peso/granel)
-- El producto se crea con stock 0: el stock solo sube con "ingreso de stock"
-- y baja con ventas (todo queda en movimiento_stock).
-- ---------------------------------------------------------------------
CREATE TABLE producto (
  id_producto    INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  codigo         VARCHAR(30)   NOT NULL,
  nombre         VARCHAR(120)  NOT NULL,
  marca          VARCHAR(60)   NULL,      -- supportBox (nuevo): marca comercial (opcional)
  id_categoria   INT UNSIGNED  NOT NULL,
  unidad_medida  VARCHAR(3)    NOT NULL DEFAULT 'UND',
  precio_venta   DECIMAL(10,2) NOT NULL,
  stock_actual   DECIMAL(12,3) NOT NULL DEFAULT 0,
  stock_minimo   DECIMAL(12,3) NOT NULL DEFAULT 0,
  estado         CHAR(1)       NOT NULL DEFAULT 'A',
  foto           VARCHAR(80)   NULL,      -- supportBox (nuevo): archivo en img/productos/
  PRIMARY KEY (id_producto),
  UNIQUE KEY uq_producto_codigo (codigo),
  KEY ix_producto_categoria (id_categoria),
  KEY ix_producto_nombre (nombre),
  KEY ix_producto_marca (marca),
  CONSTRAINT fk_producto_categoria FOREIGN KEY (id_categoria) REFERENCES categoria (id_categoria),
  CONSTRAINT ck_producto_unidad CHECK (unidad_medida IN ('UND','KG')),
  CONSTRAINT ck_producto_precio CHECK (precio_venta > 0),
  CONSTRAINT ck_producto_stock  CHECK (stock_actual >= 0 AND stock_minimo >= 0),
  CONSTRAINT ck_producto_entero CHECK (unidad_medida = 'KG' OR stock_actual = TRUNCATE(stock_actual, 0)),
  CONSTRAINT ck_producto_estado CHECK (estado IN ('A','I'))
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- CLIENTE  (siempre identificado: DNI, RUC o CE; no existe "cliente varios")
-- ---------------------------------------------------------------------
CREATE TABLE cliente (
  id_cliente           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tipo_documento       VARCHAR(3)   NOT NULL,
  numero_documento     VARCHAR(12)  NOT NULL,
  nombre_razon_social  VARCHAR(150) NOT NULL,
  telefono             VARCHAR(15)  NULL,
  direccion            VARCHAR(200) NULL,
  estado               CHAR(1)      NOT NULL DEFAULT 'A',
  PRIMARY KEY (id_cliente),
  UNIQUE KEY uq_cliente_doc (tipo_documento, numero_documento),
  KEY ix_cliente_nombre (nombre_razon_social),
  CONSTRAINT ck_cliente_tipo   CHECK (tipo_documento IN ('DNI','RUC','CE')),
  CONSTRAINT ck_cliente_numdoc CHECK (
       (tipo_documento = 'DNI' AND numero_documento REGEXP '^[0-9]{8}$')
    OR (tipo_documento = 'RUC' AND numero_documento REGEXP '^[0-9]{11}$')
    OR (tipo_documento = 'CE'  AND numero_documento REGEXP '^[A-Za-z0-9]{9,12}$')),
  CONSTRAINT ck_cliente_estado CHECK (estado IN ('A','I'))
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- EMPLEADO  (incluye el acceso al sistema)
-- clave_hash: password_hash() de PHP (el original usaba SHA-256 en Oracle;
-- en PHP se usa password_hash/password_verify, que es lo correcto).
-- ---------------------------------------------------------------------
CREATE TABLE empleado (
  id_empleado        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  dni                CHAR(8)      NOT NULL,
  nombres            VARCHAR(80)  NOT NULL,
  apellidos          VARCHAR(80)  NOT NULL,
  telefono           VARCHAR(15)  NULL,
  usuario            VARCHAR(30)  NOT NULL,
  clave_hash         VARCHAR(255) NOT NULL,
  rol                VARCHAR(10)  NOT NULL,
  estado             CHAR(1)      NOT NULL DEFAULT 'A',
  intentos_fallidos  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  bloqueado_hasta    DATETIME     NULL,
  PRIMARY KEY (id_empleado),
  UNIQUE KEY uq_empleado_dni (dni),
  UNIQUE KEY uq_empleado_usuario (usuario),
  CONSTRAINT ck_empleado_dni    CHECK (dni REGEXP '^[0-9]{8}$'),
  CONSTRAINT ck_empleado_rol    CHECK (rol IN ('ADMIN','VENDEDOR')),
  CONSTRAINT ck_empleado_estado CHECK (estado IN ('A','I'))
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- CAJA  (un turno de caja: la abre un empleado y la cierra el mismo)
-- Regla: solo UNA caja ABIERTA a la vez en todo el negocio (un punto de venta).
-- La columna generada 'abierta_unica' vale 1 si está ABIERTA y NULL si no;
-- el índice UNIQUE sobre ella impide dos cajas abiertas (los NULL no chocan).
-- ---------------------------------------------------------------------
CREATE TABLE caja (
  id_caja              INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  id_empleado          INT UNSIGNED  NOT NULL,
  fecha_apertura       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  monto_inicial        DECIMAL(12,2) NOT NULL,
  fecha_cierre         DATETIME      NULL,
  num_ventas           INT UNSIGNED  NULL,
  total_efectivo       DECIMAL(12,2) NULL,
  total_tarjeta        DECIMAL(12,2) NULL,
  total_yape_plin      DECIMAL(12,2) NULL,
  total_transferencia  DECIMAL(12,2) NULL,
  efectivo_esperado    DECIMAL(12,2) NULL,
  efectivo_contado     DECIMAL(12,2) NULL,
  diferencia           DECIMAL(12,2) NULL,
  observacion          VARCHAR(200)  NULL,
  estado               VARCHAR(10)   NOT NULL DEFAULT 'ABIERTA',
  abierta_unica        TINYINT AS (IF(estado = 'ABIERTA', 1, NULL)) STORED,
  PRIMARY KEY (id_caja),
  UNIQUE KEY uq_caja_abierta (abierta_unica),
  KEY ix_caja_empleado (id_empleado, fecha_apertura),
  CONSTRAINT fk_caja_empleado FOREIGN KEY (id_empleado) REFERENCES empleado (id_empleado),
  CONSTRAINT ck_caja_estado  CHECK (estado IN ('ABIERTA','CERRADA')),
  CONSTRAINT ck_caja_inicial CHECK (monto_inicial >= 0),
  CONSTRAINT ck_caja_cierre  CHECK (
       (estado = 'ABIERTA' AND fecha_cierre IS NULL)
    OR (estado = 'CERRADA' AND fecha_cierre IS NOT NULL AND efectivo_contado IS NOT NULL))
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- VENTA  (precios con IGV incluido: total = subtotal (base) + igv)
-- ---------------------------------------------------------------------
CREATE TABLE venta (
  id_venta           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  fecha_venta        DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  id_cliente         INT UNSIGNED  NOT NULL,
  id_empleado        INT UNSIGNED  NOT NULL,
  id_caja            INT UNSIGNED  NOT NULL,
  subtotal           DECIMAL(12,2) NOT NULL DEFAULT 0,
  igv                DECIMAL(12,2) NOT NULL DEFAULT 0,
  total              DECIMAL(12,2) NOT NULL DEFAULT 0,
  estado             VARCHAR(10)   NOT NULL DEFAULT 'EMITIDA',
  fecha_anulacion    DATETIME      NULL,
  id_empleado_anula  INT UNSIGNED  NULL,
  motivo_anulacion   VARCHAR(200)  NULL,
  PRIMARY KEY (id_venta),
  KEY ix_venta_fecha (fecha_venta),
  KEY ix_venta_cliente (id_cliente),
  KEY ix_venta_empleado (id_empleado),
  KEY ix_venta_caja (id_caja),
  CONSTRAINT fk_venta_cliente  FOREIGN KEY (id_cliente)        REFERENCES cliente (id_cliente),
  CONSTRAINT fk_venta_empleado FOREIGN KEY (id_empleado)       REFERENCES empleado (id_empleado),
  CONSTRAINT fk_venta_anula    FOREIGN KEY (id_empleado_anula) REFERENCES empleado (id_empleado),
  CONSTRAINT fk_venta_caja     FOREIGN KEY (id_caja)           REFERENCES caja (id_caja),
  CONSTRAINT ck_venta_estado   CHECK (estado IN ('EMITIDA','ANULADA')),
  CONSTRAINT ck_venta_montos   CHECK (subtotal >= 0 AND igv >= 0 AND total = subtotal + igv)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- DETALLE_VENTA  (cantidad admite decimales para productos por peso)
-- ---------------------------------------------------------------------
CREATE TABLE detalle_venta (
  id_detalle       INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  id_venta         INT UNSIGNED  NOT NULL,
  id_producto      INT UNSIGNED  NOT NULL,
  cantidad         DECIMAL(10,3) NOT NULL,
  precio_unitario  DECIMAL(10,2) NOT NULL,
  subtotal         DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (id_detalle),
  UNIQUE KEY uq_detalle_venta_prod (id_venta, id_producto),
  KEY ix_detalle_producto (id_producto),
  CONSTRAINT fk_detalle_venta    FOREIGN KEY (id_venta)    REFERENCES venta (id_venta),
  CONSTRAINT fk_detalle_producto FOREIGN KEY (id_producto) REFERENCES producto (id_producto),
  CONSTRAINT ck_detalle_cantidad CHECK (cantidad > 0),
  CONSTRAINT ck_detalle_precio   CHECK (precio_unitario > 0),
  CONSTRAINT ck_detalle_subtotal CHECK (subtotal >= 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- PAGO  (un solo medio de pago por venta, elegido por el cliente)
-- ---------------------------------------------------------------------
CREATE TABLE pago (
  id_pago         INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  id_venta        INT UNSIGNED  NOT NULL,
  medio_pago      VARCHAR(15)   NOT NULL,
  monto_recibido  DECIMAL(12,2) NOT NULL,
  vuelto          DECIMAL(12,2) NOT NULL DEFAULT 0,
  fecha_pago      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  estado          VARCHAR(10)   NOT NULL DEFAULT 'REGISTRADO',
  PRIMARY KEY (id_pago),
  UNIQUE KEY uq_pago_venta (id_venta),
  CONSTRAINT fk_pago_venta  FOREIGN KEY (id_venta) REFERENCES venta (id_venta),
  CONSTRAINT ck_pago_medio  CHECK (medio_pago IN ('EFECTIVO','TARJETA','YAPE_PLIN','TRANSFERENCIA')),
  CONSTRAINT ck_pago_montos CHECK (monto_recibido > 0 AND vuelto >= 0),
  CONSTRAINT ck_pago_estado CHECK (estado IN ('REGISTRADO','ANULADO'))
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- SERIE_COMPROBANTE  (correlativo por tipo) y COMPROBANTE (boleta o factura)
-- ---------------------------------------------------------------------
CREATE TABLE serie_comprobante (
  tipo           VARCHAR(10)  NOT NULL,
  serie          CHAR(4)      NOT NULL,
  ultimo_numero  INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (tipo),
  CONSTRAINT ck_serie_tipo    CHECK (tipo IN ('BOLETA','FACTURA')),
  CONSTRAINT ck_serie_formato CHECK ((tipo = 'BOLETA' AND serie LIKE 'B%')
                                  OR (tipo = 'FACTURA' AND serie LIKE 'F%'))
) ENGINE=InnoDB;

CREATE TABLE comprobante (
  id_comprobante  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_venta        INT UNSIGNED NOT NULL,
  tipo            VARCHAR(10)  NOT NULL,
  serie           CHAR(4)      NOT NULL,
  numero          INT UNSIGNED NOT NULL,
  fecha_emision   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  estado          VARCHAR(10)  NOT NULL DEFAULT 'EMITIDO',
  PRIMARY KEY (id_comprobante),
  UNIQUE KEY uq_comprobante_venta (id_venta),
  UNIQUE KEY uq_comprobante_numero (tipo, serie, numero),
  CONSTRAINT fk_comprobante_venta  FOREIGN KEY (id_venta) REFERENCES venta (id_venta),
  CONSTRAINT ck_comprobante_tipo   CHECK (tipo IN ('BOLETA','FACTURA')),
  CONSTRAINT ck_comprobante_estado CHECK (estado IN ('EMITIDO','ANULADO'))
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- MOVIMIENTO_STOCK  (cantidad con signo: ingresos +, salidas -)
-- ---------------------------------------------------------------------
CREATE TABLE movimiento_stock (
  id_movimiento     INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  id_producto       INT UNSIGNED  NOT NULL,
  fecha_mov         DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  tipo              VARCHAR(15)   NOT NULL,
  cantidad          DECIMAL(12,3) NOT NULL,
  stock_resultante  DECIMAL(12,3) NOT NULL,
  id_venta          INT UNSIGNED  NULL,
  id_empleado       INT UNSIGNED  NOT NULL,
  observacion       VARCHAR(200)  NULL,
  PRIMARY KEY (id_movimiento),
  KEY ix_mov_producto (id_producto),
  KEY ix_mov_venta (id_venta),
  CONSTRAINT fk_mov_producto FOREIGN KEY (id_producto) REFERENCES producto (id_producto),
  CONSTRAINT fk_mov_venta    FOREIGN KEY (id_venta)    REFERENCES venta (id_venta),
  CONSTRAINT fk_mov_empleado FOREIGN KEY (id_empleado) REFERENCES empleado (id_empleado),
  CONSTRAINT ck_mov_tipo     CHECK (tipo IN ('INGRESO','SALIDA_VENTA','AJUSTE','ANULACION')),
  CONSTRAINT ck_mov_cantidad CHECK (cantidad <> 0),
  CONSTRAINT ck_mov_signo    CHECK ((tipo IN ('INGRESO','ANULACION') AND cantidad > 0)
                                 OR (tipo = 'SALIDA_VENTA' AND cantidad < 0)
                                 OR  tipo = 'AJUSTE')
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- CONFIGURACION y ACCESO_LOG
-- ---------------------------------------------------------------------
CREATE TABLE configuracion (
  clave        VARCHAR(30)  NOT NULL,
  valor        VARCHAR(100) NOT NULL,
  descripcion  VARCHAR(200) NULL,
  PRIMARY KEY (clave)
) ENGINE=InnoDB;

CREATE TABLE acceso_log (
  id_acceso    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  fecha        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  usuario      VARCHAR(60)  NULL,
  id_empleado  INT UNSIGNED NULL,
  resultado    VARCHAR(20)  NOT NULL,
  origen       VARCHAR(64)  NULL,
  PRIMARY KEY (id_acceso),
  KEY ix_acceso_fecha (fecha),
  CONSTRAINT ck_acceso_resultado CHECK (resultado IN (
    'EXITO','CLAVE_INCORRECTA','USUARIO_INEXISTENTE','USUARIO_INACTIVO',
    'CUENTA_BLOQUEADA','BLOQUEO_APLICADO'))
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- DATOS INICIALES (obligatorios): series y fondo de caja.
-- El administrador se crea con assets/php/crear_admin.php (necesita password_hash).
-- ---------------------------------------------------------------------
INSERT INTO serie_comprobante (tipo, serie, ultimo_numero) VALUES ('BOLETA', 'B001', 0), ('FACTURA', 'F001', 0);
INSERT INTO configuracion (clave, valor, descripcion)
VALUES ('FONDO_CAJA', '100', 'Efectivo fijo con que arranca cada caja (para vueltos)');
