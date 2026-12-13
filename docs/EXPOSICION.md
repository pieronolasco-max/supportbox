# supportBox: exposición «Las 10 heurísticas de Nielsen»

**Duración:** unos 12 minutos · **Integrantes:** 5 · **Idioma:** inglés (con notas)
**Sitio:** https://diu-grupo5-unmsm.freehosting.dev · **Plan B:** http://localhost/supportbox (XAMPP)

> Cómo leer este guion: cada texto en inglés (**EN**) lleva debajo su traducción (*ES*). Las frases son cortas a propósito: se pueden leer de las notas sin problema. Lo que está entre corchetes [así] es una acción en la pantalla, no se lee.

---

## 1. Plan de tiempos y reparto

La demostración sigue el flujo real de un día de trabajo, así que cada integrante continúa donde terminó el anterior.

| Integrante | Tiempo | Pantallas | Heurísticas |
|---|---|---|---|
| **Integrante 1** | 0:00 – 2:45 | Introducción · Login · Inicio | 9 · 1 |
| **Integrante 2** | 2:45 – 4:45 | Mi caja (abrir) · Nueva venta (cuadrícula con fotos, ficha) | 2 · 6 |
| **Integrante 3** | 4:45 – 7:00 | Nueva venta (carrito, vuelto) · Ticket | 5 · 7 |
| **Integrante 4** | 7:00 – 9:15 | Historial y anulación · Cierre de caja | 3 · 4 |
| **Integrante 5** | 9:15 – 12:00 | Ayuda (F1) · Vista del vendedor · Conclusión | 10 · 8 |

---

## 2. Guion por integrante

### Integrante 1: introducción, login e inicio (≈ 2 min 45 s)

**Pantalla:** login (`login.php`) → Inicio (`index.php`). Se entra como **admin**.

**Acciones en vivo**
1. Mostrar la pantalla de login con la mascota.
2. Escribir el usuario y una contraseña **equivocada** (solo una vez) → aparece el mensaje de error.
3. Activar Bloq Mayús en el campo de contraseña → aparece el aviso «Mayús está activado». Desactivarlo.
4. Entrar con la contraseña correcta → Inicio con el aviso verde «Listo».
5. Señalar arriba a la derecha el estado «Caja cerrada» y los indicadores del día.

**Introducción**

> **EN:** Good morning, everyone. We are Group 5. Today we will present supportBox, a web system for small markets.
> *ES: Buenos días a todos. Somos el Grupo 5. Hoy presentaremos supportBox, un sistema web para minimarkets.*

> **EN:** Many small markets in Peru still write their sales in a notebook. They don't know their stock, and at night the cash in the drawer often does not match.
> *ES: Muchos minimarkets en el Perú todavía anotan sus ventas en un cuaderno. No conocen su stock y, en la noche, el dinero del cajón muchas veces no cuadra.*

> **EN:** supportBox helps them sell, control the stock and close the cash register every day. It works on a computer, a tablet or a phone.
> *ES: supportBox les ayuda a vender, controlar el stock y cerrar la caja todos los días. Funciona en una computadora, una tablet o un celular.*

> **EN:** The interface is in Spanish, because the system is made for Peruvian minimarkets. Don't worry: we will translate the screen texts for you.
> *ES: La interfaz está en español porque el sistema está hecho para minimarkets peruanos. No se preocupen: les traduciremos los textos de la pantalla.*

> **EN:** We designed every screen with the 10 usability heuristics of Jakob Nielsen. We will show all ten during one normal workday.
> *ES: Diseñamos cada pantalla con las 10 heurísticas de usabilidad de Jakob Nielsen. Mostraremos las diez durante un día normal de trabajo.*

**Heurística 9: Help users recognize, diagnose, and recover from errors**

> **EN:** Let's start with the login. I will type a wrong password on purpose.
> *ES: Empecemos con el inicio de sesión. Voy a escribir una contraseña equivocada a propósito.*

> **EN:** The message says: "Incorrect username or password". It is clear, it is in plain language, and it does not give hints to an attacker.
> *ES: El mensaje dice: «Usuario o contraseña incorrectos». Es claro, usa lenguaje sencillo y no le da pistas a un atacante.*

