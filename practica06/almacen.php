<?php
require_once __DIR__ . '/auth.php';
requerir_login();

$rolActual = $_SESSION['usuario_rol'];
$yoId = (int) $_SESSION['usuario_id'];
$esStaff = in_array($rolActual, ['Gerente', 'Trabajador'], true);
$esGerente = $rolActual === 'Gerente';

/** Lanza una excepción de negocio (mensaje seguro para mostrar al usuario). */
function falla(string $m): void { throw new RuntimeException($m); }

/** Cantidad entera positiva razonable. */
function cantidad_valida($v, int $max = 10000): int
{
    $n = filter_var($v, FILTER_VALIDATE_INT);
    if ($n === false || $n < 1 || $n > $max) {
        falla("La cantidad debe ser un número entero entre 1 y {$max}.");
    }
    return $n;
}

/** Valida la fecha prevista de devolución (AAAA-MM-DD, no anterior a $minima, máx. 1 año). */
function fecha_prevista_valida(string $f, string $minima): string
{
    if ($f === '') {
        falla('Indica la fecha prevista de devolución.');
    }
    $d = DateTime::createFromFormat('!Y-m-d', $f);
    if (!$d || $d->format('Y-m-d') !== $f) {
        falla('La fecha prevista de devolución no es válida.');
    }
    if ($f < $minima) {
        falla("La fecha prevista de devolución no puede ser anterior al préstamo ({$minima}).");
    }
    if ($f > date('Y-m-d', strtotime('+1 year'))) {
        falla('La fecha prevista de devolución no puede ser mayor a un año.');
    }
    return $f;
}

/** Bloquea un préstamo o entrega (FOR UPDATE) y exige que siga activo. */
function movimiento_activo_bloqueado(PDO $pdo, int $id): array
{
    $s = $pdo->prepare('SELECT * FROM movimientos_almacen WHERE id = :id AND tipo_movimiento IN (\'Prestamo\', \'Entrega\') FOR UPDATE');
    $s->execute(['id' => $id]);
    $m = $s->fetch();
    if (!$m) {
        falla('El movimiento no existe.');
    }
    if ($m['estado'] !== 'Activo') {
        falla('Ese movimiento ya fue cancelado; no se puede modificar.');
    }
    return $m;
}

/** Busca un usuario activo con el rol indicado (para préstamo/entrega). */
function usuario_activo(PDO $pdo, int $id, string $rol): array
{
    $s = $pdo->prepare('SELECT id, nombre FROM usuario WHERE id = :id AND rol = :rol AND status = 1');
    $s->execute(['id' => $id, 'rol' => $rol]);
    $u = $s->fetch();
    if (!$u) {
        falla("Selecciona un {$rol} válido y activo.");
    }
    return $u;
}

