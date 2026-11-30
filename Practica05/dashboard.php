<?php
$isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

$nombre = htmlspecialchars($_SESSION['usuario_nombre'] ?? 'Usuario', ENT_QUOTES, 'UTF-8');
$usuario = htmlspecialchars($_SESSION['usuario_usuario'] ?? '', ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel SGTM</title>
    <link rel="stylesheet" href="css/styles.css">
    <style>
        .dashboard-card { width: min(100%, 680px); padding: clamp(28px, 5vw, 48px); border: 1px solid rgba(120,165,220,.22); border-radius: 20px; background: rgba(12,31,65,.92); box-shadow: 0 24px 70px rgba(0,0,0,.38); text-align: center; }
        .dashboard-logo { width: 100px; height: 100px; object-fit: contain; }
        .dashboard-card h1 { margin: 18px 0 8px; }
        .dashboard-card p { color: #9aabc6; line-height: 1.6; }
        .dashboard-user { color: #67e8f9 !important; }
        .dashboard-actions { margin-top: 28px; }
        .dashboard-actions a { display: inline-flex; align-items: center; justify-content: center; min-height: 46px; padding: 0 24px; border-radius: 9px; background: #00c4d6; color: #03152c; font-weight: 700; text-decoration: none; }
        .dashboard-actions a:hover { filter: brightness(1.08); }
    </style>
</head>
<body>
    <main class="dashboard-card">
        <img src="assets/logotipo.png" alt="Logotipo SGTM" class="dashboard-logo">
        <h1>¡Bienvenido al sistema, <?= $nombre ?>!</h1>
        <p class="dashboard-user">Usuario: <?= $usuario ?></p>
        <p>Has iniciado sesión correctamente en el Sistema Gestor de Talleres Mecánicos.</p>
        <div class="dashboard-actions"><a href="logout.php">Cerrar sesión</a></div>
    </main>
</body>
</html>
