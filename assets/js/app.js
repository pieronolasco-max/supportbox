/* =====================================================================
   supportBox · comportamiento común de la interfaz (sin librerías)
   - Toasts de éxito/error          SB.toast('Guardado', 'ok')
   - Modal de confirmación propio   await SB.confirmar({...})  ·  <form data-confirm="¿Seguro?">
   - Indicadores de carga           botón con spinner al enviar, barra superior al navegar
   - Validación en tiempo real      <form data-validar> + atributos HTML (required, pattern, min, maxlength…)
   - Atajos de teclado              ? F1 F2 F4 / Esc Ctrl+Enter  ·  SB.atajo('F8', fn, 'Cobrar')
   Las validaciones del navegador son comodidad: las reales están en PHP.
   ===================================================================== */
(function () {
  'use strict';

  const SB = (window.SB = window.SB || {});
  const $ = (sel, ctx = document) => ctx.querySelector(sel);
  const $$ = (sel, ctx = document) => Array.from(ctx.querySelectorAll(sel));
  SB.$ = $; SB.$$ = $$;

  let datos = { flashes: [], atajos: [], atajosNav: {} };
  try { datos = Object.assign(datos, JSON.parse(($('#datos-pagina') || {}).textContent || '{}')); } catch (e) { /* sin datos */ }
  SB.datos = datos;
  SB.csrf = ($('meta[name="csrf"]') || {}).content || '';

  /* ---------------- Utilidades ---------------- */
  const ICONOS = {
    check: '<path d="M20 6 9 17l-5-5"/>',
    x: '<path d="M18 6 6 18M6 6l12 12"/>',
    alert: '<path d="M12 3 2 21h20z"/><path d="M12 10v4M12 18h.01"/>',
    info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7h.01"/>',
    help: '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.7v.5M12 17h.01"/>',
    keyboard: '<rect x="2" y="6" width="20" height="12" rx="2"/><path d="M6 10h.01M10 10h.01M14 10h.01M18 10h.01M7 14h10"/>',
    trash: '<path d="M3 6h18M8 6V4h8v2M6 6l1 15h10l1-15"/>',
    plus: '<path d="M12 5v14M5 12h14"/>',
    minus: '<path d="M5 12h14"/>',
    edit: '<path d="M4 20h4L20 8l-4-4L4 16z"/>',
    clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    cart: '<circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l2.7 12.4a1 1 0 0 0 1 .8h9.6a1 1 0 0 0 1-.8L21 7H6"/>'
  };
  SB.icono = (n) => '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (ICONOS[n] || ICONOS.info) + '</svg>';
  SB.escapar = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  SB.soles = (n) => 'S/ ' + (Math.round((Number(n) || 0) * 100) / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  SB.debounce = (fn, ms = 250) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };
  const enCampoDeTexto = (el) => el && (el.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName));

  /* ---------------- Toasts ---------------- */
  const TITULOS = { ok: 'Listo', error: 'No se pudo completar', aviso: 'Atención', info: 'Información' };
  const ICONO_TIPO = { ok: 'check', error: 'x', aviso: 'alert', info: 'info' };
  const DURACION = { ok: 5000, info: 5000, aviso: 6500, error: 9000 };

  SB.toast = function (mensaje, tipo = 'ok', opc = {}) {
    const cont = $('#toasts') || document.body.appendChild(Object.assign(document.createElement('div'), { id: 'toasts', className: 'toasts' }));
    const dur = opc.duracion ?? DURACION[tipo] ?? 5000;
    const t = document.createElement('div');
    t.className = 'toast toast-' + tipo;
    t.setAttribute('role', tipo === 'error' ? 'alert' : 'status');
    t.innerHTML = '<span class="toast-ico">' + SB.icono(ICONO_TIPO[tipo] || 'info') + '</span>' +
      '<div class="toast-cuerpo"><strong>' + SB.escapar(opc.titulo || TITULOS[tipo] || '') + '</strong>' + SB.escapar(mensaje) + '</div>' +
      '<button type="button" class="toast-cerrar" aria-label="Cerrar aviso">' + SB.icono('x') + '</button>' +
      '<span class="toast-tiempo" style="animation-duration:' + dur + 'ms"></span>';
    const cerrar = () => { if (!t.isConnected) return; t.classList.add('sale'); setTimeout(() => t.remove(), 200); };
    t.querySelector('.toast-cerrar').addEventListener('click', cerrar);
    t.querySelector('.toast-tiempo').addEventListener('animationend', cerrar);
    cont.appendChild(t);
    while (cont.children.length > 4) cont.firstElementChild.remove();
    // Los <dialog> abiertos están en la "capa superior": el contenedor de avisos se vuelve a mostrar
    // como popover para quedar por encima de ellos (si el navegador no lo soporta, queda como antes)
    if (cont.showPopover) {
      if (!cont.hasAttribute('popover')) cont.setAttribute('popover', 'manual');
      try { if (cont.matches(':popover-open')) cont.hidePopover(); cont.showPopover(); } catch (e) { /* sin soporte */ }
    }
    return cerrar;
  };

  /* ---------------- Modal de confirmación propio ---------------- */
  /**
   * SB.confirmar({titulo, mensaje, ok, cancelar, tipo: 'peligro'|'normal', pedirTexto: {etiqueta, max, requerido, ayuda}})
   * Devuelve una promesa: false si cancela; true (o el texto escrito si se pidió texto) si confirma.
   */
  SB.confirmar = function (opc = {}) {
    return new Promise((resolver) => {
      const peligro = opc.tipo === 'peligro';
      const d = document.createElement('dialog');
      d.className = 'modal';
      d.setAttribute('aria-labelledby', 'modal-titulo');
      const pt = opc.pedirTexto;
      d.innerHTML =
        '<form method="dialog" novalidate>' +
        '<div class="modal-cab"><span class="modal-ico ' + (peligro ? 't-error' : 't-acento') + '">' + SB.icono(peligro ? 'alert' : 'help') + '</span>' +
        '<h2 id="modal-titulo">' + SB.escapar(opc.titulo || '¿Confirmas esta acción?') + '</h2></div>' +
        '<div class="modal-cuerpo"><p>' + SB.escapar(opc.mensaje || '') + '</p>' +
        (pt ? '<div class="campo"><label for="modal-texto">' + SB.escapar(pt.etiqueta || 'Detalle') + (pt.requerido ? ' <span class="req">*</span>' : '') + '</label>' +
              '<textarea id="modal-texto" maxlength="' + (pt.max || 200) + '" data-contador></textarea>' +
              (pt.ayuda ? '<small class="ayuda">' + SB.escapar(pt.ayuda) + '</small>' : '') +
              '<small class="msg">' + SB.icono('alert') + '<span></span></small></div>' : '') +
        '</div>' +
        '<div class="modal-pie"><span class="izq"><kbd>Esc</kbd> cancelar</span>' +
        '<button type="button" class="btn btn-sec" data-accion="no">' + SB.escapar(opc.cancelar || 'Cancelar') + '</button>' +
        '<button type="submit" class="btn ' + (peligro ? 'btn-peligro' : '') + '" data-accion="si">' + SB.escapar(opc.ok || 'Confirmar') + '</button></div>' +
        '</form>';
      document.body.appendChild(d);
      let respuesta = false;
      const texto = $('#modal-texto', d);
      if (texto) prepararContador(texto);
      $('[data-accion="no"]', d).addEventListener('click', () => d.close());
      $('form', d).addEventListener('submit', (ev) => {
        if (texto) {
          const v = texto.value.trim();
          const campo = texto.closest('.campo');
          if (pt.requerido && v === '') {
            ev.preventDefault();
            campo.classList.add('invalido');
            $('.msg span', campo).textContent = 'Este dato es obligatorio para continuar.';
            texto.focus();
            return;
          }
          respuesta = v;
        } else {
          respuesta = true;
        }
      });
      if (texto) texto.addEventListener('input', () => texto.closest('.campo').classList.remove('invalido'));
      d.addEventListener('close', () => { d.remove(); resolver(respuesta); });
      d.showModal();
      // En acciones peligrosas el foco empieza en "Cancelar" para evitar confirmar por accidente con Enter
      (texto || (peligro ? $('[data-accion="no"]', d) : $('[data-accion="si"]', d))).focus();
    });
  };

  /* ---------------- Modales de la página: data-abrir-modal="id" / data-cerrar-modal ---------------- */
  SB.abrirModal = (id) => { const d = document.getElementById(id); if (d && !d.open) { d.showModal(); const f = $('[autofocus], input:not([type=hidden]), select, textarea', d); if (f) f.focus(); } return d; };
  SB.cerrarModal = (id) => { const d = typeof id === 'string' ? document.getElementById(id) : id; if (d && d.open) d.close(); };
  document.addEventListener('click', (ev) => {
    const a = ev.target.closest('[data-abrir-modal]');
    if (a) { ev.preventDefault(); SB.abrirModal(a.dataset.abrirModal); return; }
    const c = ev.target.closest('[data-cerrar-modal]');
    if (c) { ev.preventDefault(); SB.cerrarModal(c.closest('dialog')); }
  });
  // Clic en el fondo oscuro cierra el modal
  document.addEventListener('mousedown', (ev) => { if (ev.target.tagName === 'DIALOG' && ev.target.classList.contains('modal')) ev.target.close(); });

  /* ---------------- Indicadores de carga ---------------- */
  const barra = () => $('#barra-carga');
  SB.cargaGlobal = (activa) => { const b = barra(); if (b) b.classList.toggle('activa', !!activa); };
  SB.cargando = (btn, activo) => {
    if (!btn) return;
    btn.classList.toggle('cargando', !!activo);
    btn.disabled = !!activo;
    btn.setAttribute('aria-busy', activo ? 'true' : 'false');
  };
  window.addEventListener('pageshow', () => { SB.cargaGlobal(false); $$('.btn.cargando').forEach((b) => SB.cargando(b, false)); });
  document.addEventListener('click', (ev) => {
    const a = ev.target.closest('a[href]');
    if (!a || ev.defaultPrevented || ev.button !== 0 || ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.altKey) return;
    const href = a.getAttribute('href');
    if (!href || href.startsWith('#') || href.startsWith('javascript:') || a.target || a.hasAttribute('download')) return;
    if (a.origin !== location.origin) return;
    SB.cargaGlobal(true);
  });

  /** fetch que devuelve JSON, muestra la barra de carga y convierte fallos de red en un mensaje claro */
  SB.fetchJSON = async function (url, opc = {}) {
    SB.cargaGlobal(true);
    try {
      const r = await fetch(url, Object.assign({ headers: { 'Accept': 'application/json', 'X-CSRF': SB.csrf }, credentials: 'same-origin' }, opc));
      if (r.status === 401 || r.redirected) throw new Error('Tu sesión terminó. Vuelve a iniciar sesión.');
      const j = await r.json().catch(() => { throw new Error('El servidor respondió algo inesperado. Intenta de nuevo.'); });
      return j;
    } catch (e) {
      if (e instanceof TypeError) throw new Error('No hay conexión con el servidor. Revisa que XAMPP esté encendido.');
      throw e;
    } finally {
      SB.cargaGlobal(false);
    }
  };

  /* ---------------- Validación en tiempo real ---------------- */
  function decimalesDe(step) { const s = String(step); return s.includes('.') ? s.split('.')[1].length : 0; }

  /** Validadores propios: data-validador="nombre"  ->  SB.validadores.nombre(el) devuelve '' si está bien o el mensaje */
  SB.validadores = SB.validadores || {};

  SB.mensajeDe = function (el) {
    const v = el.validity;
    const d = el.dataset;
    el.setCustomValidity('');
    if (d.validador && SB.validadores[d.validador] && el.value !== '') {
      const m = SB.validadores[d.validador](el);
      if (m) { el.setCustomValidity(m); return m; }
    }
    if (d.igualA && el.value !== '') {
      const otro = $(d.igualA);
      if (otro && otro.value !== el.value) { const m = d.msgIgual || 'No coincide.'; el.setCustomValidity(m); return m; }
    }
    if (v.valid) return '';
    if (v.valueMissing) return d.msgRequerido || (el.tagName === 'SELECT' ? 'Elige una opción.' : 'Este campo es obligatorio.');
    if (v.badInput) return 'Escribe un número válido (usa punto para decimales).';
    if (v.patternMismatch) return d.msgPatron || 'El formato no es válido.';
    if (v.tooShort) return 'Debe tener al menos ' + el.minLength + ' caracteres (llevas ' + el.value.length + ').';
    if (v.tooLong) return 'Máximo ' + el.maxLength + ' caracteres.';
    if (v.rangeUnderflow) return d.msgMin || ('El valor mínimo es ' + el.min + '.');
    if (v.rangeOverflow) return d.msgMax || ('El valor máximo es ' + el.max + '.');
    if (v.stepMismatch) {
      const dec = decimalesDe(el.step);
      return d.msgStep || (dec === 0 ? 'Solo se admiten números enteros.' : 'Usa como máximo ' + dec + ' decimales.');
    }
    if (v.typeMismatch) return 'El formato no es válido.';
    return el.validationMessage || 'Revisa este dato.';
  };

  SB.validarCampo = function (el, mostrar = true) {
    if (el.type === 'file') return true;   // los archivos (foto) los valida el JS de su página
    const campo = el.closest('.campo');
    const msg = SB.mensajeDe(el);
    if (!campo || !mostrar) return msg === '';
    let caja = $('.msg', campo);
    if (!caja) {
      caja = document.createElement('small');
      caja.className = 'msg';
      caja.innerHTML = SB.icono('alert') + '<span></span>';
      campo.appendChild(caja);
    }
    if (!caja.id) caja.id = 'msg-' + (el.id || el.name || Math.random().toString(36).slice(2));
    $('span', caja).textContent = msg;
    campo.classList.toggle('invalido', msg !== '');
    campo.classList.toggle('valido', msg === '' && el.value !== '' && el.type !== 'hidden' && !el.hasAttribute('data-sin-check'));
    el.setAttribute('aria-invalid', msg !== '' ? 'true' : 'false');
    const describedBy = (el.getAttribute('aria-describedby') || '').split(' ').filter((x) => x && x !== caja.id);
    if (msg !== '') describedBy.push(caja.id);
    if (describedBy.length) el.setAttribute('aria-describedby', describedBy.join(' ')); else el.removeAttribute('aria-describedby');
    return msg === '';
  };

  SB.validarFormulario = function (form) {
    let primero = null;
    $$('input, select, textarea', form).forEach((el) => {
      if (el.disabled || el.type === 'hidden' || el.type === 'submit' || el.type === 'button') return;
      el.dataset.tocado = '1';
      if (!SB.validarCampo(el) && !primero) primero = el;
    });
    if (primero) {
      primero.focus();
      const n = $$('.campo.invalido', form).length;
      SB.toast(n === 1 ? 'Hay un dato por corregir: está marcado en rojo.' : 'Hay ' + n + ' datos por corregir: están marcados en rojo.', 'aviso', { titulo: 'Revisa el formulario' });
    }
    return !primero;
  };

  function prepararContador(el) {
    if (!el.maxLength || el.maxLength < 0) return;
    const c = document.createElement('small');
    c.className = 'contador';
    const pintar = () => { c.textContent = el.value.length + ' / ' + el.maxLength; c.classList.toggle('cerca', el.value.length >= el.maxLength * 0.9); };
    pintar();
    el.addEventListener('input', pintar);
    const campo = el.closest('.campo');
    (campo || el.parentNode).appendChild(c);
  }

  document.addEventListener('input', (ev) => {
    const el = ev.target;
    if (!el.form || !el.form.hasAttribute('data-validar')) return;
    if (el.dataset.tocado || el.closest('.campo.invalido')) SB.validarCampo(el);
    // Si otro campo depende de este (confirmar clave), revalidarlo
    $$('[data-igual-a="#' + el.id + '"]', el.form).forEach((o) => { if (o.dataset.tocado) SB.validarCampo(o); });
  });
  document.addEventListener('focusout', (ev) => {
    const el = ev.target;
    if (!el.form || !el.form.hasAttribute('data-validar') || !/^(INPUT|SELECT|TEXTAREA)$/.test(el.tagName)) return;
    if (el.value !== '' || el.dataset.tocado) { el.dataset.tocado = '1'; SB.validarCampo(el); }
  });
  document.addEventListener('change', (ev) => {
    const el = ev.target;
    if (el.form && el.form.hasAttribute('data-validar') && el.tagName === 'SELECT') { el.dataset.tocado = '1'; SB.validarCampo(el); }
  });

  /* ---------------- Envío de formularios: validar -> confirmar -> cargando ---------------- */
  document.addEventListener('submit', async (ev) => {
    const form = ev.target;
    if (form.method === 'dialog') return; // formularios internos de los modales
    if (form.dataset.confirmado === '1') { form.dataset.confirmado = ''; marcarEnvio(form, ev.submitter); return; }
    if (form.hasAttribute('data-validar') && !SB.validarFormulario(form)) { ev.preventDefault(); return; }
    if (form.dataset.confirm) {
      ev.preventDefault();
      const ok = await SB.confirmar({
        titulo: form.dataset.confirmTitulo || '¿Confirmas esta acción?',
        mensaje: form.dataset.confirm,
        ok: form.dataset.confirmOk || 'Sí, continuar',
        tipo: form.dataset.confirmTipo || 'normal'
      });
      if (ok) {
        form.dataset.confirmado = '1';
        if (form.requestSubmit) form.requestSubmit(ev.submitter || undefined); else form.submit();
      }
      return;
    }
    if (form.hasAttribute('data-js')) return; // lo maneja el JS de la página
    marcarEnvio(form, ev.submitter);
  });

  function marcarEnvio(form, submitter) {
    if (form.dataset.enviando === '1') return;
    form.dataset.enviando = '1';
    const btn = submitter || $('button[type=submit], button:not([type])', form);
    // Se deshabilita en el siguiente ciclo para no perder el valor del botón en el envío
    setTimeout(() => SB.cargando(btn, true), 0);
    SB.cargaGlobal(true);
  }

  /* ---------------- Ver/ocultar contraseña y aviso de Bloq Mayús ---------------- */
  document.addEventListener('click', (ev) => {
    const b = ev.target.closest('.ver-clave');
    if (!b) return;
    const input = b.parentNode.querySelector('input');
    const ver = input.type === 'password';
    input.type = ver ? 'text' : 'password';
    b.setAttribute('aria-pressed', ver ? 'true' : 'false');
    b.setAttribute('aria-label', ver ? 'Ocultar contraseña' : 'Mostrar contraseña');
    b.dataset.tip = ver ? 'Ocultar contraseña' : 'Mostrar contraseña';
    b.innerHTML = ver ? b.dataset.icoOcultar : b.dataset.icoVer;
    input.focus();
  });
  ['keydown', 'keyup'].forEach((t) => document.addEventListener(t, (ev) => {
    const el = ev.target;
    if (!el || el.tagName !== 'INPUT' || !(el.type === 'password' || el.closest('.control-clave'))) return;
    const aviso = $('.aviso-mayus', el.closest('.campo') || document);
    if (aviso && ev.getModifierState) aviso.classList.toggle('visible', ev.getModifierState('CapsLock'));
  }));

  /* ---------------- Fuerza de contraseña, generador y campos solo numéricos ---------------- */
  function fuerzaClave(c) {
    if (!c) return null;
    let p = 0;
    if (c.length >= 8) p++;
    if (c.length >= 12) p++;
    if (/[a-z]/.test(c) && /[A-Z]/.test(c)) p++;
    if (/\d/.test(c)) p++;
    if (/[^A-Za-z0-9]/.test(c)) p++;
    if (c.length < 6) return { nivel: 0, texto: 'Muy corta (mínimo 6)' };
    return p <= 1 ? { nivel: 1, texto: 'Débil: agrega números o más caracteres' } : p <= 3 ? { nivel: 2, texto: 'Aceptable' } : { nivel: 3, texto: 'Fuerte' };
  }
  document.addEventListener('input', (ev) => {
    const el = ev.target;
    if (el.matches && el.matches('[data-solo-digitos]')) { const l = el.value.replace(/\D/g, ''); if (l !== el.value) el.value = l; }
    if (!el.matches || !el.matches('[data-fuerza]')) return;
    const campo = el.closest('.campo');
    let m = $('.fuerza', campo);
    if (!m) {
      m = document.createElement('div');
      m.className = 'fuerza';
      m.innerHTML = '<div class="fuerza-barra"><span></span><span></span><span></span></div><small></small>';
      el.closest('.control').after(m);
    }
    const f = fuerzaClave(el.value);
    m.hidden = !f;
    if (f) { m.dataset.nivel = f.nivel; $('small', m).textContent = 'Seguridad: ' + f.texto; }
  });
  document.addEventListener('click', (ev) => {
    const b = ev.target.closest('[data-generar-clave]');
    if (!b) return;
    // Sin caracteres que se confunden (0/O, 1/l/I) para poder dictarla
    const abc = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    const r = new Uint32Array(10);
    crypto.getRandomValues(r);
    const clave = Array.from(r, (n) => abc[n % abc.length]).join('');
    const input = $(b.dataset.generarClave);
    [input, $(b.dataset.confirmar)].forEach((el) => { if (!el) return; el.value = clave; el.type = 'text'; el.dataset.tocado = '1'; el.dispatchEvent(new Event('input', { bubbles: true })); SB.validarCampo(el); });
    SB.toast('Se generó la contraseña ' + clave + '. Anótala antes de guardar.', 'info', { titulo: 'Contraseña generada', duracion: 9000 });
  });

  /* ---------------- Menú lateral en móvil ---------------- */
  const btnMenu = $('#btn-menu');
  const abrirMenu = (si) => {
    document.body.classList.toggle('menu-abierto', si);
    if (btnMenu) { btnMenu.setAttribute('aria-expanded', si ? 'true' : 'false'); btnMenu.setAttribute('aria-label', si ? 'Cerrar menú' : 'Abrir menú'); }
  };
  if (btnMenu) btnMenu.addEventListener('click', () => abrirMenu(!document.body.classList.contains('menu-abierto')));
  document.addEventListener('click', (ev) => { if (ev.target.closest('[data-cerrar-menu]')) abrirMenu(false); });

  /* ---------------- Atajos de teclado ---------------- */
  const atajosPagina = []; // {tecla, fn, texto}
  /** Registra un atajo propio de la página: SB.atajo('F8', () => cobrar(), 'Cobrar la venta') */
  SB.atajo = (tecla, fn, texto, opc = {}) => atajosPagina.push({ tecla, fn, texto, enCampos: opc.enCampos !== false });

  function nombreTecla(ev) {
    const partes = [];
    if (ev.ctrlKey || ev.metaKey) partes.push('Ctrl');
    if (ev.altKey) partes.push('Alt');
    let k = ev.key;
    if (k === ' ') k = 'Espacio';
    if (k.length === 1) k = k.toUpperCase();
    if (ev.shiftKey && k.length > 1 && k !== 'Shift') partes.push('Shift');
    partes.push(k);
    return partes.join('+');
  }

  function panelAtajos() {
    const existente = $('#modal-atajos');
    if (existente) { existente.close(); return; }
    const globales = [['?', 'Mostrar u ocultar esta ayuda de atajos'], ['/', 'Ir al buscador de la página']];
    Object.entries(datos.atajosNav || {}).forEach(([t, a]) => globales.push([t, 'Ir a ' + a.texto]));
    if (!(datos.atajosNav || {}).F1) globales.push(['F1', 'Mostrar esta ayuda de atajos']);
    globales.push(['Ctrl+Enter', 'Guardar el formulario en el que estás escribiendo'], ['Esc', 'Cerrar ventanas, avisos y el menú']);
    const vistos = new Set();
    const propios = (datos.atajos || []).map((a) => [a.tecla, a.texto]).concat(atajosPagina.filter((a) => a.texto).map((a) => [a.tecla, a.texto]))
      .filter(([t]) => !vistos.has(t) && vistos.add(t));
    const lista = (arr) => '<dl class="lista-atajos">' + arr.map(([t, x]) => '<dt>' + t.split('+').map((p) => '<kbd>' + SB.escapar(p) + '</kbd>').join(' + ') + '</dt><dd>' + SB.escapar(x) + '</dd>').join('') + '</dl>';
    const d = document.createElement('dialog');
    d.className = 'modal';
    d.id = 'modal-atajos';
    d.setAttribute('aria-labelledby', 'atajos-tit');
    d.innerHTML = '<div class="modal-cab"><span class="modal-ico t-acento">' + SB.icono('keyboard') + '</span><h2 id="atajos-tit">Atajos de teclado</h2>' +
      '<button type="button" class="btn-icono" data-cerrar-modal aria-label="Cerrar">' + SB.icono('x') + '</button></div>' +
      '<div class="modal-cuerpo">' + (propios.length ? '<p class="atajos-titulo">En esta pantalla</p>' + lista(propios) : '') +
      '<p class="atajos-titulo">En todo el sistema</p>' + lista(globales) +
      ((datos.atajosNav || {}).F1 ? '<p style="margin:1rem 0 0">' + SB.icono('help') + ' <a href="' + SB.escapar(datos.atajosNav.F1.url) + '#atajos">Ver la ayuda completa</a> <kbd>F1</kbd></p>' : '') + '</div>';
    document.body.appendChild(d);
    d.addEventListener('close', () => d.remove());
    d.showModal();
  }
  SB.panelAtajos = panelAtajos;
  document.addEventListener('click', (ev) => { if (ev.target.closest('[data-abrir-atajos]')) panelAtajos(); });

  document.addEventListener('keydown', (ev) => {
    const tecla = nombreTecla(ev);
    const escribiendo = enCampoDeTexto(ev.target);
    const hayModal = !!$('dialog[open]');

    // 1) Atajos propios de la página
    for (const a of atajosPagina) {
      if (a.tecla === tecla && (!escribiendo || a.enCampos) && !hayModal) { ev.preventDefault(); a.fn(ev); return; }
    }
    // 2) Ctrl+Enter: enviar el formulario donde se está escribiendo
    if (tecla === 'Ctrl+Enter' && ev.target.form) {
      ev.preventDefault();
      const f = ev.target.form;
      if (f.requestSubmit) f.requestSubmit(); else f.submit();
      return;
    }
    if (tecla === 'Escape' && document.body.classList.contains('menu-abierto')) { abrirMenu(false); return; }
    if (hayModal) return;
    // 3) Navegación (F1, F2, F4) según las páginas disponibles
    const nav = (datos.atajosNav || {})[tecla];
    if (nav) { ev.preventDefault(); SB.cargaGlobal(true); location.href = nav.url; return; }
    if (tecla === 'F1') { ev.preventDefault(); panelAtajos(); return; }
    if (escribiendo) return;
    // 4) Teclas simples (solo fuera de campos de texto)
    if (ev.key === '?') { ev.preventDefault(); panelAtajos(); return; }
    if (ev.key === '/') {
      const b = $('[data-buscar]') || $('main input[type=search]');
      if (b) { ev.preventDefault(); b.focus(); b.select && b.select(); }
    }
  });

  /* ---------------- Tooltips: [data-tip="texto"] (+ data-tip-lado="derecha|abajo|abajo-izq") ---------------- */
  const globo = document.createElement('div');
  globo.className = 'tooltip';
  globo.setAttribute('role', 'tooltip');
  globo.id = 'tooltip-global';
  let tipTimer = null;
  let tipActual = null;
  function mostrarTip(el) {
    clearTimeout(tipTimer);
    tipActual = el;
    tipTimer = setTimeout(() => {
      if (!el.isConnected || tipActual !== el) return;
      if (!globo.isConnected) document.body.appendChild(globo);
      // Dentro de un modal abierto el globo debe vivir en el modal (capa superior)
      const capa = el.closest('dialog[open]') || document.body;
      if (globo.parentNode !== capa) capa.appendChild(globo);
      globo.textContent = el.dataset.tip;
      globo.classList.add('visible');
      const r = el.getBoundingClientRect();
      const g = globo.getBoundingClientRect();
      const lado = el.dataset.tipLado || 'arriba';
      let x, y;
      if (lado === 'derecha') { x = r.right + 10; y = r.top + r.height / 2 - g.height / 2; }
      else if (lado === 'abajo' || lado === 'abajo-izq') { y = r.bottom + 8; x = lado === 'abajo' ? r.left + r.width / 2 - g.width / 2 : r.right - g.width; }
      else { y = r.top - g.height - 8; x = r.left + r.width / 2 - g.width / 2; if (y < 4) y = r.bottom + 8; }
      x = Math.max(6, Math.min(x, window.innerWidth - g.width - 6));
      y = Math.max(6, Math.min(y, window.innerHeight - g.height - 6));
      globo.style.left = x + 'px';
      globo.style.top = y + 'px';
    }, 280);
  }
  function ocultarTip() { clearTimeout(tipTimer); tipActual = null; globo.classList.remove('visible'); }
  document.addEventListener('mouseover', (ev) => { const el = ev.target.closest('[data-tip]'); if (el && el !== tipActual) mostrarTip(el); else if (!el && tipActual) ocultarTip(); });
  document.addEventListener('focusin', (ev) => { const el = ev.target.closest('[data-tip]'); if (el) mostrarTip(el); });
  document.addEventListener('focusout', ocultarTip);
  window.addEventListener('scroll', ocultarTip, true);
  document.addEventListener('keydown', (ev) => { if (ev.key === 'Escape') ocultarTip(); });
  document.addEventListener('click', ocultarTip);

  /* ---------------- Formularios en modales ---------------- */
  /** Quita marcas de validación y mensajes de error de un formulario */
  SB.limpiarForm = function (form) {
    form.reset();
    $$('.campo', form).forEach((c) => c.classList.remove('invalido', 'valido'));
    $$('[data-tocado]', form).forEach((el) => delete el.dataset.tocado);
    $$('[aria-invalid]', form).forEach((el) => el.removeAttribute('aria-invalid'));
    const err = $('.modal-error', form);
    if (err) err.hidden = true;
    form.dataset.enviando = '';
    $$('.btn.cargando', form).forEach((b) => SB.cargando(b, false));
    $$('[data-contador]', form).forEach((el) => el.dispatchEvent(new Event('input')));
  };
  /** Pone valores en los campos por su name: SB.llenar(form, {nombre: 'x', estado: 'A'}) */
  SB.llenar = function (form, valores) {
    Object.entries(valores || {}).forEach(([k, v]) => {
      const els = $$('[name="' + k + '"]', form);
      els.forEach((el) => {
        if (el.type === 'radio' || el.type === 'checkbox') el.checked = String(el.value) === String(v);
        else el.value = v ?? '';
        el.dispatchEvent(new Event('change', { bubbles: true }));
        if (el.tagName === 'TEXTAREA' || el.type !== 'radio') el.dispatchEvent(new Event('input', { bubbles: true }));
      });
    });
  };
  /** Muestra un error del servidor dentro del modal (sin perder lo escrito) */
  SB.errorEnModal = function (form, mensaje) {
    let err = $('.modal-error', form);
    if (!err) return SB.toast(mensaje, 'error');
    err.innerHTML = SB.icono('alert') + '<div>' + SB.escapar(mensaje) + '</div>';
    err.hidden = false;
  };

  /* ---------------- Filtro en vivo de tablas ---------------- */
  /**
   * SB.filtrarTabla({filas: '#tabla tbody tr', input: '#buscar', contador: '#n', vacio: '#sin-resultados', extra: (tr) => bool})
   * Cada fila debe tener data-texto con lo que se puede buscar. Devuelve la función que re-filtra.
   */
  SB.filtrarTabla = function (o) {
    const filas = $$(o.filas);
    const input = $(o.input);
    const norm = (t) => String(t || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
    const aplicar = () => {
      const q = norm(input ? input.value.trim() : '');
      const partes = q.split(/\s+/).filter(Boolean);
      let n = 0;
      filas.forEach((tr) => {
        const txt = norm(tr.dataset.texto || tr.textContent);
        const ok = partes.every((p) => txt.includes(p)) && (!o.extra || o.extra(tr));
        tr.hidden = !ok;
        if (ok) n++;
      });
      if (o.contador) { const c = $(o.contador); if (c) c.textContent = n === filas.length ? n + ' en total' : n + ' de ' + filas.length; }
      if (o.vacio) { const v = $(o.vacio); if (v) v.hidden = n > 0 || filas.length === 0; }
      if (o.tabla) { const t = $(o.tabla); if (t) t.hidden = n === 0 && filas.length > 0; }
      return n;
    };
    if (input) input.addEventListener('input', SB.debounce(aplicar, 120));
    aplicar();
    return aplicar;
  };

  /* ---------------- Documentos de identidad (mismas reglas que app/personas.php) ---------------- */
  SB.DOCS = {
    DNI: { largo: 8, modo: 'numeric', ejemplo: '45871236', ayuda: '8 dígitos', etiquetaNombre: 'Nombres y apellidos' },
    RUC: { largo: 11, modo: 'numeric', ejemplo: '20512345678', ayuda: '11 dígitos; empieza por 10, 15, 17 o 20', etiquetaNombre: 'Razón social' },
    CE:  { largo: 12, modo: 'text', ejemplo: '001234567', ayuda: 'De 9 a 12 letras o números', etiquetaNombre: 'Nombres y apellidos' }
  };
  SB.errorDocumento = function (tipo, n) {
    n = String(n || '').replace(/\s+/g, '');
    if (tipo === 'DNI') return /^\d{8}$/.test(n) ? '' : (/\D/.test(n) ? 'El DNI solo lleva números.' : 'El DNI debe tener 8 dígitos (llevas ' + n.length + ').');
    if (tipo === 'RUC') {
      if (/\D/.test(n)) return 'El RUC solo lleva números.';
      if (n.length !== 11) return 'El RUC debe tener 11 dígitos (llevas ' + n.length + ').';
      return /^(10|15|17|20)/.test(n) ? '' : 'El RUC debe empezar por 10, 15, 17 o 20.';
    }
    if (tipo === 'CE') return /^[A-Za-z0-9]{9,12}$/.test(n) ? '' : (/[^A-Za-z0-9]/.test(n) ? 'Solo letras y números, sin espacios ni guiones.' : 'El carné de extranjería tiene de 9 a 12 caracteres (llevas ' + n.length + ').');
    return 'Elige el tipo de documento.';
  };

  /** Copia el texto de cada <th> a data-label de sus celdas (para la vista de tarjetas en móvil) */
  SB.etiquetarTablas = function (ctx = document) {
    $$('table.apilable', ctx).forEach((t) => {
      const titulos = $$('thead th', t).map((th) => th.textContent.replace('?', '').trim());
      $$('tbody tr', t).forEach((tr) => Array.from(tr.children).forEach((td, i) => { if (!td.dataset.label) td.dataset.label = titulos[i] || ''; }));
    });
  };

  /* ---------------- Arranque ---------------- */
  function iniciar() {
    (datos.flashes || []).forEach((f) => SB.toast(f.mensaje, f.tipo));
    // Si el servidor rechazó un formulario de un modal: reabrirlo con lo escrito y el mensaje de error
    if (datos.reabrir && datos.reabrir.modal) {
      const d = document.getElementById(datos.reabrir.modal);
      if (d) {
        const f = $('form', d);
        document.dispatchEvent(new CustomEvent('sb:reabrir', { detail: datos.reabrir }));
        SB.llenar(f, datos.reabrir.valores);
        SB.abrirModal(datos.reabrir.modal);
        SB.errorEnModal(f, datos.reabrir.error);
      }
    }
    $$('[data-contador]').forEach((el) => { if (!el.closest('dialog')) prepararContador(el); });
    SB.etiquetarTablas();
    $$('form[data-validar]').forEach((f) => f.setAttribute('novalidate', ''));
    const auto = $('[data-autofoco]');
    if (auto) auto.focus();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar); else iniciar();
})();
