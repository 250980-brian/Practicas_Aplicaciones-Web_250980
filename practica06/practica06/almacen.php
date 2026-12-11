<?php
session_start();
require_once __DIR__ . '/config.php';

if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

$rolActual = $_SESSION['usuario_rol'] ?? 'Cliente';
$puedeGestionar = in_array($rolActual, ['Gerente', 'Trabajador'], true);

$mensaje = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$puedeGestionar) {
        $error = 'Solo Gerente o Trabajador pueden registrar préstamos o entregas.';
    } else {
        $accion = $_POST['accion'] ?? '';
        $itemId = (int) ($_POST['item_id'] ?? 0);
        $cantidad = (int) ($_POST['cantidad'] ?? 0);
        $beneficiario = trim($_POST['beneficiario'] ?? '');

        if ($itemId <= 0 || $cantidad <= 0 || $beneficiario === '') {
            $error = 'Selecciona un artículo, cantidad mayor a 0 e indica el nombre del trabajador o cliente.';
        } else {
            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare('SELECT * FROM inventario WHERE id = :id FOR UPDATE');
                $stmt->execute(['id' => $itemId]);
                $item = $stmt->fetch();

                if (!$item) {
                    throw new RuntimeException('El artículo no existe en el inventario.');
                }
                if ((int) $item['stock_disponible'] < $cantidad) {
                    throw new RuntimeException('No hay suficiente stock disponible.');
                }

                if ($accion === 'prestamo_herramienta') {
                    if ($item['tipo'] !== 'Herramienta') {
                        throw new RuntimeException('Solo se puede prestar una Herramienta a un Trabajador.');
                    }
                    $upd = $pdo->prepare(
                        'UPDATE inventario
                         SET stock_disponible = stock_disponible - :cant,
                             total_prestado = total_prestado + :cant
                         WHERE id = :id'
                    );
                    $upd->execute(['cant' => $cantidad, 'id' => $itemId]);

                    $mov = $pdo->prepare(
                        'INSERT INTO movimientos_almacen (inventario_id, tipo_movimiento, cantidad, usuario_registra_id, beneficiario_nombre, rol_beneficiario)
                         VALUES (:inv_id, "Prestamo", :cant, :reg_id, :benef, "Trabajador")'
                    );
                    $mov->execute([
                        'inv_id' => $itemId,
                        'cant' => $cantidad,
                        'reg_id' => (int) $_SESSION['usuario_id'],
                        'benef' => $beneficiario,
                    ]);
                    $mensaje = "Préstamo registrado: {$cantidad} de {$item['nombre']} para el trabajador {$beneficiario}.";
                } elseif ($accion === 'entrega_refaccion') {
                    if ($item['tipo'] !== 'Refaccion') {
                        throw new RuntimeException('Solo se puede entregar/vender una Refacción a un Cliente.');
                    }
                    $upd = $pdo->prepare(
                        'UPDATE inventario
                         SET stock_disponible = stock_disponible - :cant,
                             total_vendido = total_vendido + :cant
                         WHERE id = :id'
                    );
                    $upd->execute(['cant' => $cantidad, 'id' => $itemId]);

                    $mov = $pdo->prepare(
                        'INSERT INTO movimientos_almacen (inventario_id, tipo_movimiento, cantidad, usuario_registra_id, beneficiario_nombre, rol_beneficiario)
                         VALUES (:inv_id, "Entrega", :cant, :reg_id, :benef, "Cliente")'
                    );
                    $mov->execute([
                        'inv_id' => $itemId,
                        'cant' => $cantidad,
                        'reg_id' => (int) $_SESSION['usuario_id'],
                        'benef' => $beneficiario,
                    ]);
                    $mensaje = "Entrega registrada: {$cantidad} de {$item['nombre']} para el cliente {$beneficiario}.";
                } else {
                    throw new RuntimeException('Acción no reconocida.');
                }

                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                $error = $e->getMessage();
            }
        }
    }
}

