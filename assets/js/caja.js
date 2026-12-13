/* Mi caja: diferencia en vivo al contar el efectivo (funcionalidad nueva), observación obligatoria si no cuadra,
   resumen en la confirmación y atajos A (abrir) y C (ir al cierre). La validación real está en cerrar_caja(). */
(function () {
  'use strict';
  const { $ } = SB;

  const fAbrir = $('#form-abrir');
  if (fAbrir) SB.atajo('A', () => fAbrir.requestSubmit(), 'Abrir caja', { enCampos: false });

  const form = $('#form-cerrar');
  if (!form) return;
  const contado = $('#contado');
  const obs = $('#obs');
  const caja = $('#diferencia');
  const esperado = Math.round(Number(caja.dataset.esperado) * 100);   // en céntimos (sin errores de coma flotante)
  const ico = (n) => SB.icono(n);

  function actualizar() {
    const v = contado.value.trim();
    const valido = v !== '' && /^\d{1,8}([.,]\d{1,2})?$/.test(v);
    let dif = null;
    if (valido) dif = Math.round(Number(v.replace(',', '.')) * 100) - esperado;
    caja.className = 'diferencia' + (dif === null ? '' : dif === 0 ? ' cuadra' : dif > 0 ? ' sobra' : ' falta');
    const esp = 'Esperado: ' + SB.soles(esperado / 100);
    if (dif === null) caja.innerHTML = ico('info') + '<div><strong>Escribe lo que contaste</strong><small>' + esp + '</small></div>';
    else if (dif === 0) caja.innerHTML = ico('check') + '<div><strong>¡Cuadra exacto!</strong><small>' + esp + '</small></div>';
    else caja.innerHTML = ico('alert') + '<div><strong>' + (dif > 0 ? 'Sobran ' : 'Faltan ') + SB.soles(Math.abs(dif) / 100) + '</strong><small>' + esp + ' · contado ' + SB.soles((esperado + dif) / 100) + '</small></div>';

    // Con diferencia, la observación pasa a ser obligatoria (igual que en el servidor)
    const exige = dif !== null && dif !== 0;
    obs.required = exige;
    $('#obs-req').hidden = !exige;
    $('#obs-ayuda').textContent = exige ? 'Obligatoria: explica la diferencia (máximo 200 caracteres).' : 'Opcional si la caja cuadra; obligatoria si hay diferencia.';
    if (!exige || obs.dataset.tocado) SB.validarCampo(obs);

    // El modal de confirmación muestra el resumen del cierre
    form.dataset.confirm = dif === null ? 'Revisa el resumen antes de cerrar.'
      : 'Esperado ' + SB.soles(esperado / 100) + ' · contado ' + SB.soles((esperado + dif) / 100) + ' → ' +
        (dif === 0 ? 'cuadra exacto.' : (dif > 0 ? 'sobran ' : 'faltan ') + SB.soles(Math.abs(dif) / 100) + '.') +
        ' Después de cerrar no podrás registrar más ventas en este turno.';
    form.dataset.confirmTipo = dif ? 'peligro' : 'normal';
  }
  contado.addEventListener('input', actualizar);
  actualizar();

  SB.atajo('C', () => { $('#cerrar').scrollIntoView({ behavior: 'smooth', block: 'center' }); contado.focus(); }, 'Ir a «Cerrar caja»', { enCampos: false });
})();
