<?php
/**
 * Modal "Nuevo / editar cliente". Se reutiliza en clientes.php y en Nueva venta (registrar sin salir).
 * Comportamiento en assets/js/cliente_form.js. Si $modalClienteAjax es true, el formulario se envía por fetch.
 */
$modalClienteAjax = $modalClienteAjax ?? false;
?>
<dialog class="modal ancho" id="modal-cliente" aria-labelledby="mcl-titulo">
  <form method="post" action="clientes.php" data-validar <?= $modalClienteAjax ? 'data-js' : '' ?>>
    <?= csrf_campo() ?>
    <input type="hidden" name="accion" value="guardar">
    <input type="hidden" name="id_cliente" value="">
    <div class="modal-cab"><span class="modal-ico t-acento"><?= icono('users') ?></span><h2 id="mcl-titulo">Nuevo cliente</h2>
      <button type="button" class="btn-icono" data-cerrar-modal aria-label="Cerrar"><?= icono('x') ?></button></div>
    <div class="modal-cuerpo">
      <div class="alerta alerta-error modal-error" role="alert" hidden></div>
      <div class="form-rejilla">
        <fieldset class="campo completo">
          <legend class="etiqueta">Tipo de documento <span class="req" aria-hidden="true">*</span></legend>
          <div class="segmentado tres">
            <label><input type="radio" name="tipo_documento" value="DNI" checked><span><strong>DNI</strong><small>Persona peruana · 8 dígitos</small></span></label>
            <label><input type="radio" name="tipo_documento" value="RUC"><span><strong>RUC</strong><small>Empresa o negocio · permite factura</small></span></label>
            <label><input type="radio" name="tipo_documento" value="CE"><span><strong>CE</strong><small>Carné de extranjería</small></span></label>
          </div>
        </fieldset>
        <div class="campo">
          <label for="cl-numero">Número de documento <span class="req" aria-hidden="true">*</span></label>
          <div class="control"><input type="text" id="cl-numero" name="numero_documento" required maxlength="8" inputmode="numeric" autocomplete="off"
                 data-validador="documento" data-msg-requerido="Escribe el número de documento."></div>
          <small class="ayuda" id="cl-ayuda-doc">8 dígitos. Ejemplo: 45871236</small>
        </div>
        <div class="campo">
          <label for="cl-telefono">Teléfono <span class="muted">(opcional)</span></label>
          <div class="control"><input type="tel" id="cl-telefono" name="telefono" maxlength="15" pattern="[0-9 +\-]{6,15}" autocomplete="off"
                 data-msg-patron="De 6 a 15 caracteres: números, espacios, + o -."></div>
          <small class="ayuda">Ejemplo: 987 654 321</small>
        </div>
        <div class="campo completo">
          <label for="cl-nombre" id="cl-etq-nombre">Nombres y apellidos <span class="req" aria-hidden="true">*</span></label>
          <div class="control"><input type="text" id="cl-nombre" name="nombre_razon_social" required minlength="2" maxlength="150" data-contador autocomplete="off"
                 data-msg-requerido="Escribe el nombre del cliente."></div>
        </div>
        <div class="campo completo">
          <label for="cl-direccion">Dirección <span class="muted">(opcional)</span></label>
          <div class="control"><input type="text" id="cl-direccion" name="direccion" maxlength="200" autocomplete="off"></div>
        </div>
      </div>
    </div>
    <div class="modal-pie">
      <span class="izq"><kbd>Ctrl</kbd>+<kbd>Enter</kbd> guardar</span>
      <button type="button" class="btn btn-sec" data-cerrar-modal>Cancelar</button>
      <button type="submit" class="btn"><?= icono('check') ?> Guardar cliente</button>
    </div>
  </form>
</dialog>
