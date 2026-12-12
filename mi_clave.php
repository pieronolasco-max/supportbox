<?php
/** Cambiar mi clave (el original tenía "Mi clave"): cualquier empleado, con su contraseña actual. */
require_once __DIR__ . '/includes/funciones.php';
require_once __DIR__ . '/app/personas.php';

$u = requerir_login();
$pdo = db();
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_post();
    $error = intentar(fn() => cambiar_mi_clave($pdo, $u['id_empleado'], (string) ($_POST['actual'] ?? ''),
        (string) ($_POST['nueva'] ?? ''), (string) ($_POST['confirmar'] ?? '')));
    if ($error === null) {
        flash('ok', 'Tu contraseña se cambió. Úsala la próxima vez que inicies sesión.');
        redirigir('index.php');
    }
}
$ojo = fn() => '<button type="button" class="ver-clave" aria-label="Mostrar contraseña" aria-pressed="false" data-tip="Mostrar contraseña" data-ico-ver="'
    . e(icono('eye')) . '" data-ico-ocultar="' . e(icono('eyeoff')) . '">' . icono('eye') . '</button>';

pagina_inicio($u, 'Cambiar mi clave', 'mi_clave', ['subtitulo' => 'Usa una contraseña que solo tú conozcas.']);
?>
<section class="tarjeta" style="max-width:560px">
  <?php if ($error): ?><div class="alerta alerta-error" role="alert"><?= icono('alert') ?><div><?= e($error) ?></div></div><?php endif; ?>
  <form method="post" data-validar autocomplete="off">
    <?= csrf_campo() ?>
    <input type="text" name="usuario" value="<?= e(valor($pdo, 'SELECT usuario FROM empleado WHERE id_empleado = ?', [$u['id_empleado']])) ?>" autocomplete="username" hidden>
    <div class="campo">
      <label for="actual">Contraseña actual <span class="req" aria-hidden="true">*</span></label>
      <div class="control con-boton control-clave"><?= icono('lock') ?><input type="password" id="actual" name="actual" required maxlength="40" autocomplete="current-password"
             data-msg-requerido="Escribe tu contraseña actual." data-sin-check data-autofoco><?= $ojo() ?></div>
      <small class="aviso-mayus" role="status"><?= icono('alert') ?> Bloq Mayús está activado</small>
    </div>
    <div class="campo" style="margin-top:1rem">
      <label for="nueva">Contraseña nueva <span class="req" aria-hidden="true">*</span></label>
      <div class="control con-boton control-clave"><?= icono('key') ?><input type="password" id="nueva" name="nueva" required minlength="6" maxlength="40" autocomplete="new-password"
             data-fuerza data-validador="distintaActual" data-msg-requerido="Escribe la contraseña nueva."><?= $ojo() ?></div>
      <small class="ayuda">De 6 a 40 caracteres. Mejor si mezcla letras, números y símbolos.</small>
    </div>
    <div class="campo" style="margin-top:1rem">
      <label for="confirmar">Repite la contraseña nueva <span class="req" aria-hidden="true">*</span></label>
      <div class="control control-clave"><?= icono('key') ?><input type="password" id="confirmar" name="confirmar" required maxlength="40" autocomplete="new-password"
             data-igual-a="#nueva" data-msg-igual="No coincide con la contraseña nueva." data-msg-requerido="Repite la contraseña nueva."></div>
    </div>
    <div class="form-acciones">
      <span class="izq"><kbd>Ctrl</kbd>+<kbd>Enter</kbd> guardar</span>
      <a class="btn btn-sec" href="index.php">Cancelar</a>
      <button type="submit" class="btn"><?= icono('check') ?> Cambiar contraseña</button>
    </div>
  </form>
</section>
<script>
  // La nueva no puede ser igual a la actual (el servidor también lo comprueba)
  document.addEventListener('DOMContentLoaded', () => {
    SB.validadores.distintaActual = (el) => el.value && el.value === document.getElementById('actual').value ? 'Debe ser distinta de la contraseña actual.' : '';
  });
</script>
<?php pagina_fin(); ?>