> **EN:** Also, if Caps Lock is on, the system warns us before we make the mistake. And this box explains what to do if we forget the password: ask an administrator. After five failed attempts, the account is locked for fifteen minutes.
> *ES: Además, si Bloq Mayús está activado, el sistema nos avisa antes de equivocarnos. Y este recuadro explica qué hacer si olvidamos la contraseña: pedírsela a un administrador. Tras cinco intentos fallidos, la cuenta se bloquea quince minutos.*

> **EN:** This is heuristic number nine: help users recognize, diagnose, and recover from errors.
> *ES: Esta es la heurística número nueve: ayudar a los usuarios a reconocer, diagnosticar y recuperarse de los errores.*

**Heurística 1: Visibility of system status**

> **EN:** Now I log in correctly. A green message says "Listo", which means "Done". The system always tells us what happened.
> *ES: Ahora entro correctamente. Un mensaje verde dice «Listo». El sistema siempre nos dice qué pasó.*

> **EN:** At the top, we can see "Caja cerrada", "Cash register closed". And here we see today's sales, the products with low stock, and the voided sales.
> *ES: Arriba vemos «Caja cerrada». Y aquí vemos las ventas de hoy, los productos con stock bajo y las ventas anuladas.*

> **EN:** This is heuristic number one: visibility of system status. The user always knows the state of the store.
> *ES: Esta es la heurística número uno: visibilidad del estado del sistema. El usuario siempre conoce el estado de la tienda.*

**Transición**

> **EN:** But the cash register is closed, so we cannot sell yet. [Integrante 2] will open it.
> *ES: Pero la caja está cerrada, así que todavía no podemos vender. [Integrante 2] la va a abrir.*

---

### Integrante 2: abrir caja y cuadrícula de productos (≈ 2 min)

**Pantalla:** Mi caja (`caja_mi.php`) → Nueva venta (`venta_nueva.php`).

**Acciones en vivo**
1. Pulsar **F4** (o «Mi caja» en el menú) → «Abrir caja» con el «Monto de apertura» (S/ 100.00).
2. Abrir la caja → el estado de arriba cambia a caja abierta.
3. Pulsar **F2** → Nueva venta: cuadrícula de productos con fotos.
4. Tocar un filtro de categoría (por ejemplo, «Bebidas»), luego «Todas».
5. Tocar la foto de un producto → se abre su ficha. Cerrarla.

**Heurística 2: Match between system and the real world**

> **EN:** Every morning, the cashier puts some money in the drawer to give change. Here it is the same: "Monto de apertura", "Opening amount". It is one hundred soles.
> *ES: Cada mañana, el cajero pone algo de dinero en el cajón para dar vuelto. Aquí es igual: «Monto de apertura». Son cien soles.*

> **EN:** The system uses the words of a real Peruvian store: soles, "boleta" and "factura", Yape and Plin, kilos for rice and sugar. Each category has a familiar icon, like a bottle for drinks.
> *ES: El sistema usa las palabras de una tienda peruana real: soles, boleta y factura, Yape y Plin, kilos para el arroz y el azúcar. Cada categoría tiene un ícono conocido, como una botella para las bebidas.*

> **EN:** This is heuristic number two: match between the system and the real world.
> *ES: Esta es la heurística número dos: coincidencia entre el sistema y el mundo real.*

**Heurística 6: Recognition rather than recall**

> **EN:** Now I press F2 to open "Nueva venta", "New sale". The cashier does not need to remember codes or prices.
> *ES: Ahora presiono F2 para abrir «Nueva venta». El cajero no necesita recordar códigos ni precios.*

> **EN:** Every product has a photo, its brand and its price. I can filter by category. If I tap the photo, I see the product card with the stock.
> *ES: Cada producto tiene foto, marca y precio. Puedo filtrar por categoría. Si toco la foto, veo la ficha del producto con su stock.*

> **EN:** This is heuristic number six: recognition rather than recall. It is easier to recognize a picture than to remember a code.
> *ES: Esta es la heurística número seis: reconocer antes que recordar. Es más fácil reconocer una imagen que recordar un código.*

**Transición**

> **EN:** Now we have a customer. [Integrante 3] will make the sale.
> *ES: Ahora tenemos un cliente. [Integrante 3] va a hacer la venta.*

---

