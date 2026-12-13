# supportBox

Sistema web de **ventas y stock para un minimarket**: punto de venta con boleta y factura, caja con apertura y cierre, productos con fotos y marca, clientes, empleados con roles, anulaciones, reportes y ayuda integrada.

Hecho con **PHP + MySQL/MariaDB + HTML, CSS y JavaScript sin frameworks**, para correr en **XAMPP** y publicarse en un hosting gratuito como **InfinityFree**. Está basado en las reglas de negocio de un sistema original (Oracle + Java), simplificadas para PHP.

> Los comprobantes son **internos** (ticket de 80 mm). **No** son comprobantes electrónicos de SUNAT.

---

## Funciones

| Módulo | Qué hace | Quién |
|---|---|---|
| **Nueva venta** | Cuadrícula de productos con foto, marca y precio; filtros por categoría; búsqueda en vivo y lector de código de barras; carrito con unidades (UND) o kilos (KG); cliente con registro rápido; boleta o factura (solo RUC); 4 medios de pago con vuelto en vivo; ticket imprimible. | Todos |
| **Mi caja** | Abrir con el monto de apertura, ver el turno (ventas por medio de pago, efectivo esperado) y cerrar contando el efectivo (cuadra / sobra / falta). Una sola caja abierta en todo el negocio. | Todos |
| **Historial / Mis ventas** | Filtros por fecha, medio de pago y cajero; búsqueda; detalle y reimpresión del ticket. El vendedor solo ve sus ventas. | Todos |
| **Anulación** | Con motivo obligatorio; devuelve el stock y deja de contar en caja y reportes. | Admin |
| **Clientes** | DNI, RUC o carné de extranjería, con validación en vivo y aviso de duplicados. | Todos |
| **Productos y categorías** | Código, marca, foto desde la cámara, la galería o arrastrándola (se endereza y reduce en el navegador antes de subir, con barra de progreso y reintento), unidad, precio con IGV, stock mínimo, ingreso de stock y kardex. Ícono y color por categoría. | Admin |
| **Empleados y accesos** | Roles Admin/Vendedor, bloqueo tras 5 intentos (15 min), desbloquear, restablecer clave, registro de accesos. | Admin |
| **Cierres de caja** | Historial de turnos con totales, diferencias y detalle. | Admin |
| **Reportes** | Ventas por día, por medio de pago, por vendedor, productos más vendidos y stock bajo, con filtro de fechas e impresión A4. | Admin |
| **Ayuda (F1)** | Manual según el rol, buscador, atajos de teclado, preguntas frecuentes y glosario. | Todos |

**Usabilidad (10 heurísticas de Nielsen):** avisos (toasts), indicadores de carga, validación en tiempo real, ventanas de confirmación propias, atajos de teclado (F1 ayuda, F2 venta, F4 caja, F3/F8/F9 en la venta, `?` lista de atajos), diseño adaptable a celular, estados vacíos con qué hacer, tooltips y ayuda integrada.

### Reglas de negocio principales
- Precios **con IGV incluido** (18 %): `IGV = total / 1.18 × 0.18`, redondeado a céntimos; el servidor recalcula todo al cobrar.
- Para vender hay que tener **la caja propia abierta**, y solo puede haber **una caja abierta** en el negocio.
- **Factura solo a clientes con RUC**. Productos por UND en enteros; por KG hasta 3 decimales. No se vende más que el stock.
- En efectivo, lo recibido debe cubrir el total. No se puede cerrar sesión con la caja abierta.
- Solo el administrador anula (con motivo, máx. 200 caracteres) y administra el catálogo, el personal y los reportes.

---

## Requisitos

- **PHP 8.3 o superior** (probado en 8.5) con `pdo_mysql`, `mbstring` y `fileinfo`. **`gd`** es opcional: el navegador ya reduce las fotos a 600 px; con GD el servidor además las recomprime.
- **MariaDB 10.4+** o **MySQL 8.0.16+** (se usan restricciones `CHECK`). Probado en MariaDB 10.11.
- **Apache** con `.htaccess` habilitado (XAMPP e InfinityFree lo traen).

---

## Instalación local (XAMPP en Windows)

1. **Copia el proyecto** en `C:\xampp\htdocs\supportbox` (o clónalo con `git clone` en esa carpeta).
2. Abre el **XAMPP Control Panel** e inicia **Apache** y **MySQL**.
3. **Crea la base de datos** `minimarket` desde la carpeta del proyecto, en PowerShell:
   ```powershell
   C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 -e "source sql/schema_mysql.sql"
   ```
   O en phpMyAdmin (`http://localhost/phpmyadmin`) → **Importar** → `sql/schema_mysql.sql`.
