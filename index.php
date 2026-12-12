<?php
// Fase 1 (temporal): comprueba que la base de datos y el administrador estén listos.
// En la Fase 2 esta página se reemplaza por la redirección al login / inicio.
require_once __DIR__ . '/app/db.php';

$checks = [];
try {
    $pdo = db();
    $checks[] = ['Conexión a la base de datos "' . DB_NOMBRE . '"', true, 'MariaDB ' . valor($pdo, 'SELECT VERSION()')];
    $tablas = (int) valor($pdo, 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ?', [DB_NOMBRE]);
    $checks[] = ['Tablas creadas (se esperan 13)', $tablas === 13, $tablas . ' tablas'];
    $admins = (int) valor($pdo, "SELECT COUNT(*) FROM empleado WHERE rol = 'ADMIN' AND estado = 'A'");
    $checks[] = ['Administrador activo', $admins > 0, $admins . ' administrador(es)'];
    $series = (int) valor($pdo, "SELECT COUNT(*) FROM serie_comprobante WHERE serie IN ('B001','F001')");
    $checks[] = ['Series B001 / F001', $series === 2, $series . ' de 2'];
    $fondo = valor($pdo, "SELECT valor FROM configuracion WHERE clave = 'FONDO_CAJA'");
    $checks[] = ['Fondo de caja configurado', $fondo !== null, 'S/ ' . ($fondo ?? '—')];
    $prod = (int) valor($pdo, 'SELECT COUNT(*) FROM producto');
    $checks[] = ['Datos de ejemplo (opcional)', true, $prod . ' productos, ' . (int) valor($pdo, 'SELECT COUNT(*) FROM cliente') . ' clientes'];
    $checks[] = ['Zona horaria (Lima, UTC-5)', true, valor($pdo, 'SELECT NOW()')];
} catch (Throwable $e) {
    error_log((string) $e);
    $checks[] = ['Conexión a la base de datos', false, 'No se pudo conectar. Revisa app/config.php y que MySQL esté iniciado en XAMPP.'];
}
$todoOk = !in_array(false, array_column($checks, 1), true);
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars(APP_NOMBRE) ?> · Comprobación de instalación</title>
<style>
  body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#f1f5f9;color:#0f172a;display:grid;place-items:center;min-height:100vh;padding:1rem}
  .card{background:#fff;border-radius:14px;box-shadow:0 10px 30px rgba(15,23,42,.08);max-width:560px;width:100%;padding:1.75rem}
  h1{margin:0 0 .25rem;font-size:1.4rem}.sub{margin:0 0 1.25rem;color:#475569}
  ul{list-style:none;margin:0;padding:0}li{display:flex;gap:.75rem;align-items:flex-start;padding:.65rem 0;border-top:1px solid #e2e8f0}
  .ic{flex:0 0 1.6rem;height:1.6rem;border-radius:50%;display:grid;place-items:center;color:#fff;font-weight:700}
  .ok{background:#0f766e}.no{background:#b91c1c}.det{color:#64748b;font-size:.9rem}
  .banner{margin-top:1.25rem;padding:.8rem 1rem;border-radius:10px;font-weight:600}
  .b-ok{background:#ccfbf1;color:#115e59}.b-no{background:#fee2e2;color:#991b1b}
</style>
</head>
<body>
<main class="card">
  <h1><?= htmlspecialchars(APP_NOMBRE) ?></h1>
  <p class="sub">Fase 1 · Comprobación de base de datos y administrador</p>
  <ul>
  <?php foreach ($checks as [$nombre, $ok, $detalle]): ?>
    <li><span class="ic <?= $ok ? 'ok' : 'no' ?>" aria-hidden="true"><?= $ok ? '✓' : '!' ?></span>
        <div><strong><?= htmlspecialchars($nombre) ?></strong><br><span class="det"><?= htmlspecialchars((string) $detalle) ?></span></div></li>
  <?php endforeach; ?>
  </ul>
  <div class="banner <?= $todoOk ? 'b-ok' : 'b-no' ?>">
    <?= $todoOk ? 'Todo listo. En la Fase 2 aquí aparecerá el inicio de sesión.' : 'Hay pasos pendientes: revisa los puntos en rojo.' ?>
  </div>
</main>
</body>
</html>
