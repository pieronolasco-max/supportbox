<?php
/**
 * Ayuda (F1). Manual breve de uso, según el rol: el vendedor solo ve lo que puede hacer.
 * FUNCIONALIDAD NUEVA (references/04: «El original no … tenía manual de ayuda; son mejoras opcionales»):
 * índice, buscador en vivo, pasos de cada tarea, atajos de teclado, preguntas frecuentes con los mensajes
 * reales del sistema y glosario. Los datos (fondo de caja, intentos de acceso) se leen de la configuración.
 */
require_once __DIR__ . '/includes/funciones.php';
require_once __DIR__ . '/app/caja.php';

$u = requerir_login();
$esAdmin = $u['rol'] === 'ADMIN';
$fondo = soles(fondo_caja(db()));
$k = fn(string ...$t) => implode(' + ', array_map(fn($x) => '<kbd>' . e($x) . '</kbd>', $t));

// [id, título, ícono, solo admin, html]
$secciones = [];
$secciones[] = ['inicio', 'Primeros pasos', 'home', false, '
  <p>' . ($esAdmin
        ? 'Como <strong>administrador</strong> ves todo el menú: ventas, caja, catálogo, personas, reportes y accesos. Las opciones con ★ son solo para administradores.'
        : 'Como <strong>vendedor</strong> tu menú tiene lo que usas en el mostrador: <strong>Nueva venta</strong>, <strong>Mis ventas</strong>, <strong>Mi caja</strong> y <strong>Clientes</strong>, además de cambiar tu clave y esta ayuda.') . '</p>
  <ul>
    <li>Arriba a la derecha ves el <strong>estado de la caja</strong>: <em>abierta</em> (tuya), <em>en uso</em> (de otra persona) o <em>cerrada</em>.</li>
    <li>Los avisos verdes confirman lo que hiciste; los rojos explican qué corregir. Los campos con error se marcan en rojo mientras escribes.</li>
    <li>Pasa el mouse sobre los íconos <span class="ayuda-i">?</span> y los botones para ver una explicación corta.</li>
    <li>Pulsa ' . $k('?') . ' en cualquier pantalla para ver sus atajos de teclado.</li>
  </ul>'];

