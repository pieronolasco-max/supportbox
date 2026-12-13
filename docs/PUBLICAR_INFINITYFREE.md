# Publicar supportBox en InfinityFree

Guía paso a paso para poner supportBox en internet con el hosting gratuito **InfinityFree** (PHP + MySQL + Apache). Los mismos pasos sirven, con otros nombres de menú, para cualquier hosting con cPanel o similar.

> **Antes de empezar:** prueba todo en tu XAMPP. Ten a mano la carpeta del proyecto y XAMPP (lo usarás para generar el hash de la contraseña del administrador).

---

## 1. Crear la cuenta y el sitio
1. Regístrate en InfinityFree y crea una **cuenta de hosting** (*Create Account*).
2. Elige un **subdominio gratuito** (por ejemplo `mitienda.infinityfreeapp.com`) o conecta tu dominio.
3. Espera a que la cuenta quede **activa** y entra a su panel (**Control Panel**).

## 2. Crear la base de datos
En InfinityFree **no se puede** crear la base con `CREATE DATABASE`: se crea desde el panel. Por eso existen los archivos de `sql/infinityfree/`, que no tienen `CREATE DATABASE` ni `USE`.

1. Panel → **MySQL Databases** → crea una base (por ejemplo `minimarket`). Quedará con un nombre como `if0_12345678_minimarket`.
2. Anota los cuatro datos que muestra el panel:

| Dato | Ejemplo | Va en `config.php` como |
|---|---|---|
| MySQL Host Name | `sql123.infinityfree.com` | `DB_HOST` |
| MySQL DB Name | `if0_12345678_minimarket` | `DB_NOMBRE` |
| MySQL User Name | `if0_12345678` | `DB_USER` |
| MySQL Password | la contraseña de tu cuenta de hosting (panel → *Account Details*) | `DB_CLAVE` |

> **Usuario sin privilegios de administrador:** en InfinityFree el usuario `if0_…` ya es un usuario propio, limitado a tus bases, y no `root`. En otros hostings, crea un usuario solo para esta base con permisos `SELECT, INSERT, UPDATE, DELETE` (y `CREATE, ALTER, INDEX, REFERENCES` solo mientras importas el esquema). **Nunca publiques con `root` ni con una contraseña vacía.**

## 3. Importar las tablas (en este orden)
Panel → **phpMyAdmin** → elige tu base `if0_…_minimarket` → pestaña **Importar**:

1. **`sql/infinityfree/01_esquema.sql`**: crea las 13 tablas y la configuración (fondo de caja S/ 100).
2. **Administrador**: el siguiente paso.
3. *(Opcional)* **`sql/infinityfree/02_datos_demo.sql`**: categorías, productos y clientes de ejemplo. **Debe ir después del administrador**: si lo importas antes, falla con un error de *foreign key*.

## 4. Crear el administrador (sin consola)
En el hosting no hay consola, así que el administrador se crea con SQL:

1. En **tu PC**, genera el hash de la contraseña que usarás (PowerShell):
   ```powershell
   C:\xampp\php\php.exe -r "echo password_hash('TuClaveSegura', PASSWORD_DEFAULT), PHP_EOL;"
   ```
   Copia el resultado: empieza con `$2y$10$` y tiene 60 caracteres.
2. Abre `sql/crear_admin.sql` en un editor y reemplaza `PEGA_AQUI_EL_HASH` por ese texto, dejando las comillas. Si quieres, cambia el usuario (`admin`), el DNI y el nombre.
3. phpMyAdmin → tu base → pestaña **SQL** → pega el contenido → **Continuar**. Al final debe aparecer tu administrador en el resultado.
   - Si no aparece, el hash no se pegó bien (no se insertó nada). Corrígelo y repite.
   - Si ya hay un administrador, el archivo no hace nada (es seguro repetirlo).
4. Deja `sql/crear_admin.sql` como estaba y **no subas el archivo con tu hash** al hosting ni a GitHub.

## 5. Preparar `config.php`
En tu PC, copia `app/config.example.php` como `app/config.publicar.php` (o edita una copia aparte) y pon los datos del paso 2:

```php
const DB_HOST   = 'sql123.infinityfree.com';
const DB_NOMBRE = 'if0_12345678_minimarket';
const DB_USER   = 'if0_12345678';
const DB_CLAVE  = 'la-clave-de-tu-cuenta-de-hosting';

const NEGOCIO_NOMBRE    = 'Mi Minimarket';   // sale en el ticket
const NEGOCIO_RUC       = '20123456789';
const NEGOCIO_DIRECCION = 'Jr. Ejemplo 456, Lima';
const NEGOCIO_TELEFONO  = '987 654 321';
```
En el hosting este archivo debe llamarse exactamente **`app/config.php`**. Nunca lo subas a GitHub: ya está en `.gitignore`.