/** Bloquea y devuelve un artículo del tipo indicado. */
function articulo_bloqueado(PDO $pdo, int $id, string $tipo): array
{
    $s = $pdo->prepare('SELECT * FROM inventario WHERE id = :id FOR UPDATE');
    $s->execute(['id' => $id]);
    $it = $s->fetch();
    if (!$it) {
        falla('El artículo no existe en el inventario.');
    }
    if ($it['tipo'] !== $tipo) {
        falla($tipo === 'Herramienta'
            ? 'Solo se puede PRESTAR una Herramienta (a un Trabajador).'
            : 'Solo se puede ENTREGAR una Refacción (a un Cliente).');
    }
    return $it;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!csrf_valido()) {
            falla('La sesión del formulario expiró. Inténtalo de nuevo.');
        }
        $accion = $_POST['accion'] ?? '';
        $soloGerente = ['reabastecer', 'nuevo_articulo'];
        if (!$esStaff) {
            falla('Solo Gerente o Trabajador pueden registrar movimientos de almacén.');
        }
        if (in_array($accion, $soloGerente, true) && !$esGerente) {
            falla('Esta acción solo la puede realizar el Gerente.');
        }

        $pdo->beginTransaction();

        if ($accion === 'prestamo_herramienta') {
            $cant = cantidad_valida($_POST['cantidad'] ?? 0);
            $trab = usuario_activo($pdo, (int) ($_POST['beneficiario_id'] ?? 0), 'Trabajador');
            $prevista = fecha_prevista_valida(trim($_POST['fecha_prevista'] ?? ''), date('Y-m-d'));
            $it = articulo_bloqueado($pdo, (int) ($_POST['item_id'] ?? 0), 'Herramienta');
            if ((int) $it['stock_disponible'] < $cant) {
                falla("Stock insuficiente: solo hay {$it['stock_disponible']} disponibles de {$it['nombre']}.");
            }
            $pdo->prepare('UPDATE inventario SET stock_disponible = stock_disponible - :c1, total_prestado = total_prestado + :c2 WHERE id = :id')
                ->execute(['c1' => $cant, 'c2' => $cant, 'id' => $it['id']]);
            $pdo->prepare('INSERT INTO movimientos_almacen (inventario_id, tipo_movimiento, cantidad, usuario_registra_id, beneficiario_id, beneficiario_nombre, rol_beneficiario, fecha_prevista_devolucion)
                           VALUES (:i, "Prestamo", :c, :r, :b, :bn, "Trabajador", :f)')
                ->execute(['i' => $it['id'], 'c' => $cant, 'r' => $yoId, 'b' => $trab['id'], 'bn' => $trab['nombre'], 'f' => $prevista]);
            $msg = "Préstamo registrado: {$cant} × {$it['nombre']} para el trabajador {$trab['nombre']} (devolución prevista: {$prevista}).";

        } elseif ($accion === 'entrega_refaccion') {
            $cant = cantidad_valida($_POST['cantidad'] ?? 0);
            $cli = usuario_activo($pdo, (int) ($_POST['beneficiario_id'] ?? 0), 'Cliente');
            $it = articulo_bloqueado($pdo, (int) ($_POST['item_id'] ?? 0), 'Refaccion');
            if ((int) $it['stock_disponible'] < $cant) {
                falla("Stock insuficiente: solo hay {$it['stock_disponible']} disponibles de {$it['nombre']}.");
            }
            $pdo->prepare('UPDATE inventario SET stock_disponible = stock_disponible - :c1, total_vendido = total_vendido + :c2 WHERE id = :id')
                ->execute(['c1' => $cant, 'c2' => $cant, 'id' => $it['id']]);
            $pdo->prepare('INSERT INTO movimientos_almacen (inventario_id, tipo_movimiento, cantidad, usuario_registra_id, beneficiario_id, beneficiario_nombre, rol_beneficiario)
                           VALUES (:i, "Entrega", :c, :r, :b, :bn, "Cliente")')
                ->execute(['i' => $it['id'], 'c' => $cant, 'r' => $yoId, 'b' => $cli['id'], 'bn' => $cli['nombre']]);
            $msg = "Entrega registrada: {$cant} × {$it['nombre']} para el cliente {$cli['nombre']}.";

        } elseif ($accion === 'devolver_herramienta') {
            $mov = movimiento_activo_bloqueado($pdo, (int) ($_POST['mov_id'] ?? 0));
            if ($mov['tipo_movimiento'] !== 'Prestamo') {
                falla('Solo los préstamos de herramientas admiten devolución.');
            }
            $pendiente = (int) $mov['cantidad'] - (int) $mov['cantidad_devuelta'] - (int) $mov['cantidad_cancelada'];
            if ($pendiente <= 0) {
                falla('Ese préstamo ya fue devuelto por completo.');
            }
            $cant = cantidad_valida($_POST['cantidad'] ?? 0, $pendiente);
            $pdo->prepare('UPDATE movimientos_almacen SET cantidad_devuelta = cantidad_devuelta + :c, devuelto_en = NOW() WHERE id = :id')
                ->execute(['c' => $cant, 'id' => $mov['id']]);
            $pdo->prepare('UPDATE inventario SET stock_disponible = stock_disponible + :c1, total_prestado = total_prestado - :c2 WHERE id = :id')
                ->execute(['c1' => $cant, 'c2' => $cant, 'id' => $mov['inventario_id']]);
            $pdo->prepare('INSERT INTO devoluciones_herramienta (movimiento_id, cantidad, usuario_registra_id) VALUES (:m, :c, :u)')
                ->execute(['m' => $mov['id'], 'c' => $cant, 'u' => $yoId]);
            $msg = "Devolución registrada del préstamo #{$mov['id']}: {$cant} pieza(s) regresaron al almacén.";

        } elseif ($accion === 'actualizar_movimiento') {
            // UPDATE: cambia la cantidad (se aplica solo la DIFERENCIA al stock) y, en préstamos, la fecha prevista.
            $mov = movimiento_activo_bloqueado($pdo, (int) ($_POST['mov_id'] ?? 0));
            $esPrestamo = $mov['tipo_movimiento'] === 'Prestamo';
            $nueva = cantidad_valida($_POST['cantidad'] ?? 0);
            $devuelta = (int) $mov['cantidad_devuelta'];
            if ($esPrestamo && $nueva < $devuelta) {
                falla("La cantidad no puede ser menor a lo ya devuelto ({$devuelta}).");
            }
            $fecha = $mov['fecha_prevista_devolucion'];
            if ($esPrestamo) {
                $fecha = fecha_prevista_valida(trim($_POST['fecha_prevista'] ?? ''), substr($mov['creado_en'], 0, 10));
            }
            $dif = $nueva - (int) $mov['cantidad'];
            if ($dif === 0 && (!$esPrestamo || $fecha === $mov['fecha_prevista_devolucion'])) {
                falla('No hay cambios que guardar.');
            }
            $s = $pdo->prepare('SELECT * FROM inventario WHERE id = :id FOR UPDATE');
            $s->execute(['id' => $mov['inventario_id']]);
            $it = $s->fetch();
            if ($dif > 0 && (int) $it['stock_disponible'] < $dif) {
                falla("Stock insuficiente: para aumentar {$dif} pieza(s) solo hay {$it['stock_disponible']} disponibles de {$it['nombre']}.");
            }
            if ($dif !== 0) {
                $campo = $esPrestamo ? 'total_prestado' : 'total_vendido';
                $pdo->prepare("UPDATE inventario SET stock_disponible = stock_disponible - :d1, {$campo} = {$campo} + :d2 WHERE id = :id")
                    ->execute(['d1' => $dif, 'd2' => $dif, 'id' => $it['id']]);
            }
            $pdo->prepare('UPDATE movimientos_almacen SET cantidad = :c, fecha_prevista_devolucion = :f, actualizado_en = NOW() WHERE id = :id')
                ->execute(['c' => $nueva, 'f' => $esPrestamo ? $fecha : null, 'id' => $mov['id']]);
            $msg = "Movimiento #{$mov['id']} actualizado: {$mov['cantidad']} → {$nueva} de {$it['nombre']}" . ($dif !== 0 ? ' (ajuste de stock: ' . (-$dif > 0 ? '+' : '') . (-$dif) . ').' : '.');

        } elseif ($accion === 'cancelar_movimiento') {
            // DELETE lógico: se conserva el registro y el historial; el stock se restituye.
            $mov = movimiento_activo_bloqueado($pdo, (int) ($_POST['mov_id'] ?? 0));
            $s = $pdo->prepare('SELECT * FROM inventario WHERE id = :id FOR UPDATE');
            $s->execute(['id' => $mov['inventario_id']]);
            $it = $s->fetch();
            if ($mov['tipo_movimiento'] === 'Prestamo') {
                $saldo = (int) $mov['cantidad'] - (int) $mov['cantidad_devuelta'] - (int) $mov['cantidad_cancelada'];
                if ($saldo <= 0) {
                    falla('No hay saldo pendiente que cancelar: el préstamo ya fue devuelto por completo.');
                }
                $pdo->prepare('UPDATE inventario SET stock_disponible = stock_disponible + :c1, total_prestado = total_prestado - :c2 WHERE id = :id')
                    ->execute(['c1' => $saldo, 'c2' => $saldo, 'id' => $it['id']]);
                $msg = (int) $mov['cantidad_devuelta'] > 0
                    ? "Saldo pendiente del préstamo #{$mov['id']} cancelado: {$saldo} pieza(s) regresaron al almacén (se conserva el historial de devoluciones)."
                    : "Préstamo #{$mov['id']} cancelado: {$saldo} pieza(s) regresaron al almacén.";
            } else {
                $saldo = (int) $mov['cantidad'];
                $pdo->prepare('UPDATE inventario SET stock_disponible = stock_disponible + :c1, total_vendido = total_vendido - :c2 WHERE id = :id')
                    ->execute(['c1' => $saldo, 'c2' => $saldo, 'id' => $it['id']]);
                $msg = "Entrega #{$mov['id']} cancelada: {$saldo} × {$it['nombre']} regresaron al inventario.";
            }
            $pdo->prepare('UPDATE movimientos_almacen SET cantidad_cancelada = cantidad_cancelada + :c, estado = "Cancelado", cancelado_en = NOW() WHERE id = :id')
                ->execute(['c' => $saldo, 'id' => $mov['id']]);

        } elseif ($accion === 'reabastecer') {
            $cant = cantidad_valida($_POST['cantidad'] ?? 0);
            $s = $pdo->prepare('SELECT * FROM inventario WHERE id = :id FOR UPDATE');
            $s->execute(['id' => (int) ($_POST['item_id'] ?? 0)]);
            $it = $s->fetch();
            if (!$it) {
                falla('El artículo no existe en el inventario.');
            }
            $pdo->prepare('UPDATE inventario SET stock_disponible = stock_disponible + :c WHERE id = :id')
                ->execute(['c' => $cant, 'id' => $it['id']]);
            $pdo->prepare('INSERT INTO movimientos_almacen (inventario_id, tipo_movimiento, cantidad, usuario_registra_id) VALUES (:i, "Reabastecimiento", :c, :r)')
                ->execute(['i' => $it['id'], 'c' => $cant, 'r' => $yoId]);
            $msg = "Reabastecimiento: +{$cant} de {$it['nombre']}.";

        } elseif ($accion === 'nuevo_articulo') {
            $codigo = strtoupper(trim($_POST['codigo'] ?? ''));
            $nombre = trim($_POST['nombre'] ?? '');
            $tipo = $_POST['tipo'] ?? '';
            $categoria = trim($_POST['categoria'] ?? '');
            $unidad = trim($_POST['unidad'] ?? '') ?: 'Piezas';
            $stock = filter_var($_POST['stock'] ?? 0, FILTER_VALIDATE_INT);
            if (!preg_match('/^[A-Z0-9-]{2,30}$/', $codigo)) {
                falla('El código debe tener de 2 a 30 caracteres (letras, números o guion).');
            }
            if ($nombre === '' || $categoria === '' || largo($nombre) > 120 || largo($categoria) > 80 || largo($unidad) > 30) {
                falla('Completa nombre y categoría (longitud válida).');
            }
            if (!in_array($tipo, ['Herramienta', 'Refaccion'], true)) {
                falla('Tipo de artículo no válido.');
            }
            if ($stock === false || $stock < 0 || $stock > 100000) {
                falla('El stock inicial debe ser un entero de 0 en adelante.');
            }
            $dup = $pdo->prepare('SELECT 1 FROM inventario WHERE codigo = :c');
            $dup->execute(['c' => $codigo]);
            if ($dup->fetch()) {
                falla("Ya existe un artículo con el código {$codigo}.");
            }
            $pdo->prepare('INSERT INTO inventario (codigo, nombre, tipo, categoria, unidad, stock_disponible) VALUES (:c, :n, :t, :cat, :u, :s)')
                ->execute(['c' => $codigo, 'n' => $nombre, 't' => $tipo, 'cat' => $categoria, 'u' => $unidad, 's' => $stock]);
            $msg = "Artículo {$codigo} - {$nombre} agregado al inventario.";

        } else {
            falla('Acción no reconocida.');
        }

        $pdo->commit();
        flash('ok', $msg);
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        flash('error', $e->getMessage());
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('almacen.php: ' . $e->getMessage());
        flash('error', 'Ocurrió un error al guardar el movimiento. Inténtalo de nuevo.');
    }
    // Post/Redirect/Get: evita que al recargar (F5) se repita el movimiento.
    header('Location: almacen.php');
    exit;
}

