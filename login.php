<?php
require_once __DIR__ . '/includes/funciones.php';

if (usuario_actual() !== null) {
    redirigir('index.php');
}

$error = null;
$bloqueada = false;
$usuario = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_post('login.php');
    $usuario = trim((string) ($_POST['usuario'] ?? ''));
    try {
        $u = login(db(), $usuario, (string) ($_POST['clave'] ?? ''));
        abrir_sesion($u);
        flash('ok', '¡Hola, ' . explode(' ', $u['nombre'])[0] . '! Iniciaste sesión como ' . ($u['rol'] === 'ADMIN' ? 'administrador' : 'vendedor') . '.');
        // Vendedor: directo a Nueva venta (como el original); administrador: al inicio
        redirigir($u['rol'] === 'VENDEDOR' && pagina_disponible('venta_nueva.php') ? 'venta_nueva.php' : 'index.php');
    } catch (ReglaNegocio $e) {
        $error = $e->getMessage();
        $bloqueada = str_contains($error, 'bloque');
    } catch (Throwable $e) {
        error_log((string) $e);
        $error = 'Ocurrió un error inesperado.';
    }
}
$icoVer = icono('eye');
$icoOcultar = icono('eyeoff');
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Iniciar sesión · <?= e(APP_NOMBRE) ?></title>
<link rel="icon" href="assets/img/logo.svg" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('assets/css/estilos.css')) ?>">
</head>
<body>
<div id="barra-carga" aria-hidden="true"></div>
<div class="login">
  <section class="login-lado" aria-hidden="true">
    <div class="marca" style="padding:0">
      <img src="assets/img/logo.svg" alt="" width="40" height="40"><span><?= e(APP_NOMBRE) ?></span>
    </div>
    <div>
      <h2>Vende, cobra y cuadra tu caja sin complicaciones.</h2>
      <ul>
        <li><?= icono('cart') ?> Boletas y facturas con IGV incluido</li>
        <li><?= icono('cash') ?> Apertura y cierre de caja con control de diferencias</li>
        <li><?= icono('box') ?> Stock que se descuenta solo con cada venta</li>
        <li><?= icono('chart') ?> Reportes para el administrador</li>
      </ul>
    </div>
    <small style="color:#64748b">Sistema de ventas para minimarket</small>
  </section>

  <section class="login-form">
    <div class="login-caja">
      <img class="solo-movil" src="assets/img/logo.svg" alt="" width="44" height="44" style="margin-bottom:1rem">
      <h1>Iniciar sesión</h1>
      <p class="subtitulo" style="margin-bottom:1.5rem">Ingresa con el usuario que te dio el administrador.</p>

      <?php if ($error !== null): ?>
        <div class="alerta <?= $bloqueada ? 'alerta-aviso' : 'alerta-error' ?>" role="alert">
          <?= icono($bloqueada ? 'lock' : 'alert') ?><div><?= e($error) ?></div>
        </div>
      <?php endif; ?>

      <form method="post" action="login.php" data-validar autocomplete="on">
        <?= csrf_campo() ?>
        <div class="campo">
          <label for="usuario">Usuario <span class="req" aria-hidden="true">*</span></label>
          <div class="control">
            <?= icono('user') ?>
            <input type="text" id="usuario" name="usuario" value="<?= e($usuario) ?>" required maxlength="30"
                   autocomplete="username" autocapitalize="none" spellcheck="false"
                   data-msg-requerido="Escribe tu usuario."
                   pattern="[a-z0-9._]{4,30}" data-msg-patron="El usuario va en minúsculas, sin espacios ni tildes (4 a 30 caracteres)."
                   <?= $usuario === '' ? 'data-autofoco' : '' ?>>
          </div>
          <small class="ayuda">Ejemplo: admin, maria.lopez</small>
        </div>
        <div class="campo">
          <label for="clave">Contraseña <span class="req" aria-hidden="true">*</span></label>
          <div class="control con-boton control-clave">
            <?= icono('lock') ?>
            <input type="password" id="clave" name="clave" required maxlength="40" autocomplete="current-password"
                   data-msg-requerido="Escribe tu contraseña." data-sin-check <?= $usuario !== '' ? 'data-autofoco' : '' ?>>
            <button type="button" class="ver-clave" aria-label="Mostrar contraseña" aria-pressed="false" data-tip="Mostrar contraseña"
                    data-ico-ver="<?= e($icoVer) ?>" data-ico-ocultar="<?= e($icoOcultar) ?>"><?= $icoVer ?></button>
          </div>
          <small class="aviso-mayus" role="status"><?= icono('alert') ?> Bloq Mayús está activado</small>
        </div>
        <button type="submit" class="btn btn-grande btn-bloque">Ingresar</button>
      </form>

      <div class="alerta alerta-info" style="margin-top:1.5rem">
        <?= icono('info') ?>
        <div><strong>¿Olvidaste tu contraseña o se bloqueó tu cuenta?</strong><br>
          Pide a un administrador que la restablezca o desbloquee. Tras <?= (int) MAX_INTENTOS ?> intentos fallidos la cuenta se bloquea <?= (int) MINUTOS_BLOQUEO ?> minutos.</div>
      </div>
    </div>
  </section>
</div>
<div id="toasts" class="toasts" role="status" aria-live="polite"></div>
<script type="application/json" id="datos-pagina"><?= json_encode(['flashes' => tomar_flashes(), 'atajos' => [], 'atajosNav' => []], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="<?= e(asset('assets/js/app.js')) ?>"></script>
</body>
</html>
