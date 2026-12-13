<?php
/**
 * Formulario oculto para anular una venta (solo ADMIN). Lo completa assets/js/anular.js tras pedir el motivo
 * en una ventana de confirmación; lo procesa venta_ver.php con anular_venta() (motivo obligatorio, máx. 200).
 * $volver (opcional): a qué listado regresar después.
 */
?>
<form method="post" action="venta_ver.php" id="form-anular" hidden data-js>
  <?= csrf_campo() ?>
  <input type="hidden" name="accion" value="anular">
  <input type="hidden" name="id_venta" value="">
  <input type="hidden" name="motivo" value="">
  <input type="hidden" name="volver" value="<?= e($volver ?? '') ?>">
</form>