/* ------------------------------ Consultas ------------------------------ */
if ($esStaff) {
    $herramientas = $pdo->query('SELECT id, codigo, nombre, stock_disponible FROM inventario WHERE tipo = "Herramienta" ORDER BY nombre')->fetchAll();
    $refacciones = $pdo->query('SELECT id, codigo, nombre, stock_disponible FROM inventario WHERE tipo = "Refaccion" ORDER BY nombre')->fetchAll();
    $trabajadores = $pdo->query('SELECT id, nombre, usuario FROM usuario WHERE rol = "Trabajador" AND status = 1 ORDER BY nombre')->fetchAll();
    $clientes = $pdo->query('SELECT id, nombre, usuario FROM usuario WHERE rol = "Cliente" AND status = 1 ORDER BY nombre')->fetchAll();
    $inventario = $pdo->query('SELECT * FROM inventario ORDER BY tipo, nombre')->fetchAll();
    $todos = $inventario;
    $prestamosActivos = $pdo->query(
        'SELECT m.id, m.cantidad, m.cantidad_devuelta, m.cantidad_cancelada, m.creado_en, m.fecha_prevista_devolucion, i.nombre AS item, m.beneficiario_nombre
         FROM movimientos_almacen m JOIN inventario i ON i.id = m.inventario_id
         WHERE m.tipo_movimiento = "Prestamo" AND m.estado = "Activo" AND m.cantidad > m.cantidad_devuelta + m.cantidad_cancelada
         ORDER BY m.creado_en'
    )->fetchAll();
    $movimientos = $pdo->query(
        'SELECT m.*, i.nombre AS item_nombre, u.nombre AS registrador
         FROM movimientos_almacen m
         JOIN inventario i ON i.id = m.inventario_id
         JOIN usuario u ON u.id = m.usuario_registra_id
         ORDER BY m.creado_en DESC, m.id DESC LIMIT 30'
    )->fetchAll();
    $devoluciones = $pdo->query(
        'SELECT d.id, d.creado_en, d.cantidad, d.movimiento_id, i.nombre AS item, m.beneficiario_nombre, u.nombre AS registrador
         FROM devoluciones_herramienta d
         JOIN movimientos_almacen m ON m.id = d.movimiento_id
         JOIN inventario i ON i.id = m.inventario_id
         JOIN usuario u ON u.id = d.usuario_registra_id
         ORDER BY d.creado_en DESC, d.id DESC LIMIT 20'
    )->fetchAll();
    $totales = $pdo->query('SELECT COALESCE(SUM(stock_disponible),0) disp, COALESCE(SUM(total_prestado),0) prest, COALESCE(SUM(total_vendido),0) vend FROM inventario')->fetch();
} else {
    $misEntregas = $pdo->prepare(
        'SELECT m.creado_en, i.codigo, i.nombre, m.cantidad, i.unidad
         FROM movimientos_almacen m JOIN inventario i ON i.id = m.inventario_id
         WHERE m.tipo_movimiento = "Entrega" AND m.beneficiario_id = :id
         ORDER BY m.creado_en DESC'
    );
    $misEntregas->execute(['id' => $yoId]);
    $misEntregas = $misEntregas->fetchAll();
}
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
    <h2><?= $esStaff ? 'Préstamo de Herramientas y Entrega de Refacciones' : 'Mis Refacciones' ?></h2>
    <p>Sesión activa: <?= h($_SESSION['usuario_nombre']) ?> (<strong><?= h($rolActual) ?></strong>)</p>
