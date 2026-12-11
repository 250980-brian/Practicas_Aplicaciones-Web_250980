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
$rol = htmlspecialchars($_SESSION['usuario_rol'] ?? 'Cliente', ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel SGTM - Práctica 06</title>
    <link rel="stylesheet" href="styles.css">
    <style>
    .dashboard-card {
        position: relative;
        overflow: hidden;
        width: min(100%, 720px);
        margin: 0 auto;
        padding: clamp(28px, 5vw, 44px);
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
        width: 96px;
        height: 96px;
        object-fit: contain;
        border-radius: 50%;
    }
    .dashboard-user {
        color: #0284c7;
        font-weight: 700;
    }
    .dashboard-actions {
        margin-top: 24px;
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
        justify-content: center;
    }
    .btn-link {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 44px;
        padding: 0 20px;
        border-radius: 8px;
        background: #0284c7;
        color: #ffffff;
        font-weight: 700;
        text-decoration: none;
    }
    .btn-link.secondary {
        background: #e2e8f0;
        color: #1e293b;
    }
    </style>
</head>
<body>
    <main class="dashboard-card">
        <img src="assets/logotipo.png" alt="Logotipo SGTM" class="dashboard-logo">
        <h1>¡Bienvenido, <?= $nombre ?>!</h1>
        <p class="dashboard-user">Usuario: <?= $usuario ?> · Rol: <?= $rol ?></p>
        <p>Sistema Gestor de Talleres Mecánicos · Práctica 06</p>

        <div class="dashboard-actions">
            <?php if ($rol === 'Gerente' || $rol === 'Trabajador'): ?>
                <a href="almacen.php" class="btn-link">Préstamos, Entregas e Inventario</a>
            <?php endif; ?>
            <?php if ($rol === 'Gerente'): ?>
                <a href="crear_personal.php" class="btn-link">Crear Usuarios (Gerente)</a>
            <?php endif; ?>
            <?php if ($rol === 'Cliente'): ?>
                <p style="width:100%; color:#64748b;">Tu cuenta está registrada como <strong>Cliente</strong>. Puedes consultar tu perfil o cerrar sesión.</p>
            <?php endif; ?>
            <a href="logout.php" class="btn-link secondary">Cerrar sesión</a>
        </div>
    </main>
</body>
</html>
