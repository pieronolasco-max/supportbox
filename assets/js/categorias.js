/* Categorías: búsqueda en vivo, modal de crear/editar y validación de nombre repetido */
(function () {
  'use strict';
  const { $, $$ } = SB;
  const modal = $('#modal-categoria');
  const form = $('form', modal);
  const titulo = $('#mc-titulo');
  const existentes = SB.datos.categorias || [];
  const norm = (t) => String(t).trim().replace(/\s+/g, ' ').toLowerCase();

  // Prevención de errores: avisa en el momento si el nombre ya existe (el servidor lo vuelve a validar)
  SB.validadores.categoriaUnica = (el) => {
    const id = Number(form.elements.id_categoria.value || 0);
    const choca = existentes.find((c) => norm(c.nombre) === norm(el.value) && c.id !== id);
    return choca ? 'Ya existe una categoría llamada «' + choca.nombre + '».' : '';
  };

  function abrir(datos) {
    SB.limpiarForm(form);
    form.elements.id_categoria.value = '';
    titulo.textContent = datos ? 'Editar categoría' : 'Nueva categoría';
    if (datos) SB.llenar(form, datos);
    pintarVista();
    SB.abrirModal('modal-categoria');
  }

  // Funcionalidad nueva: vista previa en vivo del ícono y color elegidos
  const vista = $('#cat-vista');
  const selIcono = $('.selector-icono', form);
  function pintarVista() {
    const ico = $('input[name="icono"]:checked', form) || $('input[name="icono"]', form);
    const color = ($('input[name="color"]:checked', form) || $('input[name="color"]', form)).value;
    selIcono.style.setProperty('--c', color);
    const chip = $('.cat-chip', vista);
    chip.style.setProperty('--c', color);
    $('.cat-ico', chip).innerHTML = $('svg', ico.closest('label')).outerHTML;
    chip.lastChild.textContent = form.elements.nombre.value.trim() || 'Nueva categoría';
  }
  form.addEventListener('change', pintarVista);
  form.elements.nombre.addEventListener('input', pintarVista);
  document.addEventListener('sb:reabrir', pintarVista);

  $$('[data-nueva-categoria]').forEach((b) => b.addEventListener('click', () => abrir(null)));
  $$('[data-editar]').forEach((b) => b.addEventListener('click', () => abrir(JSON.parse(b.dataset.editar))));
  document.addEventListener('sb:reabrir', (ev) => { titulo.textContent = ev.detail.valores.id_categoria ? 'Editar categoría' : 'Nueva categoría'; });
  SB.atajo('N', () => abrir(null), 'Nueva categoría', { enCampos: false });

  if ($('#tabla')) SB.filtrarTabla({ filas: '#tabla tbody tr', input: '#buscar', contador: '#contador', vacio: '#sin-resultados', tabla: '#tabla-wrap' });
})();