## 6. Subir los archivos
Panel → **Online File Manager**, o un cliente FTP como FileZilla con los datos de *FTP Details*. Sube el **contenido** de la carpeta `supportbox` **dentro de `htdocs/`** del hosting, de modo que quede `htdocs/index.php`, `htdocs/app/`, `htdocs/assets/`…

**Sube:**
`*.php`, `.htaccess`, `app/` (con tu `config.php` de producción), `includes/`, `assets/`, `img/` (incluido `img/productos/.htaccess`), `sql/` (queda bloqueada por `.htaccess`) y `docs/`.

**No subas:**

| Archivo o carpeta | Por qué |
|---|---|
| `.git/`, `.claude/` | Internos de desarrollo |
| `respaldos/` | Copias de tu base local |
| `app/credenciales_locales.txt` | Contraseñas locales |
| `app/crear_admin.php`, `app/prueba_reglas.php` | Scripts de consola y pruebas |
| `sql/crear_admin.sql` con tu hash | Ya se usó en phpMyAdmin |

Asegúrate de que también se suban los archivos que empiezan con punto (`.htaccess`). En FileZilla: menú *Servidor → Forzar mostrar archivos ocultos*.

## 7. Activar HTTPS
1. Panel → **SSL Certificates** → solicita el **certificado gratuito** para tu dominio y sigue los pasos (puede tardar un rato).
2. Cuando el sitio abra bien con `https://`, edita el `.htaccess` de `htdocs/` y **quita los `#`** del bloque final:
   ```apache
   RewriteEngine On
   RewriteCond %{HTTPS} off
   RewriteCond %{HTTP:X-Forwarded-Proto} !https
   RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]
   ```
   Así todo `http://` pasa a `https://`. **No lo actives antes de tener el certificado**: el sitio dejaría de abrir.
3. Con HTTPS, supportBox marca la cookie de sesión como **Secure** automáticamente: solo viaja cifrada.

## 8. Probar en línea
1. Abre `https://tu-sitio/` → debe aparecer el login con la mascota.
2. Entra con tu administrador → **Empleados** → crea un vendedor.
3. **Mi caja** → abrir → **Nueva venta** → cobra una venta de prueba → imprime el ticket → **Historial** → anúlala → cierra la caja.
4. **Productos** → sube una foto desde la PC y otra desde el celular con «Tomar foto». Abre su dirección (`/img/productos/CODIGO.webp`): debe verse, no dar 403.
5. Comprueba que estas direcciones respondan **403 o 404**, y no muestren contenido:
   `/app/config.php`, `/sql/schema_mysql.sql`, `/includes/layout.php`, `/README.md`.

---

## Problemas frecuentes

| Síntoma | Causa y solución |
|---|---|
| *«No se pudo conectar a la base de datos»* | Revisa los 4 datos de `app/config.php`. El host **no** es `localhost` en InfinityFree, y la clave es la de la cuenta de hosting. |
| Error *foreign key* al importar los datos de ejemplo | Faltaba el administrador: importa `crear_admin.sql` y repite `02_datos_demo.sql`. |
| No puedo entrar con mi administrador | El hash se copió incompleto. En phpMyAdmin borra esa fila de `empleado` (o actualiza su `clave_hash`) y repite el paso 4. |
| Error *#1044 Access denied … CREATE DATABASE* | Importaste `sql/schema_mysql.sql`. Usa `sql/infinityfree/01_esquema.sql`. |
| Los botones de la venta dicen *«La página caducó»* | La sesión expiró o el hosting pidió una verificación de navegador. Recarga con F5 (la venta en curso se recupera). |
| Las horas salen desfasadas | supportBox fija la hora de Lima (UTC−5) en PHP y en cada conexión MySQL; revisa `MYSQL_TZ` en `config.php`. |
| La foto se guarda pero no se ve (403) | Sube la versión actual de `app/fotos.php` (deja cada foto con permisos 0644). Para las fotos ya subidas: File Manager → clic derecho → *Permissions* → 644. |
| Error 500 al abrir una foto | `img/productos/.htaccess` es antiguo: súbelo de nuevo (solo debe tener el bloque `FilesMatch`). |
| La foto no sube con datos móviles | Pulsa *Reintentar*: la foto sigue elegida. Ya viaja reducida (unos 20–150 KB). |
| Página en blanco o error 500 | Revisa que `app/config.php` exista y tenga la sintaxis correcta (un `;` al final de cada línea). |

## Mantenimiento
- **Respaldos:** phpMyAdmin → tu base → **Exportar** (formato SQL) con regularidad. Las fotos están en `htdocs/img/productos/`: descárgalas también.
- **Actualizar el código:** sube solo los archivos cambiados. No reemplaces `app/config.php` ni `img/productos/`.
- **Cambios de base:** si una versión nueva trae una migración (`sql/infinityfree/migracion_…`), impórtala en phpMyAdmin una vez.
- Los planes gratuitos tienen límites de uso diario y de tamaño. Para un negocio con mucho movimiento, considera un hosting de pago.
