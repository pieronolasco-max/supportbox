-- =====================================================================
-- supportBox · CREAR EL PRIMER ADMINISTRADOR SIN CONSOLA (phpMyAdmin local o de InfinityFree)
--
-- 1. Genera el hash de tu contraseña en tu PC (XAMPP trae PHP). En PowerShell:
--      C:\xampp\php\php.exe -r "echo password_hash('TuClaveSegura', PASSWORD_DEFAULT), PHP_EOL;"
--    Copia el resultado: empieza con $2y$10$ y tiene 60 caracteres.
-- 2. Abajo, reemplaza PEGA_AQUI_EL_HASH por ese texto (deja las comillas simples) y, si quieres,
--    el DNI (8 dígitos), los nombres, los apellidos y el usuario (4 a 30: minúsculas, números, punto o guion bajo).
-- 3. phpMyAdmin -> elige tu base -> pestaña SQL -> pega este archivo -> Continuar.
--
-- Seguridad: si olvidas pegar el hash, o si ya existe un administrador, NO se inserta nada.
-- La contraseña nunca se guarda en texto plano: solo su hash. Luego cámbiala en «Cambiar mi clave» si quieres.
-- =====================================================================
INSERT INTO empleado (dni, nombres, apellidos, usuario, clave_hash, rol)
SELECT '00000000', 'Administrador', 'Principal', 'admin', h.hash, 'ADMIN'
  FROM (SELECT 'PEGA_AQUI_EL_HASH' AS hash) h
 WHERE h.hash LIKE '$2y$%' AND CHAR_LENGTH(h.hash) = 60
   AND NOT EXISTS (SELECT 1 FROM empleado WHERE rol = 'ADMIN');

-- Comprueba el resultado: debe aparecer tu administrador.
SELECT id_empleado, usuario, rol, estado FROM empleado WHERE rol = 'ADMIN';
