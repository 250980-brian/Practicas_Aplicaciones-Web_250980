<?php
require_once __DIR__ . '/auth.php';
requerir_rol(['Gerente']);

$yoId = (int) $_SESSION['usuario_id'];
$error = '';
$old = ['nombre' => '', 'usuario' => '', 'email' => '', 'telefono' => '', 'rol' => 'Trabajador'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? 'crear';

    if (!csrf_valido()) {
        flash('error', 'La sesión del formulario expiró. Inténtalo de nuevo.');
        header('Location: crear_personal.php');
        exit;
    }

    if ($accion === 'crear') {
        $rol = $_POST['rol'] ?? 'Trabajador';
        if (!in_array($rol, ROLES, true)) {
            $rol = 'Trabajador';
        }
        $old = [
            'nombre' => trim($_POST['nombre'] ?? ''), 'usuario' => trim($_POST['usuario'] ?? ''),
            'email' => trim($_POST['email'] ?? ''), 'telefono' => trim($_POST['telefono'] ?? ''), 'rol' => $rol,
        ];
        $error = validar_alta_usuario($_POST, $datos) ?? '';
        if ($error === '') {
            crear_usuario($datos, $rol);
            flash('ok', "Usuario '{$datos['usuario']}' creado con rol {$rol}.");
            header('Location: crear_personal.php');
            exit;
        }
    } elseif ($accion === 'estado') {
        $id = (int) ($_POST['id'] ?? 0);
        $nuevo = (int) ($_POST['nuevo_estado'] ?? 1) === 1 ? 1 : 0;
        if ($id === $yoId) {
            flash('error', 'No puedes desactivar tu propia cuenta.');
        } else {
            $stmt = $pdo->prepare('UPDATE usuario SET status = :s WHERE id = :id');
            $stmt->execute(['s' => $nuevo, 'id' => $id]);
            flash('ok', $nuevo ? 'Usuario activado.' : 'Usuario desactivado (ya no podrá iniciar sesión).');
        }
        header('Location: crear_personal.php');
        exit;
    }
}

$usuarios = $pdo->query('SELECT id, nombre, usuario, email, telefono, rol, status, created_at FROM usuario ORDER BY FIELD(rol, "Gerente", "Trabajador", "Cliente"), nombre')->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MecaGest - Usuarios (Gerente)</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
<header>
    <h1>MecaGest</h1>
    <h2>Administración de Usuarios</h2>
    <p>Panel exclusivo del rol <strong>Gerente</strong>.</p>
</header>
<main>
    <?= render_nav('crear_personal.php') ?>
    <?= flash_html() ?>
    <?php if ($error !== ''): ?><div class="alerta" role="alert"><?= h($error) ?></div><?php endif; ?>

    <fieldset>
        <legend>Nuevo Usuario del Sistema</legend>
        <form method="POST" action="crear_personal.php" autocomplete="off">
            <?= csrf_campo() ?>
            <input type="hidden" name="accion" value="crear">
            <div class="grid-2-col">
                <div class="input-group">
                    <label for="nombre">Nombre completo *</label>
                    <input type="text" id="nombre" name="nombre" maxlength="100" value="<?= h($old['nombre']) ?>" required>
                </div>
                <div class="input-group">
                    <label for="usuario">Nombre de usuario *</label>
                    <input type="text" id="usuario" name="usuario" maxlength="50" pattern="[A-Za-z0-9._\-]{<?= USER_MIN ?>,50}" title="<?= USER_MIN ?> a 50 caracteres: letras, números, punto, guion o guion bajo" value="<?= h($old['usuario']) ?>" required>
                </div>
                <div class="input-group">
                    <label for="email">Correo electrónico *</label>
                    <input type="email" id="email" name="email" maxlength="150" value="<?= h($old['email']) ?>" required>
                </div>
                <div class="input-group">
                    <label for="telefono">Teléfono (solo números, hasta 10 dígitos) *</label>
                    <input type="tel" id="telefono" name="telefono" data-telefono inputmode="numeric" pattern="[0-9]{<?= TEL_MIN ?>,<?= TEL_MAX ?>}" maxlength="10" title="Solo números, máximo 10 dígitos" value="<?= h($old['telefono']) ?>" required>
                </div>
                <div class="input-group">
                    <label for="rol">Rol *</label>
                    <select id="rol" name="rol">
                        <?php foreach (ROLES as $r): ?>
                            <option value="<?= h($r) ?>" <?= $old['rol'] === $r ? 'selected' : '' ?>><?= h($r) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="input-group">
                    <label for="password">Contraseña (mín. <?= PASS_MIN ?>, una mayúscula y un símbolo) *</label>
                    <input type="password" id="password" name="password" minlength="<?= PASS_MIN ?>" autocomplete="new-password" required>
                </div>
            </div>
            <button type="submit" class="btn-primary">Registrar usuario</button>
        </form>
    </fieldset>

    <fieldset>
        <legend>Usuarios registrados (<?= count($usuarios) ?>)</legend>
        <div class="tabla-scroll">
        <table>
            <thead><tr><th>Usuario</th><th>Nombre</th><th>Correo</th><th>Teléfono</th><th>Rol</th><th>Estado</th><th>Acción</th></tr></thead>
            <tbody>
            <?php foreach ($usuarios as $u): ?>
                <tr>
                    <td><?= h($u['usuario']) ?></td>
                    <td><?= h($u['nombre']) ?></td>
                    <td><?= h($u['email']) ?></td>
                    <td><?= h($u['telefono']) ?></td>
                    <td><span class="etiqueta-tipo"><?= h($u['rol']) ?></span></td>
                    <td><span class="estatus <?= (int) $u['status'] === 1 ? 'estatus--atendida' : 'estatus--cancelada' ?>"><?= (int) $u['status'] === 1 ? 'Activo' : 'Inactivo' ?></span></td>
                    <td>
                        <?php if ((int) $u['id'] !== $yoId): ?>
                            <form method="POST" action="crear_personal.php" class="form-inline">
                                <?= csrf_campo() ?>
                                <input type="hidden" name="accion" value="estado">
                                <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                <input type="hidden" name="nuevo_estado" value="<?= (int) $u['status'] === 1 ? 0 : 1 ?>">
                                <button type="submit" class="btn-mini"><?= (int) $u['status'] === 1 ? 'Desactivar' : 'Activar' ?></button>
                            </form>
                        <?php else: ?>
                            <small>(tú)</small>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </fieldset>
</main>
<script src="js/telefono.js"></script>
</body>
</html>
