<?php
/**
 * FUNCIONALIDAD NUEVA (no estaba en el original): fotos de productos.
 *  - Solo JPG, PNG o WEBP, máximo 5 MB. El tipo se comprueba por el CONTENIDO (fileinfo + getimagesize),
 *    no por la extensión ni por lo que diga el navegador.
 *  - Con la extensión GD: se reduce a 600 px por lado como máximo y se guarda comprimida en WEBP
 *    (o JPG si GD no trae WEBP), buscando quedar por debajo de ~150 KB. Se corrige la rotación EXIF de las fotos de celular.
 *  - El navegador (productos.js) ya la reduce a 600 px y la convierte a WEBP/JPG antes de enviarla; aquí se
 *    vuelve a validar todo igual, porque lo que llega del navegador no es de fiar.
 *  - Sin GD: se guarda tal cual (ya reducida por el navegador) y solo se avisa si llegó grande.
 *  - Cada foto guardada queda con permisos 0644 (en InfinityFree, sin eso, respondían 403).
 *  - Se guarda en img/productos/ con el CÓDIGO del producto como nombre (P003.webp); el nombre va en producto.foto.
 * Uso en la página: $prep = foto_preparar($_FILES['foto']) ANTES de guardar el producto (así un archivo malo
 * no deja nada a medias) y luego foto_colocar() con el id y el código definitivos.
 */
require_once __DIR__ . '/db.php';

const FOTO_MAX_BYTES  = 5 * 1024 * 1024;
const FOTO_LADO_MAX   = 600;
const FOTO_MAX_PIXELES = 25000000;   // 25 megapíxeles (evita agotar la memoria al decodificar)
const FOTO_OBJETIVO_BYTES = 150 * 1024;
const FOTO_TIPOS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

function foto_directorio(): string
{
    return dirname(__DIR__) . '/img/productos';
}

function gd_disponible(): bool
{
    return extension_loaded('gd') && function_exists('imagecreatetruecolor');
}

/**
 * Valida y procesa el archivo subido. Devuelve null si no se eligió archivo, o
 * ['tmp' => ruta temporal, 'ext' => 'webp'|'jpg'|'png', 'subido' => bool, 'aviso' => ?string, 'bytes' => int].
 * Lanza ReglaNegocio con un mensaje claro si el archivo no sirve.
 */
