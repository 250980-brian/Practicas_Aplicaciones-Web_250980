<?php
require_once __DIR__ . '/auth.php';
requerir_login();

$rol = $_SESSION['usuario_rol'];
$yoId = (int) $_SESSION['usuario_id'];
$esStaff = in_array($rol, ['Gerente', 'Trabajador'], true);

if ($esStaff) {
    $totales = $pdo->query('SELECT COALESCE(SUM(stock_disponible),0) disp, COALESCE(SUM(total_prestado),0) prest, COALESCE(SUM(total_vendido),0) vend FROM inventario')->fetch();
    $bajo = $pdo->query('SELECT codigo, nombre, stock_disponible FROM inventario WHERE stock_disponible <= 3 ORDER BY stock_disponible, nombre')->fetchAll();
}
if ($rol === 'Trabajador') {
    $s = $pdo->prepare(
        'SELECT i.nombre, (m.cantidad - m.cantidad_devuelta) AS pendiente, m.creado_en
         FROM movimientos_almacen m JOIN inventario i ON i.id = m.inventario_id
         WHERE m.tipo_movimiento = "Prestamo" AND m.beneficiario_id = :id AND m.cantidad > m.cantidad_devuelta
         ORDER BY m.creado_en'
    );
    $s->execute(['id' => $yoId]);
    $misPrestamos = $s->fetchAll();
}
if ($rol === 'Cliente') {
    $s = $pdo->prepare('SELECT COALESCE(SUM(cantidad),0) FROM movimientos_almacen WHERE tipo_movimiento = "Entrega" AND beneficiario_id = :id');
    $s->execute(['id' => $yoId]);
    $misPiezas = (int) $s->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel SGTM - Práctica 06</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
<header>
    <h1>MecaGest</h1>
    <h2>¡Bienvenido, <?= h($_SESSION['usuario_nombre']) ?>!</h2>
    <p>Usuario: <?= h($_SESSION['usuario_usuario']) ?> · Rol: <strong><?= h($rol) ?></strong></p>
</header>
<main>
    <?= render_nav('dashboard.php') ?>
    <?= flash_html() ?>

<?php if ($esStaff): ?>
    <div class="kpi-grid">
        <div class="kpi"><strong><?= (int) $totales['disp'] ?></strong><span>Piezas en almacén</span></div>
        <div class="kpi"><strong><?= (int) $totales['prest'] ?></strong><span>Herramientas prestadas ahora</span></div>
        <div class="kpi"><strong><?= (int) $totales['vend'] ?></strong><span>Refacciones entregadas / vendidas</span></div>
    </div>

    <fieldset>
        <legend>Alertas de stock bajo</legend>
        <?php if (!$bajo): ?>
            <p class="nota-pie">Todo el inventario tiene existencias suficientes.</p>
        <?php else: ?>
            <ul>
            <?php foreach ($bajo as $b): ?>
                <li><span class="stock-bajo"><?= h($b['codigo']) ?> · <?= h($b['nombre']) ?></span>: quedan <?= (int) $b['stock_disponible'] ?></li>
            <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </fieldset>
<?php endif; ?>

<?php if ($rol === 'Trabajador'): ?>
    <fieldset>
        <legend>Mis herramientas prestadas</legend>
        <?php if (!$misPrestamos): ?>
            <p class="nota-pie">No tienes herramientas pendientes de devolver.</p>
        <?php else: ?>
            <div class="tabla-scroll"><table>
                <thead><tr><th>Herramienta</th><th>Pendientes</th><th>Desde</th></tr></thead>
                <tbody>
                <?php foreach ($misPrestamos as $p): ?>
                    <tr><td><?= h($p['nombre']) ?></td><td><?= (int) $p['pendiente'] ?></td><td><?= h($p['creado_en']) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    </fieldset>
<?php endif; ?>

<?php if ($rol === 'Cliente'): ?>
    <fieldset>
        <legend>Tu cuenta de Cliente</legend>
        <p>Refacciones que el taller te ha entregado: <strong><?= $misPiezas ?></strong> pieza(s).</p>
        <p class="nota-pie">Consulta el detalle en <a href="almacen.php">Mis refacciones</a>.</p>
    </fieldset>
<?php endif; ?>
</main>
</body>
</html>