### Integrante 3: carrito, vuelto y ticket (≈ 2 min 15 s)

**Pantalla:** Nueva venta (`venta_nueva.php`) → ventana «Venta registrada» con el ticket.

**Acciones en vivo**
1. Pulsar **F3** y buscar un producto por nombre; agregarlo. Agregar otro con «Agregar».
2. Intentar subir la cantidad por encima del stock → aviso «Solo hay … ».
3. **F8**: buscar un cliente por DNI. Elegir «Factura» con un cliente sin RUC → vuelve a boleta con el aviso.
4. **Alt+1** (efectivo). Escribir un monto menor al total → «Falta». Luego un monto mayor → «Vuelto».
5. **F9** para cobrar → «Venta registrada» → «Imprimir» (ticket de 80 mm). Cerrar la ventana.

**Heurística 5: Error prevention**

> **EN:** I add products to the cart. Look: if I try to sell more than we have, the system stops me. It says "Solo hay…", "There are only…".
> *ES: Agrego productos al carrito. Miren: si intento vender más de lo que tenemos, el sistema me detiene. Dice «Solo hay…».*

> **EN:** Products that are out of stock cannot be added. An invoice, "factura", is only for customers with a RUC, the tax number of a company. If the customer has no RUC, the system changes it to a receipt, "boleta".
> *ES: Los productos agotados no se pueden agregar. La factura es solo para clientes con RUC, el número tributario de una empresa. Si el cliente no tiene RUC, el sistema la cambia a boleta.*

> **EN:** The customer pays cash. If the money is not enough, we see "Falta", "Missing", and we cannot charge. With twenty soles, we see the change, "Vuelto", right away.
> *ES: El cliente paga en efectivo. Si el dinero no alcanza, vemos «Falta» y no podemos cobrar. Con veinte soles, vemos el vuelto al instante.*

> **EN:** This is heuristic number five: error prevention. It is better to avoid the error than to show an error message.
> *ES: Esta es la heurística número cinco: prevención de errores. Es mejor evitar el error que mostrar un mensaje de error.*

**Heurística 7: Flexibility and efficiency of use**

> **EN:** A new cashier uses the mouse or touches the screen. An expert cashier uses the keyboard: F3 to search, F8 for the customer, Alt plus a number for the payment method, and F9 to charge. A barcode scanner also works.
> *ES: Un cajero nuevo usa el mouse o toca la pantalla. Un cajero experto usa el teclado: F3 para buscar, F8 para el cliente, Alt más un número para el medio de pago y F9 para cobrar. También funciona un lector de código de barras.*

> **EN:** [F9] The sale is registered, and here is the ticket, ready to print. This is heuristic number seven: flexibility and efficiency of use.
> *ES: [F9] La venta queda registrada y aquí está el ticket, listo para imprimir. Esta es la heurística número siete: flexibilidad y eficiencia de uso.*

**Transición**

> **EN:** But what if we make a mistake in a sale? [Integrante 4] will show you.
> *ES: ¿Pero qué pasa si nos equivocamos en una venta? [Integrante 4] se los mostrará.*

---

### Integrante 4: historial, anulación y cierre de caja (≈ 2 min 15 s)

**Pantalla:** Historial (`ventas.php`) → detalle de la venta (`venta_ver.php`) → Mi caja (`caja_mi.php`).

**Acciones en vivo**
1. Menú «Historial» → filtros por fecha y medio de pago; buscar el comprobante recién hecho.
2. Abrir la venta → «Anular venta» → aparece la ventana con «Motivo de la anulación».
3. Pulsar «Cancelar» primero (no pasa nada). Volver a pulsar «Anular venta», escribir el motivo y «Sí, anular» → estado «Anulada».
4. **F4** → «Cerrar caja» → escribir el «Efectivo contado»: probar un monto que no cuadre («Faltan …») y luego el exacto («¡Cuadra exacto!»). Cerrar la caja.

**Heurística 3: User control and freedom**

> **EN:** This is the "Historial", the "Sales history". I find the sale that we just made.
> *ES: Este es el Historial de ventas. Busco la venta que acabamos de hacer.*

> **EN:** Imagine the cashier charged the wrong product. The administrator can void the sale: "Anular venta", "Void sale".
> *ES: Imaginen que el cajero cobró el producto equivocado. El administrador puede anular la venta.*

