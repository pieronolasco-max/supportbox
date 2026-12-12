/* Clientes: filtros rápidos, búsqueda en vivo y apertura del modal */
(function () {
  'use strict';
  const { $, $$ } = SB;
  const clientes = SB.datos.clientes || {};
  let filtro = 'activos';

  const pasa = (tr) => {
    const e = tr.dataset.estado, t = tr.dataset.tipo;
    if (filtro === 'activos') return e === 'A';
    if (filtro === 'inactivos') return e === 'I';
    if (filtro === 'todos') return true;
    return t === filtro && e === 'A';
  };
  let refiltrar = () => {};
  if ($('#tabla')) refiltrar = SB.filtrarTabla({ filas: '#tabla tbody tr', input: '#buscar', contador: '#contador', vacio: '#sin-resultados', tabla: '#tabla-wrap', extra: pasa });
  const marcar = () => $$('[data-filtro]').forEach((b) => { const on = b.dataset.filtro === filtro; b.classList.toggle('activo', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); });
  $$('[data-filtro]').forEach((b) => b.addEventListener('click', () => { filtro = b.dataset.filtro; marcar(); refiltrar(); }));
  $$('[data-limpiar-filtros]').forEach((b) => b.addEventListener('click', () => { filtro = 'todos'; marcar(); $('#buscar').value = ''; refiltrar(); }));

  // "Registrar cliente" desde una búsqueda sin resultados: precarga lo buscado
  $$('[data-nuevo-cliente]').forEach((b) => b.addEventListener('click', () => SB.abrirCliente(null, b.hasAttribute('data-desde-busqueda') ? $('#buscar').value : '')));
  $$('[data-editar]').forEach((b) => b.addEventListener('click', () => SB.abrirCliente(clientes[b.dataset.editar])));
  SB.atajo('N', () => SB.abrirCliente(null), 'Nuevo cliente', { enCampos: false });
  if (SB.datos.abrirNuevo) SB.abrirCliente(null);
})();