$secciones[] = ['turno', 'Tu turno: abrir y cerrar la caja', 'cash', false, '
  <ol class="pasos">
    <li><strong>Abre tu caja</strong> en <a href="caja_mi.php">Mi caja</a> (' . $k('F4') . ', y luego ' . $k('A') . '). Empieza con el fondo de caja (' . e($fondo) . ') o, si ya hubo un cierre hoy, con el efectivo que se contó en ese cierre.</li>
    <li><strong>Vende</strong> en <a href="venta_nueva.php">Nueva venta</a> (' . $k('F2') . '). Sin caja abierta no se puede cobrar.</li>
    <li><strong>Cierra tu caja</strong> al terminar: cuenta el efectivo del cajón y escríbelo. El sistema te muestra en vivo si <em>cuadra</em>, <em>sobra</em> o <em>falta</em>; si hay diferencia, explica el motivo en la observación.</li>
  </ol>
  <p class="nota">Solo puede haber <strong>una caja abierta</strong> en todo el negocio. Si la tiene otra persona, debe cerrarla antes de que abras la tuya. No puedes cerrar sesión con tu caja abierta.</p>'];

$secciones[] = ['vender', 'Registrar una venta', 'cart', false, '
  <ol class="pasos">
    <li><strong>Agrega productos</strong>: toca <em>Agregar</em> en la tarjeta, o escribe nombre, marca o código (' . $k('F3') . '). Con un <strong>lector de código de barras</strong> basta con escanear: el código exacto se agrega solo. Toca la foto para ver la ficha del producto.</li>
    <li><strong>Ajusta cantidades</strong> con − / + o escribiéndolas. Los productos por <strong>unidad</strong> van en enteros; los por <strong>kilo</strong> aceptan hasta 3 decimales (0.750 = 750 g). No puedes pasar del stock disponible.</li>
    <li><strong>Elige el cliente</strong> (' . $k('F8') . '): escribe su DNI, RUC o nombre. Si no existe, elige <em>Registrar</em> y queda elegido sin salir de la venta.</li>
    <li><strong>Comprobante</strong>: la <em>boleta</em> sirve para cualquier cliente; la <em>factura</em> solo para clientes con RUC.</li>
    <li><strong>Medio de pago</strong> (' . $k('Alt', '1') . ' a ' . $k('Alt', '4') . '). En efectivo escribe lo que te dieron (o usa los montos rápidos) y verás el vuelto.</li>
    <li><strong>Cobra</strong> con ' . $k('F9') . ', revisa el resumen y confirma. Se muestra el ticket listo para imprimir (' . $k('P') . '); con ' . $k('Enter') . ' empiezas la siguiente venta.</li>
  </ol>
  <p class="nota">Si recargas la página por error, la venta que estabas armando se recupera. Los precios ya incluyen el IGV (18 %); el sistema recalcula todo al cobrar.</p>'];

$secciones[] = ['historial', $esAdmin ? 'Historial y reimpresión' : 'Mis ventas y reimpresión', 'receipt', false, '
  <p>En <a href="ventas.php">' . ($esAdmin ? 'Historial' : 'Mis ventas') . '</a> filtras por fechas (Hoy, 7 días, 30 días) y por medio de pago' . ($esAdmin ? ' o cajero' : '') . ', y buscas por número de comprobante, cliente o documento. ' .
  ($esAdmin ? 'Ves las ventas de todo el negocio.' : 'Solo ves las ventas que cobraste tú.') . '</p>
  <p>Abre una venta (👁) para ver su ticket y <strong>reimprimirlo</strong> con ' . $k('P') . '. Al imprimir solo sale el ticket de 80 mm.</p>'];

if ($esAdmin) {
    $secciones[] = ['anular', 'Anular una venta', 'ban', true, '
  <p>Si hubo un error al cobrar o una devolución, abre la venta (o usa 🚫 en el historial) y elige <strong>Anular</strong> (' . $k('A') . ' en el detalle). El <strong>motivo es obligatorio</strong> (máximo 200 caracteres).</p>
  <ul><li>El stock de sus productos vuelve al inventario.</li><li>La venta deja de contar en la caja, en el inicio y en los reportes.</li><li>No se puede deshacer ni anular dos veces. El comprobante queda marcado como ANULADA.</li></ul>'];
}

$secciones[] = ['clientes', 'Clientes y documentos', 'users', false, '
  <p>Registra clientes en <a href="clientes.php">Clientes</a> o desde la venta. El sistema avisa si el documento ya existe.</p>
  <table class="tabla tabla-ayuda"><thead><tr><th>Documento</th><th>Formato</th><th>Ejemplo</th></tr></thead><tbody>
    <tr><td>DNI</td><td>8 dígitos</td><td class="mono">45871236</td></tr>
    <tr><td>RUC</td><td>11 dígitos; empieza por 10, 15, 17 o 20</td><td class="mono">20512345678</td></tr>
    <tr><td>Carné de extranjería</td><td>De 9 a 12 letras o números</td><td class="mono">001234567</td></tr>
  </tbody></table>
  <p class="nota">Para emitir <strong>factura</strong> el cliente debe tener RUC.' . ($esAdmin ? ' Un cliente inactivo no aparece al vender.' : '') . '</p>'];

if ($esAdmin) {
    $secciones[] = ['catalogo', 'Productos, categorías y stock', 'box', true, '
  <ul>
    <li><strong>Categorías</strong>: cada una tiene ícono y color, que se ven en los filtros de Nueva venta. No se puede desactivar una categoría con productos activos.</li>
    <li><strong>Productos</strong>: código, nombre, marca, unidad (UND o KG), precio con IGV y stock mínimo. Puedes poner una <strong>foto</strong>: en el celular o la tablet con <em>Tomar foto</em> o <em>Elegir de la galería</em>; en la PC, arrastrándola al recuadro o con <em>Elegir archivo</em>. Antes de enviarla se endereza y se reduce a 600 px, así sube rápido incluso con datos móviles.</li>
    <li><strong>Ingresar stock</strong> con el botón + de cada producto (solo productos activos; UND en enteros). Cada movimiento queda en el kardex del producto.</li>
    <li>Un producto está en <strong>stock bajo</strong> cuando su stock es igual o menor a su mínimo; lo ves en el Inicio y en Reportes.</li>
    <li>Los productos no se borran: se <strong>desactivan</strong> y dejan de aparecer en la venta.</li>
  </ul>'];
    $secciones[] = ['empleados', 'Empleados y accesos', 'badge', true, '
  <ul>
    <li>Crea usuarios con rol <strong>Vendedor</strong> o <strong>Administrador</strong>. Nadie puede cambiar su propio rol ni desactivarse a sí mismo.</li>
    <li>La contraseña debe tener entre 6 y 40 caracteres. Si alguien la olvida, usa <strong>Restablecer clave</strong> en Empleados.</li>
    <li>Tras <strong>' . (int) MAX_INTENTOS . ' intentos fallidos</strong> la cuenta se bloquea ' . (int) MINUTOS_BLOQUEO . ' minutos. Puedes <strong>desbloquearla</strong> antes desde Empleados.</li>
    <li>En <a href="accesos.php">Accesos</a> ves quién entró, cuándo y los intentos fallidos.</li>
  </ul>'];
    $secciones[] = ['reportes', 'Reportes', 'chart', true, '
  <p>En <a href="reportes.php">Reportes</a> tienes cinco: <strong>ventas por día</strong>, <strong>por medio de pago</strong>, <strong>por vendedor</strong>, <strong>más vendidos</strong> y <strong>stock bajo</strong>. Cambia de reporte con las teclas ' . $k('1') . ' a ' . $k('5') . ', elige el periodo e imprime con ' . $k('P') . '. Solo cuentan las ventas emitidas.</p>
  <p>En <a href="cierres.php">Cierres de caja</a> revisas cada turno: cuánto se vendió, cuánto se esperaba en efectivo y cuánto se contó.</p>'];
}

$atajos = [
    [$k('F1'), 'Abrir esta ayuda'], [$k('?'), 'Ver los atajos de la pantalla actual'], [$k('/'), 'Ir al buscador de la pantalla'],
    [$k('F2'), 'Nueva venta'], [$k('F4'), 'Mi caja'], [$k('Esc'), 'Cerrar ventanas y avisos'], [$k('Ctrl', 'Enter'), 'Guardar el formulario en el que escribes'],
    [$k('F3') . ' · ' . $k('F8') . ' · ' . $k('F9'), 'En Nueva venta: buscar producto · buscar cliente · cobrar'],
    [$k('Alt', '1') . '…' . $k('Alt', '4'), 'En Nueva venta: efectivo, tarjeta, Yape/Plin, transferencia'],
    [$k('A') . ' · ' . $k('C'), 'En Mi caja: abrir la caja · ir a cerrarla'],
    [$k('P'), 'Imprimir el ticket' . ($esAdmin ? ' o el reporte' : '')],
];
if ($esAdmin) {
    $atajos[] = [$k('A'), 'En el detalle de una venta: anularla'];
    $atajos[] = [$k('1') . '…' . $k('5'), 'En Reportes: cambiar de reporte'];
}

// Preguntas frecuentes: [pregunta, respuesta, solo admin]
$faq = [
    ['Dice «La caja ya está abierta por …» y no puedo abrir la mía', 'Solo puede haber una caja abierta en el negocio. Pide a esa persona que cierre la suya en Mi caja.' . ($esAdmin ? '' : ' Si no está, avisa al administrador.'), false],
    ['No me deja cerrar sesión', 'Tienes tu caja abierta. Ciérrala primero en Mi caja (cuenta el efectivo); después podrás salir.', false],
    ['Dice «Stock insuficiente» al cobrar', 'Otra venta se llevó parte del stock mientras armabas la tuya. Baja la cantidad a lo disponible' . ($esAdmin ? ' o ingresa stock en Productos.' : ' o avisa al administrador para que ingrese stock.'), false],
    ['No puedo elegir «Factura»', 'La factura solo se emite a clientes con RUC. Elige un cliente con RUC o regístralo; si no tiene, usa boleta.', false],
    ['Dice «La página caducó por seguridad»', 'La página estuvo abierta mucho tiempo o se cerró la sesión. Recárgala con F5 y vuelve a intentarlo; la venta en curso se recupera.', false],
    ['Me equivoqué en una venta ya cobrada', $esAdmin ? 'Anúlala con un motivo (devuelve el stock) y vuelve a registrarla bien.' : 'Solo un administrador puede anularla. Avísale con el número de comprobante; luego registra la venta correcta.', false],
    ['El cierre no cuadra', 'Revisa el efectivo contado y las ventas del turno en Mi caja: solo cuenta el efectivo (tarjeta, Yape/Plin y transferencias no están en el cajón). Si la diferencia es real, explícala en la observación.', false],
    ['Mi cuenta está bloqueada', 'Se bloquea ' . (int) MINUTOS_BLOQUEO . ' minutos tras ' . (int) MAX_INTENTOS . ' intentos fallidos. Espera ese tiempo o ' . ($esAdmin ? 'desbloquéala desde Empleados.' : 'pide al administrador que la desbloquee.'), false],
    ['Olvidé mi contraseña', $esAdmin ? 'Otro administrador puede restablecerla en Empleados. Si eres el único, usa crear_admin.php en la PC del servidor (lee el README).' : 'Pide al administrador que la restablezca en Empleados. Luego cámbiala en «Cambiar mi clave».', false],
    ['La foto del producto no se sube', 'Si se cortó la conexión, la foto sigue elegida: pulsa «Reintentar». Si el iPhone la guardó como HEIC, usa «Tomar foto» o «Elegir de la galería» (el iPhone la convierte sola). Si dice que la página caducó, recarga con F5.', true],
];
$glosario = [
    ['IGV', 'Impuesto General a las Ventas: 18 %. Los precios ya lo incluyen.'],
    ['Op. gravada', 'El total sin IGV (base imponible). Total = Op. gravada + IGV.'],
    ['Boleta / Factura', 'Comprobantes de venta. La factura es solo para clientes con RUC. En supportBox son comprobantes internos, no electrónicos de SUNAT.'],
    ['Monto de apertura', 'Efectivo con que empieza la caja: el fondo de caja (' . $fondo . ') o lo contado en el último cierre del día.'],
    ['Efectivo esperado', 'Monto de apertura + ventas en efectivo del turno (sin anuladas).'],
    ['Diferencia', 'Efectivo contado − efectivo esperado. Positiva: sobra; negativa: falta.'],
    ['Stock mínimo', 'Cantidad a partir de la cual el producto se marca como stock bajo para reponerlo.'],
    ['Venta anulada', 'Venta cancelada por un administrador con motivo. Devuelve el stock y no suma en caja ni reportes.'],
];

pagina_inicio($u, 'Ayuda', 'ayuda', [
    'subtitulo' => 'Cómo usar ' . APP_NOMBRE . ($esAdmin ? ' como administrador.' : ' en el mostrador.') . ' Busca un tema o elige uno del índice.',
    'atajos' => [['tecla' => '/', 'texto' => 'Buscar en la ayuda']],
]);
?>
<div class="ayuda-pagina">
  <nav class="tarjeta ayuda-indice" aria-label="Temas de ayuda">
    <div class="control buscador">
      <?= icono('search') ?>
      <input type="search" id="buscar-ayuda" placeholder="Buscar un tema…" aria-label="Buscar en la ayuda" data-buscar data-autofoco autocomplete="off">
    </div>
    <ul>
      <?php foreach ($secciones as [$id, $titulo, $ico, $soloAdmin]): ?>
        <li><a href="#<?= $id ?>"><?= icono($ico) ?> <?= e($titulo) ?><?= $soloAdmin ? ' <span class="menu-admin">★</span>' : '' ?></a></li>
      <?php endforeach; ?>
      <li><a href="#atajos"><?= icono('keyboard') ?> Atajos de teclado</a></li>
      <li><a href="#faq"><?= icono('help') ?> Preguntas frecuentes</a></li>
      <li><a href="#glosario"><?= icono('info') ?> Glosario</a></li>
    </ul>
  </nav>

  <div class="ayuda-contenido">
    <p class="ayuda-sin" id="ayuda-sin" hidden></p>
    <?php foreach ($secciones as [$id, $titulo, $ico, $soloAdmin, $html]): ?>
      <section class="tarjeta ayuda-seccion" id="<?= $id ?>" data-ayuda>
        <div class="tarjeta-cab"><h2><?= icono($ico) ?> <?= e($titulo) ?></h2><?= $soloAdmin ? chip('Solo administrador', 'neutro') : '' ?></div>
        <?= $html ?>
      </section>
    <?php endforeach; ?>

    <section class="tarjeta ayuda-seccion" id="atajos" data-ayuda>
      <div class="tarjeta-cab"><h2><?= icono('keyboard') ?> Atajos de teclado</h2></div>
      <p>Las teclas de una sola letra funcionan cuando no estás escribiendo en un campo.</p>
      <dl class="lista-atajos">
        <?php foreach ($atajos as [$tecla, $texto]): ?><dt><?= $tecla ?></dt><dd><?= e($texto) ?></dd><?php endforeach; ?>
      </dl>
    </section>

    <section class="tarjeta ayuda-seccion" id="faq" data-ayuda>
      <div class="tarjeta-cab"><h2><?= icono('help') ?> Preguntas frecuentes</h2></div>
      <?php foreach ($faq as [$p, $r, $soloAdmin]): if ($soloAdmin && !$esAdmin) continue; ?>
        <details class="faq" data-ayuda-item><summary><?= e($p) ?></summary><p><?= e($r) ?></p></details>
      <?php endforeach; ?>
    </section>

    <section class="tarjeta ayuda-seccion" id="glosario" data-ayuda>
      <div class="tarjeta-cab"><h2><?= icono('info') ?> Glosario</h2></div>
      <dl class="glosario">
        <?php foreach ($glosario as [$t, $d]): ?><div data-ayuda-item><dt><?= e($t) ?></dt><dd><?= e($d) ?></dd></div><?php endforeach; ?>
      </dl>
    </section>
  </div>
</div>
<?php pagina_fin(['assets/js/ayuda.js']); ?>
