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
    .dashboard-card {
     position: relative;
     overflow: hidden;
     width: min(100%, 680px);
     padding: clamp(28px, 5vw, 48px);
     border: 1px solid #e2e8f0;
     border-radius: 16px;
     background: #ffffff;
     box-shadow: 0 10px 25px -5px rgba(0, 0, 0, .08);
     text-align: center;
    }
    .dashboard-card::before {
     content: "";
     position: absolute;
     top: 0; left: 0; right: 0;
     height: 4px;
     background: linear-gradient(90deg, #0284c7, #06b6d4);
    }
    .dashboard-logo {
     width: 100px;
     height: 100px;
     object-fit: contain;
     filter: drop-shadow(0 8px 20px rgba(2, 132, 199, .15));
    }
    .dashboard-card h1 {
     margin: 18px 0 8px;
     color: #0f172a;
    }
    .dashboard-card p {
     color: #64748b;
     line-height: 1.6;
    }
    .dashboard-user {
        color: #0284c7 !important;
        font-weight: 700;
    }
    .dashboard-actions {
        margin-top: 28px;
    }
    .dashboard-actions a {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 46px;
        padding: 0 24px;
        border-radius: 8px;
        background: linear-gradient(110deg, #0284c7, #06b6d4);
        color: #ffffff;
        font-weight: 700;
        text-decoration: none;
        box-shadow: 0 4px 12px rgba(2, 132, 199, .28);
        transition: transform .2s, background .2s;
    }
    .dashboard-actions a:hover {
        transform: translateY(-1px);
        background: #0369a1;
    }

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