> **EN:** First, the system asks for confirmation. I can still say no: I press "Cancel" and nothing changes. Now I do it again, write the reason, and confirm.
> *ES: Primero, el sistema pide confirmación. Todavía puedo decir que no: presiono «Cancelar» y nada cambia. Ahora lo hago de nuevo, escribo el motivo y confirmo.*

> **EN:** The sale is now "Anulada", "Voided", and the products go back to the stock. This is heuristic number three: user control and freedom. There is always an emergency exit.
> *ES: La venta ahora está «Anulada» y los productos vuelven al stock. Esta es la heurística número tres: control y libertad del usuario. Siempre hay una salida de emergencia.*

**Heurística 4: Consistency and standards**

> **EN:** At the end of the day, we close the cash register. I count the money and type it here: "Efectivo contado", "Counted cash".
> *ES: Al final del día cerramos la caja. Cuento el dinero y lo escribo aquí: «Efectivo contado».*

> **EN:** If something is missing, the message is red. If it matches, the message is green: "¡Cuadra exacto!", "It matches exactly!".
> *ES: Si falta algo, el mensaje es rojo. Si cuadra, el mensaje es verde: «¡Cuadra exacto!».*

> **EN:** These are the same colors, buttons and windows that we use on every screen: green is OK, yellow is a warning, red is a problem. The confirmation window is always the same, too.
> *ES: Son los mismos colores, botones y ventanas que usamos en todas las pantallas: verde es correcto, amarillo es una advertencia y rojo es un problema. La ventana de confirmación también es siempre la misma.*

> **EN:** This is heuristic number four: consistency and standards. Users learn it once and use it everywhere.
> *ES: Esta es la heurística número cuatro: consistencia y estándares. Los usuarios lo aprenden una vez y lo usan en todas partes.*

**Transición**

> **EN:** And if a new employee has a question? [Integrante 5] will show you our help.
> *ES: ¿Y si un empleado nuevo tiene una duda? [Integrante 5] les mostrará nuestra ayuda.*

---

### Integrante 5: ayuda F1, vista del vendedor y conclusión (≈ 2 min 45 s)

**Pantalla:** Ayuda (`ayuda.php`) → cerrar sesión → login como **lucia.ramirez** (vendedora) → Nueva venta / menú.

**Acciones en vivo**
1. Pulsar **F1** desde cualquier pantalla → Ayuda.
2. Escribir «factura» en el buscador → se abre la pregunta que corresponde.
3. Pulsar **?** → panel de atajos de teclado. Cerrarlo.
4. «Cerrar sesión» → entrar como vendedora.
5. Mostrar el menú corto. Escribir en la barra de direcciones `/productos.php` → «No tienes permiso para ver esta página».

**Heurística 10: Help and documentation**

> **EN:** I press F1 on any screen and the help opens. It is short and organized by tasks: open the cash register, sell, close the cash register.
> *ES: Presiono F1 en cualquier pantalla y se abre la ayuda. Es breve y está organizada por tareas: abrir la caja, vender, cerrar la caja.*

> **EN:** I can search. I type "factura" and the right answer opens. And with the question mark key, I see all the keyboard shortcuts.
> *ES: Puedo buscar. Escribo «factura» y se abre la respuesta correcta. Y con la tecla del signo de interrogación veo todos los atajos de teclado.*

> **EN:** This is heuristic number ten: help and documentation.
> *ES: Esta es la heurística número diez: ayuda y documentación.*

**Heurística 8: Aesthetic and minimalist design**

> **EN:** Now I log in as Lucía, a seller. Look at the menu: for her work, she only sees four options: "New sale", "My sales", "My cash register" and "Customers". The rest is her account and the help.
> *ES: Ahora entro como Lucía, una vendedora. Miren el menú: para su trabajo solo ve cuatro opciones: «Nueva venta», «Mis ventas», «Mi caja» y «Clientes». Lo demás es su cuenta y la ayuda.*

> **EN:** She does not see reports, employees or prices to edit. She sees only what she needs for her job. If she tries to open an admin page, the system says: "You don't have permission".
> *ES: No ve reportes, empleados ni precios para editar. Solo ve lo que necesita para su trabajo. Si intenta abrir una página de administrador, el sistema dice: «No tienes permiso».*