$herramientas = $pdo->query('SELECT id, codigo, nombre, stock_disponible FROM inventario WHERE tipo = "Herramienta" ORDER BY nombre')->fetchAll();
$refacciones = $pdo->query('SELECT id, codigo, nombre, stock_disponible FROM inventario WHERE tipo = "Refaccion" ORDER BY nombre')->fetchAll();
$inventarioCompleto = $pdo->query('SELECT * FROM inventario ORDER BY tipo, nombre')->fetchAll();
$movimientos = $pdo->query(
    'SELECT m.*, i.nombre AS item_nombre, u.nombre AS registrador
     FROM movimientos_almacen m
     JOIN inventario i ON i.id = m.inventario_id
     JOIN usuario u ON u.id = m.usuario_registra_id
     ORDER BY m.creado_en DESC LIMIT 20'
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MecaGest - Almacén e Inventario</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
<header>
    <h1>MecaGest</h1>
    <h2>Préstamos de Herramientas y Entrega de Refacciones</h2>
    <p>Sesión activa: <?= htmlspecialchars($_SESSION['usuario_nombre'] ?? '') ?> (<strong><?= htmlspecialchars($rolActual) ?></strong>)</p>
</header>
<main>
    <nav class="menu-nav">
        <a href="dashboard.php">Panel</a>
        <a href="almacen.php" class="activo">Almacén e Inventario</a>
        <?php if ($rolActual === 'Gerente'): ?>
            <a href="crear_personal.php">Crear Usuario</a>
        <?php endif; ?>
        <a href="logout.php">Cerrar sesión</a>
    </nav>

    <?php if ($error !== ''): ?><div class="alerta"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
    <?php if ($mensaje !== ''): ?><div class="mensaje-simulacion"><?= htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>

    <?php if ($puedeGestionar): ?>
        <div class="grid-2-col">
            <fieldset>
                <legend>Préstamo · Herramienta · Trabajador</legend>
                <form method="POST" action="almacen.php">
                    <input type="hidden" name="accion" value="prestamo_herramienta">
                    <label for="tool_id">Herramienta</label>
                    <select id="tool_id" name="item_id" required>
                        <?php foreach ($herramientas as $h): ?>
                            <option value="<?= (int) $h['id'] ?>">
                                <?= htmlspecialchars($h['nombre']) ?> (Disponible: <?= (int) $h['stock_disponible'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <label for="benef_trabajador">Nombre del Trabajador</label>
                    <input type="text" id="benef_trabajador" name="beneficiario" placeholder="Ej. Juan Pérez" required>
                    <label for="cant_tool">Cantidad</label>
                    <input type="number" id="cant_tool" name="cantidad" min="1" value="1" required>
                    <button type="submit" class="btn-primary">Registrar préstamo</button>
                </form>
            </fieldset>

            <fieldset>
                <legend>Entrega · Refacción · Cliente</legend>
                <form method="POST" action="almacen.php">
                    <input type="hidden" name="accion" value="entrega_refaccion">
                    <label for="ref_id">Refacción</label>
                    <select id="ref_id" name="item_id" required>
                        <?php foreach ($refacciones as $r): ?>
                            <option value="<?= (int) $r['id'] ?>">
                                <?= htmlspecialchars($r['nombre']) ?> (Disponible: <?= (int) $r['stock_disponible'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <label for="benef_cliente">Nombre del Cliente</label>
                    <input type="text" id="benef_cliente" name="beneficiario" placeholder="Ej. Patricia Reyes" required>
                    <label for="cant_ref">Cantidad</label>
                    <input type="number" id="cant_ref" name="cantidad" min="1" value="1" required>
                    <button type="submit" class="btn-primary">Registrar entrega</button>
                </form>
            </fieldset>
        </div>

        <fieldset>
            <legend>Inventario MySQL (Prestados y Vendidos / Entregados)</legend>
            <table>
                <thead>
                    <tr>
                        <th>Código</th>
                        <th>Artículo</th>
                        <th>Tipo</th>
                        <th>Stock Disponible</th>
                        <th>Total Prestado</th>
                        <th>Total Vendido / Entregado</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($inventarioCompleto as $row): ?>
                        <tr>
                            <td><?= htmlspecialchars($row['codigo']) ?></td>
                            <td><?= htmlspecialchars($row['nombre']) ?></td>
                            <td><?= htmlspecialchars($row['tipo']) ?></td>
                            <td><strong><?= (int) $row['stock_disponible'] ?></strong> <?= htmlspecialchars($row['unidad']) ?></td>
                            <td><?= (int) $row['total_prestado'] ?></td>
                            <td><?= (int) $row['total_vendido'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <h4>Historial reciente de movimientos</h4>
            <table>
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Movimiento</th>
                        <th>Artículo</th>
                        <th>Cantidad</th>
                        <th>Beneficiario</th>
                        <th>Registró</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($movimientos as $m): ?>
                        <tr>
                            <td><?= htmlspecialchars($m['creado_en']) ?></td>
                            <td><?= htmlspecialchars($m['tipo_movimiento']) ?> → <?= htmlspecialchars($m['rol_beneficiario']) ?></td>
                            <td><?= htmlspecialchars($m['item_nombre']) ?></td>
                            <td><?= (int) $m['cantidad'] ?></td>
                            <td><?= htmlspecialchars($m['beneficiario_nombre']) ?></td>
                            <td><?= htmlspecialchars($m['registrador']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </fieldset>
    <?php else: ?>
        <fieldset>
            <legend>Acceso de Cliente</legend>
            <p>Tu rol es <strong>Cliente</strong>. El inventario de préstamos y entregas es consultado y gestionado por <strong>Gerente</strong> y <strong>Trabajador</strong>.</p>
        </fieldset>
    <?php endif; ?>
</main>
</body>
</html>
