<?php
session_start();
require_once __DIR__ . '/config.php';

$error = '';
$exito = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre = trim($_POST['nombre'] ?? '');
    $usuario = trim($_POST['usuario'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $telefono = preg_replace('/\D/', '', $_POST['telefono'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmar = $_POST['confirmar_password'] ?? '';

    if ($nombre === '' || $usuario === '' || $email === '' || $telefono === '' || $password === '') {
        $error = 'Completa todos los campos obligatorios.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'El correo electrónico no tiene un formato válido.';
    } elseif (!preg_match('/^[0-9]{1,10}$/', $telefono)) {
        $error = 'El teléfono debe contener únicamente números y máximo 10 dígitos.';
    } elseif ($password !== $confirmar) {
        $error = 'Las contraseñas no coinciden.';
    } elseif (strlen($password) < 6) {
        $error = 'La contraseña debe tener al menos 6 caracteres.';
    } else {
        $check = $pdo->prepare('SELECT id FROM usuario WHERE usuario = :usuario OR email = :email LIMIT 1');
        $check->execute(['usuario' => $usuario, 'email' => $email]);

        if ($check->fetch()) {
            $error = 'Ese nombre de usuario o correo ya está registrado.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare(
                'INSERT INTO usuario (nombre, usuario, email, telefono, password, rol, status)
                 VALUES (:nombre, :usuario, :email, :telefono, :password, "Cliente", 1)'
            );
            $stmt->execute([
                'nombre' => $nombre,
                'usuario' => $usuario,
                'email' => $email,
                'telefono' => $telefono,
                'password' => $hash,
            ]);
            $exito = 'Cuenta de Cliente creada correctamente. Ya puedes iniciar sesión.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MecaGest - Registro de Cliente</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
<header>
    <h1>MecaGest</h1>
    <h2>Crear cuenta de Cliente</h2>
    <p>Registro exclusivo para clientes (el rol Cliente se asigna automáticamente).</p>
</header>
<main>
    <fieldset>
        <legend>Registro de Cliente</legend>
        <?php if ($error !== ''): ?>
            <div class="alerta"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <?php if ($exito !== ''): ?>
            <div class="mensaje-simulacion"><?= htmlspecialchars($exito, ENT_QUOTES, 'UTF-8') ?> <a href="login.php">Iniciar sesión</a></div>
        <?php endif; ?>

        <form method="POST" action="registro.php">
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
                    <input type="tel" id="telefono" name="telefono" inputmode="numeric" pattern="[0-9]{1,10}" maxlength="10" placeholder="7711234567" required>
                </div>
                <div class="input-group">
                    <label for="password">Contraseña (mín. 6 caracteres) *</label>
                    <input type="password" id="password" name="password" minlength="6" required>
                </div>
                <div class="input-group">
                    <label for="confirmar_password">Confirmar contraseña *</label>
                    <input type="password" id="confirmar_password" name="confirmar_password" minlength="6" required>
                </div>
            </div>
            <div class="btn-group between">
                <a href="login.php" class="btn-secondary" style="text-decoration:none; padding:12px 20px; border-radius:8px;">Volver al login</a>
                <button type="submit" class="btn-primary">Crear cuenta</button>
            </div>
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