function foto_preparar(?array $f): ?array
{
    if ($f === null || !isset($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    exigir(!in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true), 'La foto pesa más de 5 MB. Elige una más liviana.');
    exigir($f['error'] !== UPLOAD_ERR_PARTIAL, 'La foto no terminó de subirse. Vuelve a intentarlo.');
    if ($f['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Error de subida PHP código ' . $f['error']);   // fallo técnico (carpeta temporal, permisos…)
    }
    exigir(is_uploaded_file($f['tmp_name']), 'No se recibió la foto correctamente. Vuelve a elegirla.');
    $bytes = (int) filesize($f['tmp_name']);
    exigir($bytes > 0 && $bytes <= FOTO_MAX_BYTES, 'La foto pesa más de 5 MB. Elige una más liviana.');

    // Tipo REAL del contenido (un .exe renombrado a .jpg no pasa)
    $mime = extension_loaded('fileinfo') ? (string) (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) : '';
    $info = @getimagesize($f['tmp_name']);
    exigir($info !== false && isset(FOTO_TIPOS[$info['mime']]) && ($mime === '' || $mime === $info['mime']),
        'El archivo no es una imagen JPG, PNG o WEBP válida.');
    exigir($info[0] > 0 && $info[1] > 0 && $info[0] * $info[1] <= FOTO_MAX_PIXELES,
        'La imagen tiene demasiados píxeles (' . $info[0] . '×' . $info[1] . '). Usa una de menos de 25 megapíxeles.');
    $mime = $info['mime'];

    if (!gd_disponible()) {
        // El navegador ya la reduce a 600 px antes de enviarla; solo se avisa si llegó grande (navegador antiguo)
        $grande = max($info[0], $info[1]) > FOTO_LADO_MAX || $bytes > 3 * FOTO_OBJETIVO_BYTES;
        return ['tmp' => $f['tmp_name'], 'ext' => FOTO_TIPOS[$mime], 'subido' => true, 'bytes' => $bytes,
                'aviso' => !$grande ? null : 'La extensión GD de PHP no está activa: se guardó la foto original sin reducir (' . round($bytes / 1024) . ' KB). '
                         . 'Actívala en php.ini (extension=gd) y reinicia Apache.'];
    }
    return foto_reducir($f['tmp_name'], $mime, $info[0], $info[1]);
}

/** Redimensiona con GD a FOTO_LADO_MAX y comprime. Devuelve el mismo formato que foto_preparar(). */
function foto_reducir(string $ruta, string $mime, int $ancho, int $alto): array
{
    @ini_set('memory_limit', '256M');
    $origen = match ($mime) {
        'image/jpeg' => @imagecreatefromjpeg($ruta),
        'image/png'  => @imagecreatefrompng($ruta),
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($ruta) : false,
    };
    exigir($origen !== false, 'No se pudo leer la imagen: puede estar dañada. Prueba con otra.');

    // Fotos de celular: respetar la orientación EXIF
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($ruta);
        $giro = [3 => 180, 6 => 270, 8 => 90][(int) ($exif['Orientation'] ?? 1)] ?? 0;
        if ($giro) {
            $rotada = imagerotate($origen, $giro, 0);
            if ($rotada !== false) {
                imagedestroy($origen);
                $origen = $rotada;
                [$ancho, $alto] = [imagesx($origen), imagesy($origen)];
            }
        }
    }

    $escala = min(1, FOTO_LADO_MAX / max($ancho, $alto));
    $nw = max(1, (int) round($ancho * $escala));
    $nh = max(1, (int) round($alto * $escala));
    $usarWebp = function_exists('imagewebp');
    $destino = imagecreatetruecolor($nw, $nh);
    if ($usarWebp) {                       // WEBP conserva la transparencia de los PNG
        imagealphablending($destino, false);
        imagesavealpha($destino, true);
        imagefill($destino, 0, 0, imagecolorallocatealpha($destino, 255, 255, 255, 127));
    } else {                               // JPG no tiene transparencia: fondo blanco
        imagefill($destino, 0, 0, imagecolorallocate($destino, 255, 255, 255));
    }
    imagecopyresampled($destino, $origen, 0, 0, 0, 0, $nw, $nh, $ancho, $alto);
    imagedestroy($origen);

    $tmp = tempnam(sys_get_temp_dir(), 'sbfoto');
    foreach ([82, 72, 62, 52] as $calidad) {   // baja la calidad solo si hace falta para quedar cerca de 150 KB
        $ok = $usarWebp ? imagewebp($destino, $tmp, $calidad) : imagejpeg($destino, $tmp, $calidad);
        clearstatcache(true, $tmp);
        if (!$ok || filesize($tmp) <= FOTO_OBJETIVO_BYTES) {
            break;
        }
    }
    imagedestroy($destino);
    exigir($ok && filesize($tmp) > 0, 'No se pudo guardar la imagen reducida.');
    return ['tmp' => $tmp, 'ext' => $usarWebp ? 'webp' : 'jpg', 'subido' => false, 'bytes' => (int) filesize($tmp), 'aviso' => null];
}

/** Guarda la foto preparada como img/productos/{codigo}.{ext} y la registra en producto.foto (solo ADMIN) */
function foto_colocar(PDO $pdo, int $idAdmin, int $idProducto, array $prep): void
{
    exigir_admin($pdo, $idAdmin);
    $p = fila($pdo, 'SELECT codigo, foto FROM producto WHERE id_producto = ?', [$idProducto]);
    exigir($p !== null, 'El producto no existe.');
    $dir = foto_directorio();
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        throw new RuntimeException("No se pudo crear la carpeta $dir");
    }
    $nombre = $p['codigo'] . '.' . $prep['ext'];
    $final = $dir . '/' . $nombre;
    // Antes de guardar se borra toda versión anterior de este código (P014.webp, P014.jpg, P014.png…):
    // si no, una foto vieja con otra extensión quedaría huérfana en la carpeta.
    foto_borrar_versiones($dir, $p['codigo']);
    // El temporal reducido por GD nace con permisos 0600 (solo PHP lo lee): se COPIA (archivo nuevo) en lugar de renombrarlo
    $ok = $prep['subido'] ? move_uploaded_file($prep['tmp'], $final) : copy($prep['tmp'], $final);
    if (!$ok) {
        throw new RuntimeException("No se pudo guardar la foto en $final");
    }
    if (!$prep['subido']) {
        @unlink($prep['tmp']);
    }
    foto_permisos($final);
    if ($p['foto'] && $p['foto'] !== $nombre) {
        @unlink($dir . '/' . basename($p['foto']));   // la anterior tenía otra extensión
    }
    $pdo->prepare('UPDATE producto SET foto = ? WHERE id_producto = ?')->execute([$nombre, $idProducto]);
}

