<?php
/**
 * Cerrar sesión. Regla del original: NO se puede salir con la caja abierta.
 * Solo por POST con token CSRF (un enlace no puede cerrar la sesión de nadie).
 */
require_once __DIR__ . '/includes/funciones.php';

$u = requerir_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirigir('index.php');
}
validar_post('index.php');

if (caja_abierta_de(db(), (int) $u['id_empleado']) !== null) {
    flash('error', 'No puedes cerrar sesión con tu caja abierta. Ve a "Mi caja", ciérrala y luego sal.');
    $volver = pagina_disponible('caja_mi.php') ? 'caja_mi.php' : 'index.php';
    redirigir($volver);
}

// Se borra el usuario, se cambia el id de sesión y se deja solo el aviso para la pantalla de login
session_regenerate_id(true);
$_SESSION = [];
flash('info', 'Cerraste sesión correctamente. ¡Hasta pronto!');
redirigir('login.php');
