<?php
/**
 * Empleados (solo ADMIN): crear, editar, activar/desactivar, desbloquear y restablecer clave.
 * Reglas: sin auto-cambio de rol ni auto-desactivación; usuario ^[a-z0-9._]{4,30}$; clave 6–40.
 */
require_once __DIR__ . '/includes/funciones.php';
require_once __DIR__ . '/app/personas.php';

$u = pagina_admin('Empleados', 'empleados');
$pdo = db();
$yo = (int) $u['id_empleado'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validar_post();
    $accion = $_POST['accion'] ?? '';
    $id = ($_POST['id_empleado'] ?? '') === '' ? null : (int) $_POST['id_empleado'];
    $nombre = $id ? (string) valor($pdo, "SELECT CONCAT(nombres, ' ', apellidos) FROM empleado WHERE id_empleado = ?", [$id]) : '';

    switch ($accion) {
        case 'guardar':
            if (($_POST['clave'] ?? '') !== ($_POST['clave2'] ?? '') && $id === null) {
                $error = 'La confirmación no coincide con la contraseña.';
            } else {
                $error = intentar(fn() => $id === null ? crear_empleado($pdo, $yo, $_POST) : editar_empleado($pdo, $yo, $id, $_POST));
            }
            if ($error === null) {
                flash('ok', $id === null ? 'Empleado creado. Ya puede iniciar sesión con su usuario y contraseña.' : 'Datos del empleado actualizados.');
                redirigir('empleados.php');
            }
            unset($_POST['clave'], $_POST['clave2']); // nunca se devuelven contraseñas a la página
            reabrir_modal('modal-empleado', $_POST, $error);
            break;
        case 'clave':
            $error = ($_POST['clave'] ?? '') !== ($_POST['clave2'] ?? '') ? 'La confirmación no coincide con la contraseña.'
                : intentar(fn() => restablecer_clave($pdo, $yo, (int) $id, (string) $_POST['clave']));
            if ($error === null) {
                flash('ok', "Contraseña de $nombre restablecida. Entrégasela en persona; su cuenta quedó desbloqueada.");
                redirigir('empleados.php');
            }
            reabrir_modal('modal-clave', ['id_empleado' => $id], $error);
            break;
        case 'desbloquear':
            $error = intentar(fn() => desbloquear_empleado($pdo, $yo, (int) $id));
            flash($error === null ? 'ok' : 'error', $error ?? "Cuenta de $nombre desbloqueada: ya puede intentar iniciar sesión.");
            redirigir('empleados.php');
        case 'estado':
            $estado = ($_POST['estado'] ?? '') === 'A' ? 'A' : 'I';
            $error = intentar(fn() => cambiar_estado_empleado($pdo, $yo, (int) $id, $estado));
            flash($error === null ? 'ok' : 'error', $error ?? ($estado === 'A' ? "$nombre puede volver a ingresar al sistema." : "$nombre ya no podrá iniciar sesión."));
            redirigir('empleados.php');
    }
}

