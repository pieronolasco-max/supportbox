/* Empleados: búsqueda en vivo, crear/editar con reglas visibles y restablecer contraseña */
(function () {
  'use strict';
  const { $, $$ } = SB;
  const empleados = SB.datos.empleados || {};
  const yo = SB.datos.yo;
  const usuarios = (SB.datos.usuarios || []).map((x) => x.toLowerCase());
  const mEmp = $('#modal-empleado');
  const fEmp = $('form', mEmp);
  const rol = $('#e-rol');
  const rolFijo = $('#e-rol-fijo');

  SB.filtrarTabla({ filas: '#tabla tbody tr', input: '#buscar', contador: '#contador', vacio: '#sin-resultados', tabla: '#tabla-wrap' });

  SB.validadores.usuarioUnico = (el) => usuarios.includes(el.value.trim().toLowerCase()) ? 'El usuario «' + el.value.trim() + '» ya está en uso.' : '';
  // DNI repetido: aviso inmediato
  $('#e-dni').dataset.validador = 'dniUnico';
  SB.validadores.dniUnico = (el) => {
    const id = Number(fEmp.elements.id_empleado.value || 0);
    const o = Object.values(empleados).find((e) => e.dni === el.value && e.id_empleado !== id);
    return o ? 'Este DNI ya es de ' + o.nombres + ' ' + o.apellidos + '.' : '';
  };
  // Sugerir usuario a partir del nombre (nombre.apellido) mientras no se haya escrito uno
  const usuario = $('#e-usuario');
  const sugerir = () => {
    if (fEmp.elements.id_empleado.value || usuario.dataset.manual) return;
    const limpio = (t) => (t || '').trim().split(/\s+/)[0].toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]/g, '');
    const s = [limpio($('#e-nombres').value), limpio($('#e-apellidos').value)].filter(Boolean).join('.');
    usuario.value = s.slice(0, 30);
    $('#e-usuario-ayuda').textContent = s ? 'Sugerido a partir del nombre; puedes cambiarlo. No se podrá cambiar después.' : 'Con este nombre iniciará sesión. No se puede cambiar después.';
  };
  $('#e-nombres').addEventListener('input', sugerir);
  $('#e-apellidos').addEventListener('input', sugerir);
  usuario.addEventListener('input', (ev) => { if (ev.isTrusted) usuario.dataset.manual = '1'; });

  function modoEdicion(editar, esYo) {
    $('#me-titulo').textContent = editar ? 'Editar empleado' : 'Nuevo empleado';
    // Usuario y contraseña solo al crear (deshabilitados no se validan ni se envían)
    $$('.solo-crear', fEmp).forEach((c) => { c.hidden = editar; $$('input', c).forEach((i) => { i.disabled = editar; }); });
    rol.disabled = esYo;
    rolFijo.disabled = !esYo;
    $('#e-rol-ayuda').textContent = esYo ? 'No puedes cambiar tu propio rol (lo debe hacer otro administrador).' : '';
  }

  function abrirEmpleado(id) {
    SB.limpiarForm(fEmp);
    delete usuario.dataset.manual;
    $$('.fuerza', fEmp).forEach((m) => { m.hidden = true; });
    fEmp.elements.id_empleado.value = '';
    const e = id ? empleados[id] : null;
    modoEdicion(!!e, e && e.id_empleado === yo);
    if (e) { SB.llenar(fEmp, e); rolFijo.value = e.rol; }
    SB.abrirModal('modal-empleado');
  }
  $$('[data-nuevo-empleado]').forEach((b) => b.addEventListener('click', () => abrirEmpleado(0)));
  $$('[data-editar]').forEach((b) => b.addEventListener('click', () => abrirEmpleado(Number(b.dataset.editar))));
  SB.atajo('N', () => abrirEmpleado(0), 'Nuevo empleado', { enCampos: false });

  /* Restablecer contraseña */
  const fClave = $('#modal-clave form');
  function abrirClave(id) {
    SB.limpiarForm(fClave);
    $$('.fuerza', fClave).forEach((m) => { m.hidden = true; });
    const e = empleados[id];
    fClave.elements.id_empleado.value = id;
    $('#mc-quien').innerHTML = 'Nueva contraseña para <strong>' + SB.escapar(e.nombres + ' ' + e.apellidos) + '</strong> (usuario <span class="mono">' + SB.escapar(e.usuario) + '</span>).';
    SB.abrirModal('modal-clave');
  }
  $$('[data-clave]').forEach((b) => b.addEventListener('click', () => abrirClave(Number(b.dataset.clave))));

  document.addEventListener('sb:reabrir', (ev) => {
    const d = ev.detail;
    if (d.modal === 'modal-empleado') {
      const id = Number(d.valores.id_empleado || 0);
      modoEdicion(!!id, id === yo);
      if (id === yo) rolFijo.value = empleados[id].rol;
    }
    if (d.modal === 'modal-clave') setTimeout(() => abrirClaveTexto(Number(d.valores.id_empleado)), 0);
  });
  function abrirClaveTexto(id) {
    const e = empleados[id];
    if (e) $('#mc-quien').innerHTML = 'Nueva contraseña para <strong>' + SB.escapar(e.nombres + ' ' + e.apellidos) + '</strong>.';
  }
})();