> **EN:** The screens are clean: white space, big buttons and only the important information. This is heuristic number eight: aesthetic and minimalist design.
> *ES: Las pantallas son limpias: espacio en blanco, botones grandes y solo la información importante. Esta es la heurística número ocho: diseño estético y minimalista.*

**Conclusión**

> **EN:** To finish: today we saw a full workday in a minimarket, from the login to the closing of the cash register.
> *ES: Para terminar: hoy vimos un día completo de trabajo en un minimarket, desde el inicio de sesión hasta el cierre de caja.*

> **EN:** We showed the ten heuristics in a real system. They are not only theory: they help a cashier work faster, make fewer mistakes and trust the system.
> *ES: Mostramos las diez heurísticas en un sistema real. No son solo teoría: ayudan a un cajero a trabajar más rápido, a equivocarse menos y a confiar en el sistema.*

> **EN:** supportBox is online now, with HTTPS. Thank you very much. Do you have any questions?
> *ES: supportBox ya está en línea, con HTTPS. Muchas gracias. ¿Tienen alguna pregunta?*

---

## 3. Tabla resumen

| # | Heurística (inglés · español) | Definición en una línea | Pantalla | Elemento que la cumple | Presenta |
|---|---|---|---|---|---|
| 1 | **Visibility of system status** · Visibilidad del estado del sistema | El sistema siempre informa qué está pasando. | Inicio | Estado «Caja cerrada/abierta» arriba, indicadores del día, aviso verde «Listo» | Integrante 1 |
| 2 | **Match between system and the real world** · Coincidencia entre el sistema y el mundo real | Usa las palabras y los objetos del usuario. | Mi caja, Nueva venta | «Monto de apertura», soles, boleta/factura, Yape/Plin, KG, íconos de categoría | Integrante 2 |
| 3 | **User control and freedom** · Control y libertad del usuario | Siempre hay una salida para corregir un error. | Historial, detalle de venta | «Anular venta» con motivo, botón «Cancelar», el stock vuelve | Integrante 4 |
| 4 | **Consistency and standards** · Consistencia y estándares | Lo mismo se ve y funciona igual en todas partes. | Cierre de caja (y todas) | Colores verde/amarillo/rojo, mismos botones y ventana de confirmación | Integrante 4 |
| 5 | **Error prevention** · Prevención de errores | Mejor evitar el error que avisarlo después. | Nueva venta | Límite de stock («Solo hay…»), agotados bloqueados, factura solo con RUC, «Falta» impide cobrar | Integrante 3 |
| 6 | **Recognition rather than recall** · Reconocer antes que recordar | Mostrar opciones en lugar de obligar a recordarlas. | Nueva venta | Cuadrícula con fotos, marca y precio; filtros por categoría; ficha del producto | Integrante 2 |
| 7 | **Flexibility and efficiency of use** · Flexibilidad y eficiencia de uso | Sirve al novato y acelera al experto. | Nueva venta | F3, F8, F9, Alt+1…4, lector de código de barras, panel «?» | Integrante 3 |
| 8 | **Aesthetic and minimalist design** · Diseño estético y minimalista | Solo la información necesaria. | Vista del vendedor | Menú del vendedor con solo 4 opciones de trabajo, pantallas limpias, «No tienes permiso» | Integrante 5 |
| 9 | **Help users recognize, diagnose, and recover from errors** · Ayudar a reconocer, diagnosticar y recuperarse de errores | Mensajes claros con la causa y la solución. | Login | «Usuario o contraseña incorrectos», aviso de Bloq Mayús, recuadro «¿Olvidaste tu contraseña…?» | Integrante 1 |
| 10 | **Help and documentation** · Ayuda y documentación | Ayuda fácil de buscar y centrada en tareas. | Ayuda | F1 desde cualquier pantalla, buscador, preguntas frecuentes, atajos | Integrante 5 |

---

## 4. Textos de la pantalla traducidos