4. **Configura** la conexión y los datos de tu negocio (nombre, RUC, dirección y teléfono salen en el ticket):
   ```powershell
   Copy-Item app\config.example.php app\config.php
   ```
   Luego edita `app/config.php`. Con XAMPP los valores por defecto (`root` sin contraseña) ya funcionan.
5. **Crea el primer administrador** con `sql/crear_admin.sql` (sirve igual en local y en el hosting):
   1. Genera el hash de tu contraseña:
      ```powershell
      C:\xampp\php\php.exe -r "echo password_hash('TuClaveSegura', PASSWORD_DEFAULT), PHP_EOL;"
      ```
   2. Pega el resultado en el archivo, en lugar de `PEGA_AQUI_EL_HASH`. Ajusta el usuario o el DNI si quieres.
   3. Ejecútalo:
      ```powershell
      C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 minimarket -e "source sql/crear_admin.sql"
      ```
   Si olvidas pegar el hash, o ya existe un administrador, el archivo no inserta nada. Al terminar, deja el archivo como estaba (`git checkout sql/crear_admin.sql`) para no subir tu hash a GitHub. Si tienes el script de consola `app/crear_admin.php` (no se sube a GitHub), también puedes usarlo: `php app/crear_admin.php admin 00000000 "Nombre" "Apellido" TuClave`.
6. **Datos de ejemplo** (opcional): 6 categorías, 19 productos con marcas y 4 clientes. Se importan **después** de crear el administrador:
   ```powershell
   C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 -e "source sql/datos_demo.sql"
   ```
7. **(Opcional) Activa GD** para que el servidor también recomprima las fotos: en `C:\xampp\php\php.ini` cambia `;extension=gd` por `extension=gd` y reinicia Apache.
8. Abre **http://localhost/supportbox** e inicia sesión con tu administrador. Los vendedores se crean en **Empleados**.

### ¿Ya tenías una base anterior a las fotos y marcas?
Ejecuta una vez `sql/migracion_001_marca_fotos.sql`: agrega marca, foto, ícono y color sin tocar tus datos, y se puede repetir sin riesgo.

---

## Publicar en internet

Sigue la guía paso a paso: **[docs/PUBLICAR_INFINITYFREE.md](docs/PUBLICAR_INFINITYFREE.md)**. Cubre crear la base sin `CREATE DATABASE`, el administrador sin consola, `config.php`, HTTPS y el usuario de base de datos.

---

## Estructura

```
supportbox/
├─ *.php                 Pantallas (login, index, venta_nueva, ventas, venta_ver, caja_mi, cierres, productos,
│                        categorias, clientes, empleados, accesos, reportes, mi_clave, ayuda) y APIs JSON (api_*.php)
├─ app/                  Lógica de negocio (no se sirve por web): auth, ventas, caja, stock, catálogo, personas,
│                        fotos, comprobante, db, errores, config.example.php (config.php no se sube)
├─ includes/             Plantillas compartidas: layout, funciones de presentación, ticket, modales, API
├─ assets/css, js, img   Estilos, JavaScript por pantalla (app.js = utilidades comunes «SB») y logo
├─ img/                  Mascota del login y fotos de productos (img/productos/, no se suben a GitHub)
├─ sql/                  Esquema, datos de ejemplo, crear_admin.sql, migraciones; sql/infinityfree/ sin CREATE DATABASE
└─ docs/                 Guía de publicación
```

Cada página sigue el mismo patrón: valida la sesión y el rol, procesa el `POST` (con token CSRF) llamando a **una** función de `app/`, y redirige (PRG). Las reglas reales se validan en PHP; la validación del navegador solo ayuda a escribir bien.

## Seguridad incluida
- Contraseñas con `password_hash`; mensaje genérico en el login; bloqueo por intentos; regeneración de sesión.
- Token **CSRF** en todos los formularios y APIs; cookies `HttpOnly` y `SameSite=Lax` (y `Secure` con HTTPS).
- Consultas preparadas (PDO); todo el texto se escapa al mostrarse.
- Fotos validadas en el servidor por su tipo real y tamaño (aunque el navegador ya las procese), guardadas con permisos 0644; en `img/productos/` se bloquea cualquier script.
- `.htaccess` bloquea `app/`, `includes/`, `sql/`, `respaldos/` y los archivos `.sql`, `.md`, `.txt` y ocultos.
- Los fallos técnicos se registran en el log de PHP y el usuario ve un mensaje claro, sin rutas ni datos internos (por ejemplo, si la base de datos no responde).

## Fuera de alcance
Comprobante electrónico SUNAT, varios puntos de venta, fiado/crédito, descuentos, pagos mixtos y devoluciones parciales. Las ventas se corrigen anulándolas y volviéndolas a registrar.