</header>
<main>
    <?= render_nav('almacen.php') ?>
    <?= flash_html() ?>

<?php if ($esStaff): ?>
    <div class="kpi-grid">
        <div class="kpi"><strong><?= (int) $totales['disp'] ?></strong><span>Piezas en almacén</span></div>
        <div class="kpi"><strong><?= (int) $totales['prest'] ?></strong><span>Herramientas prestadas ahora</span></div>
        <div class="kpi"><strong><?= (int) $totales['vend'] ?></strong><span>Refacciones entregadas / vendidas</span></div>
    </div>

    <div class="grid-2-col">
        <fieldset>
            <legend>Préstamo · Herramienta → Trabajador</legend>
            <?php if (!$herramientas || !$trabajadores): ?>
                <p class="nota-pie">Necesitas al menos una herramienta en inventario y un Trabajador activo.</p>
            <?php else: ?>
            <form method="POST" action="almacen.php">
                <?= csrf_campo() ?>
                <input type="hidden" name="accion" value="prestamo_herramienta">
                <label for="tool_id">Herramienta</label>
                <select id="tool_id" name="item_id" required>
                    <option value="">Selecciona una herramienta</option>
                    <?php foreach ($herramientas as $x): ?>
                        <option value="<?= (int) $x['id'] ?>" <?= (int) $x['stock_disponible'] === 0 ? 'disabled' : '' ?>><?= h($x['nombre']) ?> (disp. <?= (int) $x['stock_disponible'] ?>)</option>
                    <?php endforeach; ?>
                </select>
                <label for="trab_id">Trabajador</label>
                <select id="trab_id" name="beneficiario_id" required>
                    <option value="">Selecciona un trabajador</option>
                    <?php foreach ($trabajadores as $t): ?>
                        <option value="<?= (int) $t['id'] ?>"><?= h($t['nombre']) ?> (<?= h($t['usuario']) ?>)</option>
                    <?php endforeach; ?>
                </select>
                <label for="cant_tool">Cantidad</label>
                <input type="number" id="cant_tool" name="cantidad" min="1" max="10000" value="1" required>
                <label for="fecha_prev">Fecha prevista de devolución</label>
                <input type="date" id="fecha_prev" name="fecha_prevista" min="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d', strtotime('+1 year')) ?>" value="<?= date('Y-m-d', strtotime('+7 days')) ?>" required>
                <button type="submit" class="btn-primary">Registrar préstamo</button>
            </form>
            <?php endif; ?>
        </fieldset>

        <fieldset>
            <legend>Entrega · Refacción → Cliente</legend>
            <?php if (!$refacciones || !$clientes): ?>
                <p class="nota-pie">Necesitas al menos una refacción en inventario y un Cliente registrado.</p>
            <?php else: ?>
            <form method="POST" action="almacen.php">
                <?= csrf_campo() ?>
                <input type="hidden" name="accion" value="entrega_refaccion">
                <label for="ref_id">Refacción</label>
                <select id="ref_id" name="item_id" required>
                    <option value="">Selecciona una refacción</option>
                    <?php foreach ($refacciones as $x): ?>
                        <option value="<?= (int) $x['id'] ?>" <?= (int) $x['stock_disponible'] === 0 ? 'disabled' : '' ?>><?= h($x['nombre']) ?> (disp. <?= (int) $x['stock_disponible'] ?>)</option>
                    <?php endforeach; ?>
                </select>
                <label for="cli_id">Cliente</label>
                <select id="cli_id" name="beneficiario_id" required>
                    <option value="">Selecciona un cliente</option>
                    <?php foreach ($clientes as $c): ?>
                        <option value="<?= (int) $c['id'] ?>"><?= h($c['nombre']) ?> (<?= h($c['usuario']) ?>)</option>
                    <?php endforeach; ?>
                </select>
                <label for="cant_ref">Cantidad</label>
                <input type="number" id="cant_ref" name="cantidad" min="1" max="10000" value="1" required>
                <button type="submit" class="btn-primary">Registrar entrega</button>
            </form>
            <?php endif; ?>
        </fieldset>
    </div>

    <fieldset>
        <legend>Herramientas prestadas pendientes de devolución (<?= count($prestamosActivos) ?>)</legend>
        <?php if (!$prestamosActivos): ?>
            <p class="nota-pie">No hay herramientas prestadas en este momento.</p>
        <?php else: ?>
        <div class="tabla-scroll"><table>
            <thead><tr><th>N.º</th><th>Fecha</th><th>Herramienta</th><th>Trabajador</th><th>Devolución prevista</th><th>Prestadas</th><th>Pendientes</th><th>Devolver</th></tr></thead>
            <tbody>
            <?php foreach ($prestamosActivos as $p): $pend = (int) $p['cantidad'] - (int) $p['cantidad_devuelta'] - (int) $p['cantidad_cancelada']; ?>
                <tr>
                    <td>#<?= (int) $p['id'] ?></td>
                    <td><?= h($p['creado_en']) ?></td>
                    <td><?= h($p['item']) ?></td>
                    <td><?= h($p['beneficiario_nombre']) ?></td>
                    <td><?= h($p['fecha_prevista_devolucion'] ?? '—') ?><?= !empty($p['fecha_prevista_devolucion']) && $p['fecha_prevista_devolucion'] < date('Y-m-d') ? ' <span class="estatus estatus--pendiente">Vencido</span>' : '' ?></td>
                    <td><?= (int) $p['cantidad'] ?></td>
                    <td><span class="estatus estatus--pendiente"><?= $pend ?></span></td>
                    <td>
                        <form method="POST" action="almacen.php" class="form-inline">
                            <?= csrf_campo() ?>
                            <input type="hidden" name="accion" value="devolver_herramienta">
                            <input type="hidden" name="mov_id" value="<?= (int) $p['id'] ?>">
                            <input type="number" name="cantidad" min="1" max="<?= $pend ?>" value="<?= $pend ?>" required aria-label="Cantidad a devolver">
                            <button type="submit" class="btn-mini">Devolver</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </fieldset>

    <fieldset>
        <legend>Inventario (prestadas y vendidas / entregadas)</legend>
        <div class="tabla-scroll"><table>
            <thead><tr><th>Código</th><th>Artículo</th><th>Tipo</th><th>Stock disponible</th><th>Prestadas ahora</th><th>Vendidas / entregadas</th></tr></thead>
            <tbody>
            <?php foreach ($inventario as $row): ?>
                <tr>
                    <td><?= h($row['codigo']) ?></td>
                    <td><?= h($row['nombre']) ?></td>
                    <td><?= h($row['tipo']) ?></td>
                    <td class="<?= (int) $row['stock_disponible'] <= 3 ? 'stock-bajo' : '' ?>"><strong><?= (int) $row['stock_disponible'] ?></strong> <?= h($row['unidad']) ?><?= (int) $row['stock_disponible'] <= 3 ? ' · stock bajo' : '' ?></td>
                    <td><?= $row['tipo'] === 'Herramienta' ? (int) $row['total_prestado'] : '—' ?></td>
                    <td><?= $row['tipo'] === 'Refaccion' ? (int) $row['total_vendido'] : '—' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>

        <h4>Historial de movimientos (editar / cancelar)</h4>
        <div class="tabla-scroll"><table>
            <thead><tr><th>N.º</th><th>Fecha</th><th>Movimiento</th><th>Artículo</th><th>Cant.</th><th>Beneficiario</th><th>Prevista</th><th>Estado</th><th>Registró</th><th>Acciones</th></tr></thead>
            <tbody>
            <?php foreach ($movimientos as $m):
                $esPrest = $m['tipo_movimiento'] === 'Prestamo';
                $editable = $m['estado'] === 'Activo' && in_array($m['tipo_movimiento'], ['Prestamo', 'Entrega'], true);
                $pend = (int) $m['cantidad'] - (int) $m['cantidad_devuelta'] - (int) $m['cantidad_cancelada'];
                if ($esPrest && $pend <= 0) { $editable = false; }   // ya devuelto por completo
            ?>
                <tr>
                    <td>#<?= (int) $m['id'] ?></td>
                    <td><?= h($m['creado_en']) ?></td>
                    <td><?= h($m['tipo_movimiento']) ?><?= $m['rol_beneficiario'] ? ' → ' . h($m['rol_beneficiario']) : '' ?></td>
                    <td><?= h($m['item_nombre']) ?></td>
                    <td><?= (int) $m['cantidad'] ?></td>
                    <td><?= h($m['beneficiario_nombre'] ?? '—') ?></td>
                    <td><?= $esPrest ? h($m['fecha_prevista_devolucion'] ?? '—') : '—' ?></td>
                    <td>
                        <?php if ($m['estado'] === 'Cancelado'): ?>
                            <span class="estatus estatus--pendiente">Cancelado<?= $esPrest ? ' (saldo ' . (int) $m['cantidad_cancelada'] . ')' : '' ?></span>
                        <?php elseif ($esPrest): ?>
                            <span class="estatus <?= $pend === 0 ? 'estatus--atendida' : 'estatus--pendiente' ?>"><?= $pend === 0 ? 'Devuelto' : "Pendiente ({$pend})" ?></span>
                        <?php elseif ($m['tipo_movimiento'] === 'Entrega'): ?>
                            <span class="estatus estatus--atendida">Entregado</span>
                        <?php else: ?>—<?php endif; ?>
                    </td>
                    <td><?= h($m['registrador']) ?></td>
                    <td>
                        <?php if ($editable): ?>
                        <form method="POST" action="almacen.php" class="form-inline">
                            <?= csrf_campo() ?>
                            <input type="hidden" name="accion" value="actualizar_movimiento">
                            <input type="hidden" name="mov_id" value="<?= (int) $m['id'] ?>">
                            <input type="number" name="cantidad" min="<?= $esPrest ? max(1, (int) $m['cantidad_devuelta']) : 1 ?>" max="10000" value="<?= (int) $m['cantidad'] ?>" required aria-label="Nueva cantidad">
                            <?php if ($esPrest): ?>
                            <input type="date" name="fecha_prevista" min="<?= h(substr($m['creado_en'], 0, 10)) ?>" value="<?= h($m['fecha_prevista_devolucion'] ?? '') ?>" required aria-label="Fecha prevista de devolución">
                            <?php endif; ?>
                            <button type="submit" class="btn-mini">Actualizar</button>
                        </form>
                        <form method="POST" action="almacen.php" class="form-inline" onsubmit="return confirm('¿Cancelar este movimiento? El saldo pendiente regresará al inventario.');">
                            <?= csrf_campo() ?>
                            <input type="hidden" name="accion" value="cancelar_movimiento">
                            <input type="hidden" name="mov_id" value="<?= (int) $m['id'] ?>">
                            <button type="submit" class="btn-mini btn-mini--peligro"><?= $esPrest ? 'Cancelar saldo' : 'Cancelar' ?></button>
                        </form>
                        <?php else: ?>—<?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>

        <h4>Historial de devoluciones</h4>
        <?php if (!$devoluciones): ?>
            <p class="nota-pie">Todavía no hay devoluciones registradas.</p>
        <?php else: ?>
        <div class="tabla-scroll"><table>
            <thead><tr><th>Fecha</th><th>Préstamo original</th><th>Herramienta</th><th>Trabajador</th><th>Cant. devuelta</th><th>Registró</th></tr></thead>
            <tbody>
            <?php foreach ($devoluciones as $d): ?>
                <tr>
                    <td><?= h($d['creado_en']) ?></td>
                    <td>#<?= (int) $d['movimiento_id'] ?></td>
                    <td><?= h($d['item']) ?></td>
                    <td><?= h($d['beneficiario_nombre']) ?></td>
                    <td><?= (int) $d['cantidad'] ?></td>
                    <td><?= h($d['registrador']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </fieldset>

    <?php if ($esGerente): ?>
    <div class="grid-2-col">
        <fieldset>
            <legend>Reabastecer inventario (Gerente)</legend>
            <form method="POST" action="almacen.php">
                <?= csrf_campo() ?>
                <input type="hidden" name="accion" value="reabastecer">
                <label for="rea_item">Artículo</label>
                <select id="rea_item" name="item_id" required>
                    <option value="">Selecciona un artículo</option>
                    <?php foreach ($todos as $x): ?>
                        <option value="<?= (int) $x['id'] ?>"><?= h($x['codigo']) ?> · <?= h($x['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
                <label for="rea_cant">Cantidad que entra</label>
                <input type="number" id="rea_cant" name="cantidad" min="1" max="10000" value="1" required>
                <button type="submit" class="btn-primary">Agregar stock</button>
            </form>
        </fieldset>

        <fieldset>
            <legend>Nuevo artículo (Gerente)</legend>
            <form method="POST" action="almacen.php" autocomplete="off">
                <?= csrf_campo() ?>
                <input type="hidden" name="accion" value="nuevo_articulo">
                <label for="na_codigo">Código</label>
                <input type="text" id="na_codigo" name="codigo" maxlength="30" placeholder="HER-04" required>
                <label for="na_nombre">Nombre</label>
                <input type="text" id="na_nombre" name="nombre" maxlength="120" required>
                <label for="na_tipo">Tipo</label>
                <select id="na_tipo" name="tipo" required>
                    <option value="Herramienta">Herramienta (se presta)</option>
                    <option value="Refaccion">Refacción (se entrega a cliente)</option>
                </select>
                <label for="na_cat">Categoría</label>
                <input type="text" id="na_cat" name="categoria" maxlength="80" required>
                <label for="na_uni">Unidad</label>
                <input type="text" id="na_uni" name="unidad" maxlength="30" value="Piezas">
                <label for="na_stock">Stock inicial</label>
                <input type="number" id="na_stock" name="stock" min="0" max="100000" value="0" required>
                <button type="submit" class="btn-primary">Agregar artículo</button>
            </form>
        </fieldset>
    </div>
    <?php endif; ?>

<?php else: ?>
    <fieldset>
        <legend>Refacciones que me han entregado (<?= count($misEntregas) ?>)</legend>
        <?php if (!$misEntregas): ?>
            <p class="nota-pie">Todavía no tienes entregas registradas. Cuando el taller te entregue una refacción aparecerá aquí.</p>
        <?php else: ?>
        <div class="tabla-scroll"><table>
            <thead><tr><th>Fecha</th><th>Código</th><th>Refacción</th><th>Cantidad</th></tr></thead>
            <tbody>
            <?php foreach ($misEntregas as $e): ?>
                <tr><td><?= h($e['creado_en']) ?></td><td><?= h($e['codigo']) ?></td><td><?= h($e['nombre']) ?></td><td><?= (int) $e['cantidad'] ?> <?= h($e['unidad']) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
        <p class="nota-pie">El inventario completo y los préstamos son consultados y gestionados por Gerente y Trabajador.</p>
    </fieldset>
<?php endif; ?>
</main>
</body>
</html>