| En pantalla (español) | En inglés |
|---|---|
| Iniciar sesión · Usuario · Contraseña · Ingresar | Log in · Username · Password · Enter |
| Usuario o contraseña incorrectos | Incorrect username or password |
| Mayús está activado | Caps Lock is on |
| Listo | Done |
| Inicio | Home |
| Caja cerrada / Caja abierta | Cash register closed / open |
| Mi caja · Abrir caja · Cerrar caja | My cash register · Open register · Close register |
| Monto de apertura | Opening amount |
| Nueva venta | New sale |
| Agregar · Carrito · Vaciar | Add · Cart · Empty |
| Agotado · Solo hay… | Out of stock · There are only… |
| Cliente · Comprobante | Customer · Sales document |
| Boleta · Factura | Sales receipt · Invoice |
| Medio de pago: Efectivo, Tarjeta, Yape / Plin, Transferencia | Payment method: Cash, Card, Yape / Plin (mobile wallets), Bank transfer |
| Recibido del cliente · Falta · Vuelto | Received from customer · Missing · Change |
| Cobrar · Venta registrada · Imprimir | Charge · Sale registered · Print |
| Historial · Mis ventas | Sales history · My sales |
| Anular venta · Motivo de la anulación · Sí, anular · Anulada | Void sale · Reason for voiding · Yes, void it · Voided |
| Efectivo contado · ¡Cuadra exacto! · Sobran / Faltan | Counted cash · It matches exactly! · Over / Short |
| Ayuda · Buscar un tema… | Help · Search a topic… |
| Clientes · Productos · Reportes · Empleados | Customers · Products · Reports · Employees |
| No tienes permiso para ver esta página | You don't have permission to see this page |
| Cerrar sesión | Log out |

---

## 5. Glosario

La pronunciación está escrita «a la española», como ayuda aproximada; la sílaba fuerte va en MAYÚSCULAS.

| Inglés | Español | Pronunciación aproximada |
|---|---|---|
| cash register | caja registradora / la caja | *kash RÉ-yis-ter* |
| cash drawer | cajón del dinero | *kash DROR* |
| cashier | cajero, cajera | *ka-SHÍR* |
| sale | venta | *SÉIL* |
| receipt | boleta, comprobante | *ri-SÍT* (la «p» no suena) |
| invoice | factura | *ÍN-vois* |
| tax (IGV, sales tax) | impuesto (IGV) | *TAKS* |
| change | vuelto | *CHÉINCH* |
| stock | stock, existencias | *STOK* |
| out of stock / low stock | agotado / stock bajo | *áut ov STOK / lóu STOK* |
| shopping cart | carrito de compras | *SHÓ-ping KART* |
| to void a sale | anular una venta | *tu VÓID a séil* |
| refund | devolución de dinero | *RÍ-fond* |
| shortcut | atajo de teclado | *SHÓRT-cat* |
| feedback | retroalimentación, respuesta del sistema | *FÍD-bak* |
| barcode scanner | lector de código de barras | *BÁR-coud SKÁ-ner* |
| user interface | interfaz de usuario | *IÚ-ser ÍN-ter-feis* |
| usability | usabilidad | *iu-sa-BÍ-li-ti* |
| heuristic | heurística | *hiu-RÍS-tik* |
| to log in / to log out | iniciar / cerrar sesión | *tu log ÍN / tu log ÁUT* |

---

## 6. Posibles preguntas del profesor

**1. Is the system secure?**
> **EN:** Yes. Passwords are saved encrypted, never as plain text. After five wrong attempts, the account is locked for fifteen minutes. Each user only sees the pages for their role, and the server checks it on every page. The site uses HTTPS.
> *ES: Sí. Las contraseñas se guardan cifradas, nunca como texto plano. Tras cinco intentos fallidos, la cuenta se bloquea quince minutos. Cada usuario solo ve las páginas de su rol, y el servidor lo verifica en cada página. El sitio usa HTTPS.*

**2. Why did you use PHP and MySQL?**
> **EN:** Because they are simple, free and very common. They work on our computers with XAMPP and also on free hosting. A small market does not need an expensive server.
> *ES: Porque son sencillos, gratuitos y muy comunes. Funcionan en nuestras computadoras con XAMPP y también en un hosting gratuito. Un minimarket no necesita un servidor caro.*

