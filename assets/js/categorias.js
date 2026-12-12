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
    SB.abrirModal('modal-categoria');
  }

  $$('[data-nueva-categoria]').forEach((b) => b.addEventListener('click', () => abrir(null)));
  $$('[data-editar]').forEach((b) => b.addEventListener('click', () => abrir(JSON.parse(b.dataset.editar))));
  document.addEventListener('sb:reabrir', (ev) => { titulo.textContent = ev.detail.valores.id_categoria ? 'Editar categoría' : 'Nueva categoría'; });
  SB.atajo('N', () => abrir(null), 'Nueva categoría', { enCampos: false });

  if ($('#tabla')) SB.filtrarTabla({ filas: '#tabla tbody tr', input: '#buscar', contador: '#contador', vacio: '#sin-resultados', tabla: '#tabla-wrap' });
})();