/**
 * Borra de la carpeta de fotos todos los archivos del código dado con extensión de imagen
 * (webp, jpg, jpeg, png, gif; sin importar mayúsculas: P014.JPG también). No toca otros archivos.
 */
function foto_borrar_versiones(string $dir, string $codigo): void
{
    foreach (scandir($dir) ?: [] as $archivo) {
        $info = pathinfo($archivo);
        if (isset($info['extension'])
            && strcasecmp($info['filename'], $codigo) === 0
            && in_array(strtolower($info['extension']), ['webp', 'jpg', 'jpeg', 'png', 'gif'], true)
            && is_file($dir . '/' . $archivo)) {
            @unlink($dir . '/' . $archivo);
        }
    }
}

/** Quita la foto del producto (borra el archivo) */
function foto_quitar(PDO $pdo, int $idAdmin, int $idProducto): void
{
    exigir_admin($pdo, $idAdmin);
    $foto = valor($pdo, 'SELECT foto FROM producto WHERE id_producto = ?', [$idProducto]);
    if ($foto) {
        @unlink(foto_directorio() . '/' . basename($foto));
    }
    $pdo->prepare('UPDATE producto SET foto = NULL WHERE id_producto = ?')->execute([$idProducto]);
}

/** Si cambió el código del producto, renombra su foto para que siga llamándose como el código */
function foto_seguir_codigo(PDO $pdo, int $idProducto): void
{
    $p = fila($pdo, 'SELECT codigo, foto FROM producto WHERE id_producto = ?', [$idProducto]);
    if (!$p || !$p['foto']) {
        return;
    }
    $ext = pathinfo($p['foto'], PATHINFO_EXTENSION);
    $nuevo = $p['codigo'] . '.' . $ext;
    if ($nuevo === $p['foto']) {
        return;
    }
    $dir = foto_directorio();
    if (is_file($dir . '/' . basename($p['foto']))) {
        foto_borrar_versiones($dir, $p['codigo']);   // fotos sueltas que ya tuviera el código nuevo
    }
    if (is_file($dir . '/' . basename($p['foto'])) && @rename($dir . '/' . basename($p['foto']), $dir . '/' . $nuevo)) {
        foto_permisos($dir . '/' . $nuevo);
        $pdo->prepare('UPDATE producto SET foto = ? WHERE id_producto = ?')->execute([$nuevo, $idProducto]);
    }
}

/**
 * Permisos para que Apache pueda servir la foto: 0644 (lectura para todos). Sin esto, en InfinityFree
 * las fotos guardadas por PHP respondían 403. La carpeta queda en 0755.
 */
function foto_permisos(string $archivo): void
{
    @chmod($archivo, 0644);
    @chmod(dirname($archivo), 0755);
    clearstatcache(true, $archivo);
}

/** Borra el temporal de una foto preparada que al final no se usó */
function foto_descartar(?array $prep): void
{
    if ($prep && !$prep['subido'] && is_file($prep['tmp'])) {
        @unlink($prep['tmp']);
    }
}

/** URL pública de la foto (con versión para que el navegador no muestre una vieja) o null si no hay */
function foto_url(?string $foto): ?string
{
    if (!$foto) {
        return null;
    }
    $f = foto_directorio() . '/' . basename($foto);
    return is_file($f) ? 'img/productos/' . rawurlencode(basename($foto)) . '?v=' . filemtime($f) : null;
}