**3. How do you check the stock?**
> **EN:** Two times. First, the screen does not let you add more than the stock. Then, when you charge, the server checks again inside a transaction. If one product is missing, the whole sale is cancelled, so the stock is never negative.
> *ES: Dos veces. Primero, la pantalla no deja agregar más que el stock. Luego, al cobrar, el servidor vuelve a verificar dentro de una transacción. Si falta un producto, se cancela toda la venta, así que el stock nunca queda negativo.*

**4. How do you calculate the IGV?**
> **EN:** In Peru, prices already include the IGV, which is eighteen percent. So the IGV is the total divided by 1.18, times 0.18. For example, for 11.80 soles, the base is 10 soles and the IGV is 1.80. The server always calculates it again.
> *ES: En el Perú los precios ya incluyen el IGV, que es dieciocho por ciento. Entonces el IGV es el total dividido entre 1.18, por 0.18. Por ejemplo, de 11.80 soles, la base es 10 soles y el IGV es 1.80. El servidor siempre lo vuelve a calcular.*

**5. How did you publish it?**
> **EN:** We used InfinityFree, a free hosting. We created the database in the control panel, imported our data with phpMyAdmin, and uploaded the files. Then we activated a free SSL certificate and redirected all the traffic to HTTPS.
> *ES: Usamos InfinityFree, un hosting gratuito. Creamos la base de datos en el panel de control, importamos nuestros datos con phpMyAdmin y subimos los archivos. Luego activamos un certificado SSL gratuito y redirigimos todo el tráfico a HTTPS.*

**Si no entienden una pregunta:**
> **EN:** Sorry, could you repeat the question, please? / Could you speak a little slower, please?
> *ES: Disculpe, ¿podría repetir la pregunta, por favor? / ¿Podría hablar un poco más despacio, por favor?*

---

## 7. Checklist del día

### Quién maneja la PC
- **Integrante 5** maneja la PC mientras hablan los Integrantes 1 a 4, e **Integrante 1** la maneja durante la parte del Integrante 5. Así quien habla mira al público y no al teclado.
- Quien maneja tiene el guion abierto y sigue las «Acciones en vivo» de cada integrante.
- Las contraseñas las sabe solo quien maneja la PC: **no se escriben en diapositivas ni se dicen en voz alta**.

### Usuarios
- **admin** (administrador): Integrantes 1 a 4 y el inicio del Integrante 5.
- **lucia.ramirez** (vendedora): final del Integrante 5.

### Dejar preparado en el hosting (el día anterior)
- [ ] La caja del administrador **cerrada** (el Integrante 2 la abre en vivo). Ninguna otra caja abierta: el sistema solo permite una.
- [ ] Productos activos con **foto y stock**, y al menos uno con poco stock para mostrar «Solo hay…».
- [ ] Un cliente con **DNI** (sin RUC) para mostrar el cambio de factura a boleta; conocer su número de DNI.
- [ ] Ensayar el flujo completo una vez en el hosting y, si hace falta, anular las ventas de prueba.
- [ ] Abrir el sitio antes de empezar: InfinityFree a veces tarda la primera vez.

### En la PC, antes de empezar
- [ ] Navegador en pantalla completa (F11), zoom al 125 % para que se lea desde lejos.
- [ ] Una pestaña con el sitio en el login y otra con `http://localhost/supportbox` ya abierta (plan B).
- [ ] Cerrar notificaciones, chats y otras pestañas.
- [ ] Probar que F1, F2, F3, F4, F8 y F9 no los capture el navegador ni la laptop (en algunas laptops hay que usar la tecla **Fn**).
- [ ] Bloq Mayús desactivado (se activa solo para la demostración del Integrante 1).

### Plan B: si falla internet
1. Usar el celular como punto de acceso (datos móviles).
2. Si no hay conexión: abrir **XAMPP Control Panel**, iniciar **Apache** y **MySQL**, y entrar a `http://localhost/supportbox` con los mismos usuarios.
   - La versión local es la misma aplicación. Algunas fotos pueden faltar (por ejemplo P014): se ve el ícono de la categoría, y eso no afecta la demostración.
   - Decir: **EN:** *"We will continue on our local copy. It is the same system."* · *ES: «Continuaremos con nuestra copia local. Es el mismo sistema.»*
3. Último recurso: capturas de pantalla de cada paso, guardadas en la PC antes de la exposición.
