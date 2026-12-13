<?php
/**
 * FUNCIONALIDAD NUEVA: ficha del producto (foto grande, nombre, marca, precio, unidad y stock disponible).
 * Se abre desde JS con SB.abrirFicha(producto, acciones) (assets/js/ficha.js). La usan Productos y, en la Fase 6,
 * Nueva venta (con el botón «Agregar al carrito»). El producto debe traer los campos de datos_ficha().
 */
?>
<dialog class="modal ficha" id="modal-ficha" aria-labelledby="fi-nombre">
  <div class="modal-cab"><span class="modal-ico t-acento"><?= icono('box') ?></span><h2>Ficha del producto</h2>
    <button type="button" class="btn-icono" data-cerrar-modal aria-label="Cerrar"><?= icono('x') ?></button></div>
  <div class="modal-cuerpo ficha-cuerpo">
    <div id="fi-foto"></div>
    <div class="ficha-datos">
      <div id="fi-cat"></div>
      <h3 id="fi-nombre"></h3>
      <span class="prod-marca" id="fi-marca"></span>
      <div class="ficha-precio" id="fi-precio"></div>
      <small class="muted">Precio con IGV (18 %) incluido · <span id="fi-por"></span></small>
      <dl class="ficha-lista">
        <dt>Stock disponible</dt><dd id="fi-stock"></dd>
        <dt>Unidad</dt><dd id="fi-unidad"></dd>
        <dt>Código</dt><dd class="mono" id="fi-codigo"></dd>
      </dl>
    </div>
  </div>
  <div class="modal-pie" id="fi-pie">
    <span class="izq"><kbd>Esc</kbd> cerrar</span>
    <button type="button" class="btn btn-sec" data-cerrar-modal>Cerrar</button>
  </div>
</dialog>
