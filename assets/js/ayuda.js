/* Ayuda: buscador en vivo (oculta temas que no coinciden, abre las preguntas que sí) e índice activo */
(function () {
  'use strict';
  const { $, $$ } = SB;
  const input = $('#buscar-ayuda');
  const secciones = $$('[data-ayuda]');
  const norm = (t) => String(t || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
  const indice = (id) => $('.ayuda-indice a[href="#' + id + '"]');

  function buscar() {
    const partes = norm(input.value.trim()).split(/\s+/).filter(Boolean);
    const coincide = (el) => partes.every((p) => norm(el.textContent).includes(p));
    let n = 0;
    secciones.forEach((s) => {
      const items = $$('[data-ayuda-item]', s);
      let ok;
      if (items.length && partes.length) {
        // En preguntas y glosario se filtra cada elemento; el título de la sección también cuenta
        const titulo = coincide($('h2', s));
        let visibles = 0;
        items.forEach((it) => { const v = titulo || coincide(it); it.hidden = !v; if (v) visibles++; if (it.tagName === 'DETAILS') it.open = v && !titulo; });
        ok = visibles > 0;
      } else {
        items.forEach((it) => { it.hidden = false; if (it.tagName === 'DETAILS') it.open = false; });
        ok = !partes.length || coincide(s);
      }
      s.hidden = !ok;
      const a = indice(s.id);
      if (a) a.parentElement.hidden = !ok;
      if (ok) n++;
    });
    const sin = $('#ayuda-sin');
    sin.hidden = n > 0;
    if (!n) sin.innerHTML = SB.icono('search') + ' No encontramos «' + SB.escapar(input.value.trim()) + '». Prueba con otra palabra, por ejemplo <em>caja</em>, <em>factura</em> o <em>stock</em>.';
  }
  input.addEventListener('input', SB.debounce(buscar, 120));
  input.addEventListener('keydown', (ev) => { if (ev.key === 'Escape' && input.value) { ev.preventDefault(); ev.stopPropagation(); input.value = ''; buscar(); } });

  // Índice: resalta el tema visible
  if ('IntersectionObserver' in window) {
    const obs = new IntersectionObserver((entradas) => {
      entradas.forEach((e) => {
        if (!e.isIntersecting) return;
        $$('.ayuda-indice a').forEach((a) => a.classList.toggle('activo', a.getAttribute('href') === '#' + e.target.id));
      });
    }, { rootMargin: '-20% 0px -70% 0px' });
    secciones.forEach((s) => obs.observe(s));
  }
})();
