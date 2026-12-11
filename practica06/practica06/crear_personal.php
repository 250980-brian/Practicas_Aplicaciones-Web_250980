<?php
session_start();
require_once __DIR__ . '/config.php';

if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

if (($_SESSION['usuario_rol'] ?? '') !== 'Gerente') {
    http_response_code(403);
    exit('Acceso restringido: solo el Gerente puede crear usuarios de Gerente o Trabajador.');
}

$error = '';
$exito = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre = trim($_POST['nombre'] ?? '');
    $usuario = trim($_POST['usuario'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $telefono = preg_replace('/\D/', '', $_POST['telefono'] ?? '');
    $rol = $_POST['rol'] ?? 'Trabajador';
    $password = $_POST['password'] ?? '';

    $rolesPermitidos = ['Gerente', 'Trabajador', 'Cliente'];
    if (!in_array($rol, $rolesPermitidos, true)) {
        $rol = 'Trabajador';
    }

    if ($nombre === '' || $usuario === '' || $email === '' || $telefono === '' || $password === '') {
        $error = 'Completa todos los campos obligatorios.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Correo electrónico inválido.';
    } elseif (!preg_match('/^[0-9]{1,10}$/', $telefono)) {
        $error = 'El teléfono debe contener únicamente números y máximo 10 dígitos.';
    } elseif (strlen($password) < 6) {
        $error = 'La contraseña debe tener al menos 6 caracteres.';
    } else {
        $check = $pdo->prepare('SELECT id FROM usuario WHERE usuario = :usuario OR email = :email LIMIT 1');
        $check->execute(['usuario' => $usuario, 'email' => $email]);

        if ($check->fetch()) {
            $error = 'Ese usuario o correo ya existe.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare(
                'INSERT INTO usuario (nombre, usuario, email, telefono, password, rol, status)
                 VALUES (:nombre, :usuario, :email, :telefono, :password, :rol, 1)'
            );
            $stmt->execute([
                'nombre' => $nombre,
                'usuario' => $usuario,
                'email' => $email,
                'telefono' => $telefono,
                'password' => $hash,
                'rol' => $rol,
            ]);
            $exito = "Usuario '{$usuario}' creado con rol {$rol}.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MecaGest - Creación de Usuarios (Gerente)</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
<header>
    <h1>MecaGest</h1>
    <h2>Creación de Usuarios</h2>
    <p>Panel exclusivo del rol <strong>Gerente</strong>.</p>
</header>
<main>
    <nav class="menu-nav">
        <a href="dashboard.php">Panel</a>
        <a href="almacen.php">Préstamos, Entregas e Inventario</a>
        <a href="crear_personal.php" class="activo">Crear Usuario</a>
        <a href="logout.php">Cerrar sesión</a>
    </nav>

    <fieldset>
        <legend>Nuevo Usuario del Sistema</legend>
        <?php if ($error !== ''): ?><div class="alerta"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
        <?php if ($exito !== ''): ?><div class="mensaje-simulacion"><?= htmlspecialchars($exito, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>

        <form method="POST" action="crear_personal.php">
            <div class="grid-2-col">
                <div class="input-group">
                    <label for="nombre">Nombre completo *</label>
                    <input type="text" id="nombre" name="nombre" required>
                </div>
                <div class="input-group">
                    <label for="usuario">Nombre de usuario *</label>
                    <input type="text" id="usuario" name="usuario" required>
                </div>
                <div class="input-group">
                    <label for="email">Correo electrónico *</label>
                    <input type="email" id="email" name="email" required>
                </div>
                <div class="input-group">
                    <label for="telefono">Teléfono (solo números, hasta 10 dígitos) *</label>
                    <input type="tel" id="telefono" name="telefono" inputmode="numeric" pattern="[0-9]{1,10}" maxlength="10" required>
                </div>
                <div class="input-group">
                    <label for="rol">Rol *</label>
                    <select id="rol" name="rol">
                        <option value="Trabajador">Trabajador</option>
                        <option value="Gerente">Gerente</option>
                        <option value="Cliente">Cliente</option>
                    </select>
                </div>
                <div class="input-group">
                    <label for="password">Contraseña (mín. 6 caracteres) *</label>
                    <input type="password" id="password" name="password" minlength="6" required>
                </div>
            </div>
            <button type="submit" class="btn-primary">Registrar usuario</button>
        </form>
    </fieldset>
</main>
<script>
document.getElementById('telefono').addEventListener('input', function () {
    this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10);
});
</script>
</body>
</html>