$empleados = $pdo->query("SELECT e.id_empleado, e.dni, e.nombres, e.apellidos, e.telefono, e.usuario, e.rol, e.estado,
                                 e.intentos_fallidos, e.bloqueado_hasta, (e.bloqueado_hasta > NOW()) AS bloqueado,
                                 (SELECT MAX(fecha) FROM acceso_log a WHERE a.id_empleado = e.id_empleado AND a.resultado = 'EXITO') AS ultimo_acceso,
                                 EXISTS(SELECT 1 FROM caja c WHERE c.id_empleado = e.id_empleado AND c.estado = 'ABIERTA') AS caja_abierta
                            FROM empleado e ORDER BY e.estado, e.rol, e.nombres")->fetchAll();
$paraJs = [];
$usuarios = [];
foreach ($empleados as $e) {
    $usuarios[] = $e['usuario'];
    $paraJs[(int) $e['id_empleado']] = [
        'id_empleado' => (int) $e['id_empleado'], 'dni' => $e['dni'], 'nombres' => $e['nombres'], 'apellidos' => $e['apellidos'],
        'telefono' => $e['telefono'] ?? '', 'usuario' => $e['usuario'], 'rol' => $e['rol'],
    ];
}

pagina_inicio($u, 'Empleados', 'empleados', [
    'subtitulo' => 'Personal con acceso al sistema y su rol.',
    'acciones'  => '<button type="button" class="btn" data-nuevo-empleado>' . icono('plus') . ' Nuevo empleado <kbd class="kbd-btn">N</kbd></button>',
    'atajos'    => [['tecla' => 'N', 'texto' => 'Nuevo empleado']],
]);
?>
<section class="tarjeta">
  <div class="barra-filtros">
    <div class="control buscador">
      <?= icono('search') ?>
      <input type="search" id="buscar" placeholder="Buscar por nombre, usuario o DNI…" aria-label="Buscar empleado" data-buscar autocomplete="off">
    </div>
    <span class="muted" id="contador" aria-live="polite"></span>
  </div>
  <div class="tabla-wrap" id="tabla-wrap">
    <table class="tabla apilable" id="tabla">
      <thead><tr><th>Empleado</th><th>Usuario</th><th>Rol</th><th>Acceso</th><th>Estado</th><th class="acciones">Acciones</th></tr></thead>
      <tbody>
      <?php foreach ($empleados as $e):
          $id = (int) $e['id_empleado']; $activo = $e['estado'] === 'A'; $soyYo = $id === $yo;
          $nombre = $e['nombres'] . ' ' . $e['apellidos']; ?>
        <tr class="<?= $activo ? '' : 'inactivo' ?>" data-texto="<?= e($nombre . ' ' . $e['usuario'] . ' ' . $e['dni']) ?>">
          <td class="col-nombre"><strong><?= e($nombre) ?></strong> <?= $soyYo ? chip('Tú', 'info') : '' ?>
            <small class="muted bloque">DNI <?= e($e['dni']) ?><?= $e['telefono'] ? ' · ' . e($e['telefono']) : '' ?></small></td>
          <td class="mono"><?= e($e['usuario']) ?></td>
          <td><?= $e['rol'] === 'ADMIN' ? chip('Administrador', 'info', 'shield') : chip('Vendedor', 'neutro', 'user') ?></td>
          <td>
            <?php if ($e['bloqueado']): ?>
              <span data-tip="Se bloqueó tras <?= (int) MAX_INTENTOS ?> contraseñas incorrectas. Se libera sola a las <?= e(date('H:i', strtotime($e['bloqueado_hasta']))) ?> o puedes desbloquearla ya."><?= chip('Bloqueada hasta ' . date('H:i', strtotime($e['bloqueado_hasta'])), 'error', 'lock') ?></span>
            <?php elseif ((int) $e['intentos_fallidos'] > 0): ?>
              <span data-tip="Contraseñas incorrectas seguidas. Al llegar a <?= (int) MAX_INTENTOS ?> la cuenta se bloquea <?= (int) MINUTOS_BLOQUEO ?> min."><?= chip((int) $e['intentos_fallidos'] . ' intento(s) fallido(s)', 'aviso', 'alert') ?></span>
            <?php else: ?>
              <span class="muted"><?= $e['ultimo_acceso'] ? 'Último ingreso: ' . e(fecha_fmt($e['ultimo_acceso'])) : 'Nunca ingresó' ?></span>
            <?php endif; ?>
            <?= $e['caja_abierta'] ? ' ' . chip('Caja abierta', 'ok', 'cash') : '' ?>
          </td>
          <td><?= $activo ? chip('Activo', 'ok', 'check') : chip('Inactivo', 'neutro', 'ban') ?></td>
          <td class="acciones">
            <button type="button" class="btn-icono" data-editar="<?= $id ?>" aria-label="Editar <?= e($nombre) ?>" data-tip="Editar datos y rol" data-tip-lado="abajo-izq"><?= icono('edit') ?></button>
            <?php if (!$soyYo): ?>
              <button type="button" class="btn-icono" data-clave="<?= $id ?>" aria-label="Restablecer contraseña de <?= e($nombre) ?>" data-tip="Restablecer contraseña" data-tip-lado="abajo-izq"><?= icono('key') ?></button>
            <?php else: ?>
              <a class="btn-icono" href="mi_clave.php" aria-label="Cambiar mi contraseña" data-tip="Tu contraseña se cambia en «Cambiar mi clave»" data-tip-lado="abajo-izq"><?= icono('key') ?></a>
            <?php endif; ?>
            <?php if ($e['bloqueado'] || (int) $e['intentos_fallidos'] > 0): ?>
              <form method="post" class="en-linea" data-confirm="Se borrarán los intentos fallidos de <?= e($nombre) ?> y podrá volver a intentar iniciar sesión."
                    data-confirm-titulo="¿Desbloquear cuenta?" data-confirm-ok="Sí, desbloquear">
                <?= csrf_campo() ?><input type="hidden" name="accion" value="desbloquear"><input type="hidden" name="id_empleado" value="<?= $id ?>">
                <button type="submit" class="btn-icono" aria-label="Desbloquear a <?= e($nombre) ?>" data-tip="Desbloquear cuenta" data-tip-lado="abajo-izq"><?= icono('unlock') ?></button>
              </form>
            <?php endif; ?>
            <?php if ($soyYo): ?>
              <span class="btn-icono" aria-disabled="true" style="opacity:.35" data-tip="No puedes desactivarte a ti mismo" data-tip-lado="abajo-izq"><?= icono('power') ?></span>
            <?php else: ?>
              <form method="post" class="en-linea"
                    data-confirm="<?= $activo ? e($nombre) . ' no podrá iniciar sesión. Sus ventas y cajas anteriores se conservan.' : e($nombre) . ' podrá volver a iniciar sesión.' ?>"
                    data-confirm-titulo="<?= $activo ? '¿Desactivar empleado?' : '¿Activar empleado?' ?>" data-confirm-ok="<?= $activo ? 'Sí, desactivar' : 'Sí, activar' ?>"
                    data-confirm-tipo="<?= $activo ? 'peligro' : 'normal' ?>">
                <?= csrf_campo() ?><input type="hidden" name="accion" value="estado"><input type="hidden" name="id_empleado" value="<?= $id ?>">
                <input type="hidden" name="estado" value="<?= $activo ? 'I' : 'A' ?>">
                <button type="submit" class="btn-icono" aria-label="<?= $activo ? 'Desactivar' : 'Activar' ?> a <?= e($nombre) ?>" data-tip="<?= $activo ? 'Desactivar' : 'Activar' ?>" data-tip-lado="abajo-izq"><?= icono('power') ?></button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div id="sin-resultados" hidden><?= estado_vacio('search', 'Ningún empleado coincide', 'Revisa lo escrito o borra la búsqueda.') ?></div>
</section>

<!-- Crear / editar empleado -->
<dialog class="modal ancho" id="modal-empleado" aria-labelledby="me-titulo">
  <form method="post" data-validar autocomplete="off">
    <?= csrf_campo() ?>
    <input type="hidden" name="accion" value="guardar">
    <input type="hidden" name="id_empleado" value="">
    <input type="hidden" name="rol" value="" id="e-rol-fijo" disabled>
    <div class="modal-cab"><span class="modal-ico t-acento"><?= icono('badge') ?></span><h2 id="me-titulo">Nuevo empleado</h2>
      <button type="button" class="btn-icono" data-cerrar-modal aria-label="Cerrar"><?= icono('x') ?></button></div>
    <div class="modal-cuerpo">
      <div class="alerta alerta-error modal-error" role="alert" hidden></div>
      <div class="form-rejilla">
        <div class="campo">
          <label for="e-nombres">Nombres <span class="req" aria-hidden="true">*</span></label>
          <div class="control"><input type="text" id="e-nombres" name="nombres" required minlength="2" maxlength="80" data-msg-requerido="Escribe los nombres."></div>
        </div>
        <div class="campo">
          <label for="e-apellidos">Apellidos <span class="req" aria-hidden="true">*</span></label>
          <div class="control"><input type="text" id="e-apellidos" name="apellidos" required minlength="2" maxlength="80" data-msg-requerido="Escribe los apellidos."></div>
        </div>
        <div class="campo">
          <label for="e-dni">DNI <span class="req" aria-hidden="true">*</span></label>
          <div class="control"><input type="text" id="e-dni" name="dni" required maxlength="8" inputmode="numeric" pattern="\d{8}"
                 data-msg-patron="El DNI tiene exactamente 8 dígitos." data-msg-requerido="Escribe el DNI." data-solo-digitos></div>
        </div>
        <div class="campo">
          <label for="e-telefono">Teléfono <span class="muted">(opcional)</span></label>
          <div class="control"><input type="tel" id="e-telefono" name="telefono" maxlength="15" pattern="[0-9 +\-]{6,15}" data-msg-patron="De 6 a 15 caracteres: números, espacios, + o -."></div>
        </div>
        <div class="campo completo">
          <label for="e-rol">Rol <span class="req" aria-hidden="true">*</span> <?= ayuda_tip('Vendedor: vende, abre/cierra su caja, registra clientes y ve sus ventas. Administrador: además gestiona catálogo, empleados, anulaciones y reportes.') ?></label>
          <select id="e-rol" name="rol" required data-msg-requerido="Elige el rol.">
            <option value="VENDEDOR">Vendedor</option>
            <option value="ADMIN">Administrador</option>
          </select>
          <small class="ayuda" id="e-rol-ayuda"></small>
        </div>
        <div class="campo completo solo-crear">
          <label for="e-usuario">Usuario <span class="req" aria-hidden="true">*</span></label>
          <div class="control"><?= icono('user') ?><input type="text" id="e-usuario" name="usuario" required maxlength="30" pattern="[a-z0-9._]{4,30}" autocapitalize="none" spellcheck="false"
                 data-msg-patron="De 4 a 30 caracteres: minúsculas sin tilde, números, punto o guion bajo." data-msg-requerido="Escribe el usuario." data-validador="usuarioUnico"></div>
          <small class="ayuda" id="e-usuario-ayuda">Con este nombre iniciará sesión. No se puede cambiar después.</small>
        </div>
        <div class="campo solo-crear">
          <label for="e-clave">Contraseña <span class="req" aria-hidden="true">*</span></label>
          <div class="control con-boton control-clave"><?= icono('lock') ?><input type="password" id="e-clave" name="clave" required minlength="6" maxlength="40" autocomplete="new-password" data-fuerza
                 data-msg-requerido="Escribe una contraseña.">
            <button type="button" class="ver-clave" aria-label="Mostrar contraseña" aria-pressed="false" data-tip="Mostrar contraseña" data-ico-ver="<?= e(icono('eye')) ?>" data-ico-ocultar="<?= e(icono('eyeoff')) ?>"><?= icono('eye') ?></button></div>
          <small class="aviso-mayus" role="status"><?= icono('alert') ?> Bloq Mayús está activado</small>
          <small class="ayuda">De 6 a 40 caracteres. <button type="button" class="enlace" data-generar-clave="#e-clave" data-confirmar="#e-clave2">Generar una</button></small>
        </div>
        <div class="campo solo-crear">
          <label for="e-clave2">Repite la contraseña <span class="req" aria-hidden="true">*</span></label>
          <div class="control control-clave"><?= icono('lock') ?><input type="password" id="e-clave2" name="clave2" required maxlength="40" autocomplete="new-password"
                 data-igual-a="#e-clave" data-msg-igual="No coincide con la contraseña." data-msg-requerido="Repite la contraseña."></div>
        </div>
      </div>
    </div>
    <div class="modal-pie">
      <span class="izq"><kbd>Ctrl</kbd>+<kbd>Enter</kbd> guardar</span>
      <button type="button" class="btn btn-sec" data-cerrar-modal>Cancelar</button>
      <button type="submit" class="btn"><?= icono('check') ?> Guardar</button>
    </div>
  </form>
</dialog>

<!-- Restablecer contraseña -->
<dialog class="modal" id="modal-clave" aria-labelledby="mc-titulo">
  <form method="post" data-validar autocomplete="off">
    <?= csrf_campo() ?>
    <input type="hidden" name="accion" value="clave">
    <input type="hidden" name="id_empleado" value="">
    <div class="modal-cab"><span class="modal-ico t-aviso"><?= icono('key') ?></span><h2 id="mc-titulo">Restablecer contraseña</h2>
      <button type="button" class="btn-icono" data-cerrar-modal aria-label="Cerrar"><?= icono('x') ?></button></div>
    <div class="modal-cuerpo">
      <div class="alerta alerta-error modal-error" role="alert" hidden></div>
      <p id="mc-quien"></p>
      <div class="campo">
        <label for="r-clave">Contraseña nueva <span class="req" aria-hidden="true">*</span></label>
        <div class="control con-boton control-clave"><?= icono('lock') ?><input type="password" id="r-clave" name="clave" required minlength="6" maxlength="40" autocomplete="new-password" data-fuerza
               data-msg-requerido="Escribe la contraseña nueva.">
          <button type="button" class="ver-clave" aria-label="Mostrar contraseña" aria-pressed="false" data-tip="Mostrar contraseña" data-ico-ver="<?= e(icono('eye')) ?>" data-ico-ocultar="<?= e(icono('eyeoff')) ?>"><?= icono('eye') ?></button></div>
        <small class="ayuda">De 6 a 40 caracteres. <button type="button" class="enlace" data-generar-clave="#r-clave" data-confirmar="#r-clave2">Generar una</button></small>
      </div>
      <div class="campo">
        <label for="r-clave2">Repite la contraseña <span class="req" aria-hidden="true">*</span></label>
        <div class="control control-clave"><?= icono('lock') ?><input type="password" id="r-clave2" name="clave2" required maxlength="40" autocomplete="new-password"
               data-igual-a="#r-clave" data-msg-igual="No coincide con la contraseña." data-msg-requerido="Repite la contraseña."></div>
      </div>
      <div class="alerta alerta-info" style="margin:0"><?= icono('info') ?><div>También se desbloquea la cuenta. Entrega la contraseña en persona y pídele que la cambie en «Cambiar mi clave».</div></div>
    </div>
    <div class="modal-pie">
      <button type="button" class="btn btn-sec" data-cerrar-modal>Cancelar</button>
      <button type="submit" class="btn"><?= icono('check') ?> Restablecer</button>
    </div>
  </form>
</dialog>

<?php pagina_fin(['assets/js/empleados.js'], ['empleados' => $paraJs, 'usuarios' => $usuarios, 'yo' => $yo]); ?>
