<?php
// =====================================================================
// PLANTILLA de configuración de supportBox (esta sí se sube a GitHub).
// 1. Copia este archivo como app/config.php  (config.php NO se sube: está en .gitignore).
// 2. Rellena los datos de tu base de datos y de tu negocio.
//
// XAMPP local:      DB_HOST 'localhost', DB_USER 'root', DB_CLAVE ''.
// InfinityFree:     usa los datos del panel "MySQL Databases", por ejemplo
//                   DB_HOST 'sqlXXX.infinityfree.com', DB_NOMBRE 'if0_12345678_minimarket',
//                   DB_USER 'if0_12345678', DB_CLAVE 'la clave de tu cuenta de hosting'.
// =====================================================================
const DB_HOST   = 'localhost';
const DB_NOMBRE = 'minimarket';
const DB_USER   = 'root';
const DB_CLAVE  = '';

// Nombre visible del sistema (cabecera, título de pestaña, login)
const APP_NOMBRE = 'supportBox';

// Datos del negocio que salen en el comprobante
const NEGOCIO_NOMBRE    = 'supportBox';
const NEGOCIO_RUC       = '20000000000';
const NEGOCIO_DIRECCION = 'Av. Principal 123, Lima';
const NEGOCIO_TELEFONO  = '999 999 999';

// Lima no tiene horario de verano: UTC-5 fijo
date_default_timezone_set('America/Lima');
const MYSQL_TZ = '-05:00';

// Política de bloqueo de cuentas (igual que el original)
const MAX_INTENTOS    = 5;
const MINUTOS_BLOQUEO = 15;
