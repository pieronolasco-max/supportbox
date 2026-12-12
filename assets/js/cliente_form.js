/* Formulario de cliente (modal reutilizable): el tipo de documento cambia el campo y su validación en vivo */
(function () {
  'use strict';
  const { $, $$ } = SB;
  const modal = $('#modal-cliente');
  if (!modal) return;
  const form = $('form', modal);
  const num = $('#cl-numero');
  const tipoActual = () => (form.querySelector('[name=tipo_documento]:checked') || {}).value || 'DNI';
  const lista = () => Object.values(SB.datos.clientes || {});

  // Documento válido según su tipo y no repetido (el servidor lo vuelve a comprobar)
  SB.validadores.documento = (el) => {
    const tipo = tipoActual();
    const m = SB.errorDocumento(tipo, el.value);
    if (m) return m;
    const id = Number(form.elements.id_cliente.value || 0);
    const n = el.value.replace(/\s+/g, '').toUpperCase();
    const otro = lista().find((c) => c.tipo_documento === tipo && c.numero_documento.toUpperCase() === n && c.id_cliente !== id);
    return otro ? 'Ya está registrado: ' + otro.nombre_razon_social + '.' : '';
  };

  function aplicarTipo() {
    const t = tipoActual();
    const d = SB.DOCS[t];
    num.maxLength = d.largo;
    num.inputMode = d.modo;
    num.placeholder = d.ejemplo;
    $('#cl-ayuda-doc').textContent = d.ayuda + '. Ejemplo: ' + d.ejemplo;
    $('#cl-etq-nombre').innerHTML = d.etiquetaNombre + ' <span class="req" aria-hidden="true">*</span>';
    $('#cl-nombre').dataset.msgRequerido = t === 'RUC' ? 'Escribe la razón social.' : 'Escribe el nombre del cliente.';
    if (num.value) { num.dataset.tocado = '1'; SB.validarCampo(num); }
  }
  $$('[name=tipo_documento]', form).forEach((r) => r.addEventListener('change', aplicarTipo));
  // DNI y RUC: solo dígitos mientras se escribe
  num.addEventListener('input', () => {
    if (tipoActual() !== 'CE') { const limpio = num.value.replace(/\D/g, ''); if (limpio !== num.value) num.value = limpio; }
  });

  /** Abre el modal. datos = cliente a editar o null; sugerido = texto buscado (si son dígitos, va al documento) */
  SB.abrirCliente = function (datos, sugerido) {
    SB.limpiarForm(form);
    form.elements.id_cliente.value = '';
    $('#mcl-titulo').textContent = datos ? 'Editar cliente' : 'Nuevo cliente';
    if (datos) SB.llenar(form, datos);
    else if (sugerido) {
      const s = sugerido.trim();
      if (/^\d+$/.test(s)) {
        SB.llenar(form, { tipo_documento: s.length === 11 ? 'RUC' : 'DNI', numero_documento: s });
      } else SB.llenar(form, { nombre_razon_social: s });
    }
    aplicarTipo();
    SB.abrirModal('modal-cliente');
    if (datos || !sugerido) num.focus(); else (/^\d+$/.test(sugerido.trim()) ? $('#cl-nombre') : num).focus();
  };

  document.addEventListener('sb:reabrir', (ev) => {
    if (ev.detail.modal !== 'modal-cliente') return;
    $('#mcl-titulo').textContent = ev.detail.valores.id_cliente ? 'Editar cliente' : 'Nuevo cliente';
    setTimeout(aplicarTipo, 0);
  });
  aplicarTipo();
})();
