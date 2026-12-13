/* Productos: filtros en vivo, modales de crear/editar, ingreso de stock con vista previa y kárdex.
   Funcionalidad nueva: marca, foto con vista previa (validada antes de enviar) y ficha del producto. */
(function () {
  'use strict';
  const { $, $$ } = SB;
  const productos = SB.datos.productos || {};
  const lista = Object.values(productos);
  const norm = (t) => String(t || '').trim().toLowerCase();
  const fmtCant = (n, und) => und === 'UND' ? String(Math.round(n)) : String(Math.round(n * 1000) / 1000);

  /* ---------- Filtros (búsqueda + categoría + filtro rápido) ---------- */
  let filtro = SB.datos.filtroInicial || 'activos';
  const selCat = $('#filtro-categoria');
  const pasaFiltro = (tr) => {
    const e = tr.dataset.estado, n = tr.dataset.nivel;
    if (selCat && selCat.value && tr.dataset.cat !== selCat.value) return false;
    switch (filtro) {
      case 'activos': return e === 'A';
      case 'bajo': return e === 'A' && n !== 'ok';
      case 'agotado': return e === 'A' && n === 'agotado';
      case 'inactivos': return e === 'I';
      default: return true;
    }
  };
  let refiltrar = () => {};
  if ($('#tabla')) refiltrar = SB.filtrarTabla({ filas: '#tabla tbody tr', input: '#buscar', contador: '#contador', vacio: '#sin-resultados', tabla: '#tabla-wrap', extra: pasaFiltro });
  const marcarFiltro = () => $$('[data-filtro]').forEach((b) => { const on = b.dataset.filtro === filtro; b.classList.toggle('activo', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); });
  $$('[data-filtro]').forEach((b) => b.addEventListener('click', () => {
    filtro = b.dataset.filtro;
    marcarFiltro();
    refiltrar();
    const url = new URL(location.href);
    if (filtro === 'bajo') url.searchParams.set('stock', 'bajo'); else url.searchParams.delete('stock');
    url.searchParams.delete('ingresar');
    history.replaceState(null, '', url);
  }));
  if (selCat) selCat.addEventListener('change', refiltrar);
  $$('[data-limpiar-filtros]').forEach((b) => b.addEventListener('click', () => {
    filtro = 'todos'; marcarFiltro();
    $('#buscar').value = ''; if (selCat) selCat.value = '';
    refiltrar();
  }));
  marcarFiltro();
  refiltrar();

  if (!SB.datos.esAdmin) return;

  /* ---------- Crear / editar producto ---------- */
  const mProd = $('#modal-producto');
  const fProd = $('form', mProd);
  const precio = $('#p-precio');
  const minimo = $('#p-minimo');

  SB.validadores.codigoUnico = (el) => {
    const id = Number(fProd.elements.id_producto.value || 0);
    const otro = lista.find((p) => norm(p.codigo) === norm(el.value) && p.id_producto !== id);
    return otro ? 'Este código ya lo usa «' + otro.nombre + '».' : '';
  };

  // Desglose del IGV en vivo (el precio ya lo incluye): igv = total / 1.18 * 0.18
  const desglose = () => {
    const t = parseFloat(precio.value);
    const ayuda = $('#desglose-igv');
    if (!(t > 0)) { ayuda.textContent = 'Incluye IGV 18 %.'; return; }
    const igv = Math.round(t / 1.18 * 0.18 * 100) / 100;
    ayuda.textContent = 'Base ' + SB.soles(t - igv) + ' + IGV ' + SB.soles(igv) + ' = ' + SB.soles(t);
  };
  precio.addEventListener('input', desglose);

  // La unidad cambia el paso del stock mínimo (UND enteros, KG hasta 3 decimales)
  const actualizarUnidad = () => {
    const und = (fProd.querySelector('[name=unidad_medida]:checked') || {}).value || 'UND';
    minimo.step = und === 'UND' ? '1' : '0.001';
    $('#unidad-minimo').textContent = und === 'UND' ? 'En unidades (número entero).' : 'En kilogramos (hasta 3 decimales).';
    const id = Number(fProd.elements.id_producto.value || 0);
    const p = productos[id];
    const aviso = $('#aviso-unidad');
    if (p && und === 'UND' && Number(p.stock_actual) % 1 !== 0) {
      aviso.innerHTML = '<span style="color:var(--error)">No se puede pasar a UND: el stock actual (' + fmtCant(Number(p.stock_actual), 'KG') + ') tiene decimales.</span>';
    } else aviso.textContent = '';
    if (minimo.dataset.tocado) SB.validarCampo(minimo);
  };
  $$('[name=unidad_medida]', fProd).forEach((r) => r.addEventListener('change', actualizarUnidad));

  function abrirProducto(id) {
    SB.limpiarForm(fProd);
    fProd.elements.id_producto.value = '';
    const p = id ? productos[id] : null;
    $('#mp-titulo').textContent = p ? 'Editar producto' : 'Nuevo producto';
    // Una categoría inactiva solo se puede conservar si ya era la del producto
    $$('#p-categoria option[data-inactiva]').forEach((o) => { o.disabled = !(p && Number(o.value) === p.id_categoria); });
    const nota = $('#nota-stock');
    if (p) {
      SB.llenar(fProd, p);
      nota.innerHTML = SB.icono('info') + '<div>Stock actual: <strong>' + fmtCant(Number(p.stock_actual), p.unidad_medida) + ' ' + p.unidad_medida +
        '</strong>. El stock no se edita aquí: usa «Ingresar stock» (sube) o se descuenta solo al vender.</div>';
    } else {
      nota.innerHTML = SB.icono('info') + '<div>El producto se crea con <strong>stock 0</strong>. Después de guardarlo podrás ingresar su stock inicial.</div>';
    }
    actualFoto = p;
    reiniciarFoto();
    errorFoto('');
    fProd.elements.quitar_foto.value = '';
    pintarFoto();
    ayudaMarca();
    actualizarUnidad();
    desglose();
    SB.abrirModal('modal-producto');
  }
  /* ---------- Foto (funcionalidad nueva) ----------
     Celular y tablet: «Tomar foto» (cámara) y «Elegir de la galería». PC: arrastrar y soltar o «Elegir archivo».
     Antes de enviarla se procesa en el navegador con canvas: se endereza (orientación EXIF), se reduce a 600 px
     y se convierte a WEBP (o JPG si el navegador no sabe hacer WEBP). Así sube rápido con datos móviles y no llegan
     formatos raros como HEIC. El servidor vuelve a validar todo (tipo real y tamaño) igual.
     La foto procesada queda en memoria: si falla la conexión se reintenta sin volver a elegirla. */
  const inFoto = $('#p-foto');
  const inCamara = $('#p-foto-camara');
  const zona = $('#campo-foto');
  const vistaFoto = $('#p-foto-vista');
  const btnQuitar = $('#p-foto-quitar');
  const campoFoto = zona.closest('.campo');
  const procesando = $('#p-foto-procesando');
  const MAX = SB.datos.fotoMaxBytes || 5 * 1024 * 1024;   // máximo que acepta el servidor (la procesada pesa mucho menos)
  const MAX_ORIGINAL = 40 * 1024 * 1024;                    // foto de cámara sin procesar
  const LADO = 600;
  const OBJETIVO = 150 * 1024;
  const peso = (b) => b < 1024 * 1024 ? Math.max(1, Math.round(b / 1024)) + ' KB' : (b / 1024 / 1024).toFixed(1) + ' MB';
  let actualFoto = null;   // producto que se edita (o null si es nuevo)
  let nueva = null;        // foto procesada lista para subir: { blob, url, nombre, ancho, alto, original }
  let turno = 0;           // si eligen otra foto mientras se procesa la anterior, gana la última
  let envio = null;        // { xhr, datos } de la subida en curso o fallida (para reintentar)

  function ilustracion() {
    // Sin foto: la ilustración de la categoría elegida en el formulario
    const opt = $('#p-categoria').selectedOptions[0];
    const ico = opt && opt.dataset.icono ? opt.dataset.icono : 'caja';
    const color = opt && opt.dataset.color ? opt.dataset.color : '#0f766e';
    const plantilla = $('#ico-cat-' + ico);
    return '<span class="foto foto-media sin-foto" style="--c:' + color + '" role="img" aria-label="Sin foto">' + (plantilla ? plantilla.innerHTML : '') + '</span>';
  }
  function pintarFoto() {
    const quitada = fProd.elements.quitar_foto.value === '1';
    let src = null;
    if (nueva) src = nueva.url;
    else if (actualFoto && actualFoto.foto_url && !quitada) src = actualFoto.foto_url;
    vistaFoto.innerHTML = src ? '<img class="foto foto-media" alt="Vista previa de la foto" src="' + SB.escapar(src) + '">' : ilustracion();
    btnQuitar.hidden = !src;
    $('#p-foto-texto').textContent = src ? 'Cambiar archivo' : 'Elegir archivo';
    const ayuda = $('#p-foto-ayuda');
    if (nueva) {
      ayuda.textContent = '✓ Lista: ' + nueva.ancho + '×' + nueva.alto + ' px, ' + peso(nueva.blob.size) +
        (nueva.original ? ' (la original pesaba ' + peso(nueva.original) + ')' : '') + '. Se sube al pulsar Guardar.';
    } else if (quitada) ayuda.textContent = 'La foto se quitará al guardar. Se mostrará el ícono de su categoría.';
    else ayuda.textContent = src ? 'Foto actual. Puedes cambiarla o quitarla.' : 'Opcional. Sin foto se muestra el ícono de su categoría.';
  }
  function errorFoto(msg) {
    campoFoto.classList.toggle('invalido', !!msg);
    $('#p-foto-error').textContent = msg || '';
  }
  function descartarNueva() {
    if (nueva) URL.revokeObjectURL(nueva.url);
    nueva = null;
  }
  /** Deja el campo como recién abierto (al abrir el modal o al cerrarlo) */
  function reiniciarFoto() {
    turno++;
    if (envio && envio.xhr) envio.xhr.abort();
    envio = null;
    descartarNueva();
    procesando.hidden = true;
    mostrarProgreso(null);
    mostrarFallo(null);
    errorFoto('');
  }

  /* --- Orientación: algunos navegadores ya enderezan la foto solos y otros no; se comprueba una vez --- */
  // Lee la etiqueta Orientation (0x0112) del EXIF de un JPG: 1 = normal; 3, 6, 8 = girada; 2, 4, 5, 7 = espejada
  async function orientacionExif(archivo) {
    try {
      const v = new DataView(await archivo.slice(0, 256 * 1024).arrayBuffer());
      if (v.byteLength < 4 || v.getUint16(0) !== 0xFFD8) return 1;   // no es JPG
      let o = 2;
      while (o + 4 <= v.byteLength) {
        const marca = v.getUint16(o);
        if ((marca & 0xFF00) !== 0xFF00 || marca === 0xFFDA) break;     // fin de cabeceras
        if (marca === 0xFFE1 && o + 10 <= v.byteLength && v.getUint32(o + 4) === 0x45786966) {   // "Exif"
          const t = o + 10;
          const le = v.getUint16(t) === 0x4949;
          const ifd = t + v.getUint32(t + 4, le);
          const n = v.getUint16(ifd, le);
          for (let i = 0; i < n; i++) {
            const e = ifd + 2 + i * 12;
            if (e + 10 > v.byteLength) break;
            if (v.getUint16(e, le) === 0x0112) return v.getUint16(e + 8, le) || 1;
          }
          return 1;
        }
        o += 2 + v.getUint16(o + 2);
      }
    } catch (e) { /* EXIF ilegible: se usa tal cual */ }
    return 1;
  }
  // Prueba con un JPG de 2×1 px marcado como «girado 90°»: si el navegador lo muestra de 1×2, ya endereza solo
  let pruebaGiro = null;
  function navegadorEndereza() {
    if (pruebaGiro) return pruebaGiro;
    pruebaGiro = new Promise((listo) => {
      const c = document.createElement('canvas');
      c.width = 2; c.height = 1;
      c.toBlob(async (b) => {
        try {
          const jpg = new Uint8Array(await b.arrayBuffer());
          const exif = [0xFF, 0xE1, 0x00, 0x22, 0x45, 0x78, 0x69, 0x66, 0x00, 0x00, 0x4D, 0x4D, 0x00, 0x2A, 0x00, 0x00, 0x00, 0x08,
            0x00, 0x01, 0x01, 0x12, 0x00, 0x03, 0x00, 0x00, 0x00, 0x01, 0x00, 0x06, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00];
          const url = URL.createObjectURL(new Blob([jpg.slice(0, 2), new Uint8Array(exif), jpg.slice(2)], { type: 'image/jpeg' }));
          const img = new Image();
          img.onload = () => { URL.revokeObjectURL(url); listo(img.naturalWidth === 1 && img.naturalHeight === 2); };
          img.onerror = () => { URL.revokeObjectURL(url); listo(true); };
          img.src = url;
        } catch (e) { listo(true); }
      }, 'image/jpeg', 0.9);
    });
    return pruebaGiro;
  }
  let formatoSalida = null;
  function formatoWebp() {
    if (formatoSalida) return formatoSalida;
    const c = document.createElement('canvas');
    c.width = c.height = 1;
    formatoSalida = c.toDataURL('image/webp').startsWith('data:image/webp') ? 'image/webp' : 'image/jpeg';
    return formatoSalida;
  }
  const aBlob = (canvas, tipo, calidad) => new Promise((ok) => canvas.toBlob(ok, tipo, calidad));
  function cargarImagen(archivo) {
    return new Promise((ok, mal) => {
      const url = URL.createObjectURL(archivo);
      const img = new Image();
      img.onload = () => { URL.revokeObjectURL(url); ok(img); };
      img.onerror = () => { URL.revokeObjectURL(url); mal(new Error('ilegible')); };
      img.src = url;
    });
  }

  /** Reduce a 600 px, endereza y convierte. Devuelve la foto lista o lanza Error con un mensaje para el usuario. */
  async function procesar(archivo) {
    const heic = /hei[cf]/i.test(archivo.type) || /\.hei[cf]$/i.test(archivo.name);
    if (archivo.type && !archivo.type.startsWith('image/') && !heic) {
      throw new Error('«' + archivo.name + '» no es una imagen. Elige una foto (JPG, PNG o WEBP).');
    }
    if (archivo.size > MAX_ORIGINAL) {
      throw new Error('La foto pesa ' + peso(archivo.size) + ' y no se puede procesar. Elige una de menos de 40 MB.');
    }
    let img;
    try {
      img = await cargarImagen(archivo);
    } catch (e) {
      throw new Error(heic
        ? 'Es una foto HEIC del iPhone y este navegador no puede leerla. Usa «Tomar foto» o «Elegir de la galería» desde el iPhone (la convierte sola), o en el iPhone: Ajustes › Cámara › Formatos › «Más compatible».'
        : 'No se pudo leer «' + archivo.name + '»: puede estar dañada o en un formato no compatible. Prueba con otra foto (JPG, PNG o WEBP).');
    }
    const w = img.naturalWidth, h = img.naturalHeight;
    if (!w || !h) throw new Error('La imagen está vacía. Prueba con otra foto.');
    if (w * h > 60000000) throw new Error('La imagen es demasiado grande (' + w + '×' + h + ' px). Usa una de menos de 60 megapíxeles.');

    const giro = (await navegadorEndereza()) ? 1 : await orientacionExif(archivo);
    const esc = Math.min(1, LADO / Math.max(w, h));
    const dw = Math.max(1, Math.round(w * esc)), dh = Math.max(1, Math.round(h * esc));
    const cruzado = giro >= 5;   // 5 a 8: la foto se tomó con el celular vertical (ancho y alto se intercambian)
    const tipo = formatoWebp();
    const canvas = document.createElement('canvas');
    canvas.width = cruzado ? dh : dw;
    canvas.height = cruzado ? dw : dh;
    const ctx = canvas.getContext('2d');
    if (tipo === 'image/jpeg') { ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, canvas.width, canvas.height); }   // JPG no tiene transparencia
    const m = { 2: [-1, 0, 0, 1, dw, 0], 3: [-1, 0, 0, -1, dw, dh], 4: [1, 0, 0, -1, 0, dh],
                5: [0, 1, 1, 0, 0, 0], 6: [0, 1, -1, 0, dh, 0], 7: [0, -1, -1, 0, dh, dw], 8: [0, -1, 1, 0, 0, dw] }[giro];
    if (m) ctx.transform(...m);
    ctx.imageSmoothingEnabled = true;
    ctx.imageSmoothingQuality = 'high';
    // Reducción en pasos de la mitad: una foto de 4000 px pasada de golpe a 600 px queda «pixelada»
    let fuente = img, fw = w, fh = h;
    while (fw / 2 > dw * 1.5) {
      const paso = document.createElement('canvas');
      paso.width = Math.round(fw / 2); paso.height = Math.round(fh / 2);
      const pc = paso.getContext('2d');
      pc.imageSmoothingQuality = 'high';
      pc.drawImage(fuente, 0, 0, paso.width, paso.height);
      fuente = paso; fw = paso.width; fh = paso.height;
    }
    ctx.drawImage(fuente, 0, 0, dw, dh);

    let blob = null;
    for (const q of [0.82, 0.72, 0.62, 0.52]) {   // baja la calidad solo si hace falta para quedar cerca de 150 KB
      blob = await aBlob(canvas, tipo, q);
      if (!blob || blob.size <= OBJETIVO) break;
    }
    if (!blob) throw new Error('El navegador no pudo convertir la foto. Prueba con otra o desde otro navegador.');
    if (blob.size > MAX) throw new Error('La foto procesada pesa ' + peso(blob.size) + ' y el máximo es 5 MB. Prueba con otra.');
    const ext = blob.type === 'image/webp' ? 'webp' : blob.type === 'image/png' ? 'png' : 'jpg';
    return { blob, url: URL.createObjectURL(blob), nombre: 'foto.' + ext, ancho: canvas.width, alto: canvas.height, original: archivo.size };
  }

  async function elegir(archivo) {
    if (!archivo) return;
    const mio = ++turno;
    mostrarFallo(null);
    errorFoto('');
    procesando.hidden = false;
    try {
      const lista = await procesar(archivo);
      if (mio !== turno) { URL.revokeObjectURL(lista.url); return; }   // ya eligieron otra
      descartarNueva();
      nueva = lista;
      fProd.elements.quitar_foto.value = '';
    } catch (e) {
      if (mio !== turno) return;
      errorFoto(e.message);
    } finally {
      if (mio === turno) procesando.hidden = true;
    }
    pintarFoto();
  }
  [inFoto, inCamara].forEach((inp) => inp.addEventListener('change', () => {
    const f = inp.files[0];
    inp.value = '';   // la foto viaja procesada (no el archivo original); además permite volver a elegir la misma
    elegir(f);
  }));

  // Arrastrar y soltar (PC)
  let dentro = 0;
  zona.addEventListener('dragenter', (ev) => { ev.preventDefault(); dentro++; zona.classList.add('arrastrando'); });
  zona.addEventListener('dragover', (ev) => { ev.preventDefault(); ev.dataTransfer.dropEffect = 'copy'; });
  zona.addEventListener('dragleave', () => { if (--dentro <= 0) { dentro = 0; zona.classList.remove('arrastrando'); } });
  zona.addEventListener('drop', (ev) => {
    ev.preventDefault();
    dentro = 0;
    zona.classList.remove('arrastrando');
    const f = ev.dataTransfer.files[0];
    if (f) elegir(f);
    else errorFoto('Eso no es un archivo. Arrastra una foto desde una carpeta de tu PC.');
  });
  // Si la foto se suelta fuera del recuadro con el formulario abierto, el navegador no debe abrirla (se perdería lo escrito)
  ['dragover', 'drop'].forEach((t) => document.addEventListener(t, (ev) => { if (mProd.open) ev.preventDefault(); }));

  btnQuitar.addEventListener('click', () => {
    if (nueva) descartarNueva();                                  // descarta la recién elegida
    else fProd.elements.quitar_foto.value = '1';                  // marca la actual para quitarla
    errorFoto('');
    mostrarFallo(null);
    pintarFoto();
    SB.toast('Foto quitada. Se aplicará al guardar; si cancelas, no cambia nada.', 'info');
  });
  $('#p-categoria').addEventListener('change', pintarFoto);

  /* --- Subida con barra de progreso y reintento --- */
  const barra = $('#p-foto-progreso .barra');
  function mostrarProgreso(pct, texto) {
    $('#p-foto-progreso').hidden = pct === null;
    if (pct === null) return;
    barra.firstElementChild.style.width = pct + '%';
    barra.setAttribute('aria-valuenow', String(pct));
    $('#p-foto-progreso-texto').textContent = texto;
  }
  function mostrarFallo(msg) {
    $('#p-foto-fallo').hidden = !msg;
    $('#p-foto-fallo-texto').textContent = msg || '';
  }
  const btnGuardar = $('button[type=submit]', fProd);
  function subir(datos) {
    const xhr = new XMLHttpRequest();
    envio = { xhr, datos };
    mostrarFallo(null);
    SB.cargando(btnGuardar, true);
    mostrarProgreso(0, 'Subiendo la foto… 0 %');
    const terminar = () => { SB.cargando(btnGuardar, false); mostrarProgreso(null); if (envio) envio.xhr = null; };
    const fallar = (msg) => { terminar(); mostrarFallo(msg); $('#p-foto-fallo').scrollIntoView({ block: 'nearest', behavior: 'smooth' }); };
    xhr.open('POST', 'productos.php');
    xhr.setRequestHeader('X-SB-Ajax', '1');
    xhr.timeout = 90000;
    xhr.upload.onprogress = (e) => {
      if (!e.lengthComputable) return;
      const pct = Math.round(e.loaded / e.total * 100);
      mostrarProgreso(pct, pct < 100 ? 'Subiendo la foto… ' + pct + ' % (' + peso(e.loaded) + ' de ' + peso(e.total) + ')' : 'Guardando el producto…');
    };
    xhr.onload = () => {
      let r = null;
      try { r = JSON.parse(xhr.responseText); } catch (e) { /* respuesta no JSON */ }
      if (r && r.ok) {
        mostrarProgreso(100, '✓ Guardado. Actualizando la lista…');
        envio = null;
        location.href = r.url;   // el aviso de éxito se muestra en la lista
        return;
      }
      if (r && r.mensaje) {
        // Error que se corrige en el formulario (código repetido, foto no válida…): la foto sigue elegida
        terminar();
        envio = null;
        SB.errorEnModal(fProd, r.mensaje + (r.recargar ? '' : ' Tu foto sigue elegida: corrige y vuelve a pulsar Guardar.'));
        return;
      }
      if (/login\.php/.test(xhr.responseURL || '')) {
        fallar('Tu sesión se cerró (pasó mucho tiempo sin usar el sistema). Abre otra pestaña, inicia sesión y vuelve aquí a pulsar Reintentar.');
        return;
      }
      fallar('El servidor no pudo guardar (error ' + xhr.status + '). Espera unos segundos y pulsa Reintentar. Si se repite, recarga la página con F5.');
    };
    xhr.onerror = () => fallar('Sin conexión con el servidor. Revisa tu wifi o tus datos móviles y pulsa Reintentar: no hace falta volver a elegir la foto.');
    xhr.ontimeout = () => fallar('La subida tardó demasiado (conexión lenta). Acércate a una mejor señal y pulsa Reintentar.');
    xhr.onabort = () => terminar();
    xhr.send(datos);
  }
  $('#p-foto-reintentar').addEventListener('click', () => { if (envio && envio.datos && !envio.xhr) subir(envio.datos); });

  // Guardar con foto nueva: por JavaScript (progreso y reintento). Sin foto nueva, el formulario se envía normal.
  fProd.addEventListener('submit', (ev) => {
    if (!nueva) return;
    ev.preventDefault();
    ev.stopPropagation();   // el envío normal (app.js) no debe correr
    if (envio && envio.xhr) return;                     // ya se está subiendo
    if (!SB.validarFormulario(fProd)) return;
    const err = $('.modal-error', fProd);
    if (err) err.hidden = true;
    const datos = new FormData(fProd);
    datos.delete('foto');
    datos.append('foto', nueva.blob, nueva.nombre);
    subir(datos);
  });
  mProd.addEventListener('close', () => { if (envio && envio.xhr) { envio.xhr.abort(); SB.toast('Subida cancelada: el producto no se guardó.', 'aviso'); } envio = null; });

  // Marca: indica si es una marca ya registrada o una nueva
  const marcas = $$('#lista-marcas option').map((o) => o.value);
  const inMarca = $('#p-marca');
  const ayudaMarca = () => {
    const v = inMarca.value.trim();
    const ya = marcas.find((m) => norm(m) === norm(v));
    $('#ayuda-marca').textContent = !v ? 'Escribe y elige una de las ' + marcas.length + ' marcas registradas, o una nueva.'
      : ya ? '✓ Marca registrada: ' + ya + '.' : 'Marca nueva: se agregará a las sugerencias.';
  };
  inMarca.addEventListener('input', ayudaMarca);

  $$('[data-nuevo-producto]').forEach((b) => b.addEventListener('click', () => abrirProducto(0)));
  $$('[data-editar]').forEach((b) => b.addEventListener('click', () => abrirProducto(Number(b.dataset.editar))));
  SB.atajo('N', () => abrirProducto(0), 'Nuevo producto', { enCampos: false });

  /* ---------- Ingreso de stock con vista previa del resultado ---------- */
  const mIng = $('#modal-ingreso');
  const fIng = $('form', mIng);
  const cant = $('#mi-cantidad');
  let actual = null;

  const vistaPrevia = () => {
    if (!actual) return;
    const c = parseFloat(cant.value);
    const r = $('#mi-resultado');
    if (c > 0) {
      r.innerHTML = 'Stock resultante: <strong>' + fmtCant(Number(actual.stock_actual) + c, actual.unidad_medida) + ' ' + actual.unidad_medida + '</strong>';
    } else r.textContent = 'El stock solo sube por aquí y baja con las ventas.';
  };
  cant.addEventListener('input', vistaPrevia);

  function prepararIngreso(id) {
    actual = productos[id];
    if (!actual) return false;
    fIng.elements.id_producto.value = id;
    $('#mi-nombre').textContent = actual.codigo + ' · ' + actual.nombre;
    $('#mi-actual').textContent = 'Stock actual: ' + fmtCant(Number(actual.stock_actual), actual.unidad_medida) + ' ' + actual.unidad_medida +
      ' · mínimo ' + actual.stock_minimo + ' ' + actual.unidad_medida;
    $('#mi-unidad').textContent = actual.unidad_medida;
    const und = actual.unidad_medida === 'UND';
    cant.step = und ? '1' : '0.001';
    cant.min = und ? '1' : '0.001';
    cant.dataset.msgStep = und ? 'Este producto se vende por unidad: usa un número entero.' : 'Usa como máximo 3 decimales.';
    vistaPrevia();
    return true;
  }
  function abrirIngreso(id) {
    SB.limpiarForm(fIng);
    if (prepararIngreso(id)) SB.abrirModal('modal-ingreso');
  }
  $$('[data-ingresar]').forEach((b) => b.addEventListener('click', () => abrirIngreso(Number(b.dataset.ingresar))));

  document.addEventListener('sb:reabrir', (ev) => {
    const d = ev.detail;
    if (d.modal === 'modal-ingreso') prepararIngreso(Number(d.valores.id_producto));
    if (d.modal === 'modal-producto') {
      $('#mp-titulo').textContent = d.valores.id_producto ? 'Editar producto' : 'Nuevo producto';
      actualFoto = productos[Number(d.valores.id_producto)] || null;
      setTimeout(() => { actualizarUnidad(); desglose(); pintarFoto(); ayudaMarca(); }, 0);
    }
  });

  // Recién creado: abrir directamente el ingreso de su stock inicial
  if (SB.datos.ingresar && productos[SB.datos.ingresar]) {
    abrirIngreso(SB.datos.ingresar);
    const fila = $('tr[data-id="' + SB.datos.ingresar + '"]');
    if (fila) fila.classList.add('resaltada');
  }

  /* ---------- Kárdex (carga con fetch y spinner) ---------- */
  const TIPOS = { INGRESO: ['Ingreso', 'ok'], SALIDA_VENTA: ['Venta', 'info'], ANULACION: ['Anulación', 'aviso'], AJUSTE: ['Ajuste', 'neutro'] };
  async function abrirKardex(id) {
    const cuerpo = $('#mk-cuerpo');
    const p = productos[id];
    $('#mk-titulo').textContent = 'Movimientos · ' + (p ? p.nombre : '');
    cuerpo.innerHTML = '<div class="vacio"><span class="spinner"></span><p style="margin-top:.75rem">Cargando movimientos…</p></div>';
    SB.abrirModal('modal-kardex');
    try {
      const r = await SB.fetchJSON('api_kardex.php?id=' + id);
      if (!r.ok) throw new Error(r.mensaje);
      const u = r.producto.unidad_medida;
      if (!r.movimientos.length) {
        cuerpo.innerHTML = '<div class="vacio">' + SB.icono('info') + '<h3>Sin movimientos todavía</h3><p>Este producto aún no tiene ingresos ni ventas.</p></div>';
        return;
      }
      cuerpo.innerHTML = '<div class="tabla-wrap"><table class="tabla apilable"><thead><tr><th>Fecha</th><th>Tipo</th><th class="num">Cantidad</th><th class="num">Stock</th><th>Detalle</th></tr></thead><tbody>' +
        r.movimientos.map((m) => {
          const t = TIPOS[m.tipo] || [m.tipo, 'neutro'];
          const c = Number(m.cantidad);
          const fecha = new Date(m.fecha_mov.replace(' ', 'T'));
          return '<tr><td>' + fecha.toLocaleDateString('es-PE') + ' ' + fecha.toLocaleTimeString('es-PE', { hour: '2-digit', minute: '2-digit' }) + '</td>' +
            '<td><span class="chip chip-' + t[1] + '">' + t[0] + '</span></td>' +
            '<td class="num" style="color:' + (c < 0 ? 'var(--error)' : 'var(--ok)') + '">' + (c > 0 ? '+' : '') + fmtCant(c, u) + '</td>' +
            '<td class="num">' + fmtCant(Number(m.stock_resultante), u) + '</td>' +
            '<td>' + SB.escapar(m.comprobante ? 'Comprobante ' + m.comprobante : (m.observacion || '')) + ' <span class="muted">· ' + SB.escapar(m.usuario) + '</span></td></tr>';
        }).join('') + '</tbody></table></div>';
      SB.etiquetarTablas(cuerpo);
    } catch (e) {
      cuerpo.innerHTML = '<div class="alerta alerta-error">' + SB.icono('alert') + '<div>' + SB.escapar(e.message) + '</div></div>';
    }
  }
  $$('[data-kardex]').forEach((b) => b.addEventListener('click', () => abrirKardex(Number(b.dataset.kardex))));

  /* ---------- Ficha: acciones del administrador ---------- */
  const desdeFicha = (fn) => (p) => { SB.cerrarModal('modal-ficha'); fn(p.id_producto); };
  SB.accionesFicha = (p) => [
    { texto: 'Movimientos', icono: 'clock', clase: 'btn-sec', fn: desdeFicha(abrirKardex) },
    p.estado === 'A' ? { texto: 'Ingresar stock', icono: 'plus', clase: 'btn-sec', fn: desdeFicha(abrirIngreso) } : null,
    { texto: 'Editar', icono: 'edit', fn: desdeFicha(abrirProducto) },
  ].filter(Boolean);
})();
