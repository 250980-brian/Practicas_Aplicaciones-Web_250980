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

if (isset($_SESSION['usuario_id'])) {
    header('Location: dashboard.php');
    exit;
}

require_once __DIR__ . '/config.php';

$error = '';
$usuario_ingresado = $_COOKIE['sgtm_user'] ?? '';

$maxIntentos = 5;
$tiempoBloqueo = 120;
$_SESSION['login_intentos'] = $_SESSION['login_intentos'] ?? 0;
$_SESSION['login_bloqueado_hasta'] = $_SESSION['login_bloqueado_hasta'] ?? 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ahora = time();

    if ($_SESSION['login_bloqueado_hasta'] > $ahora) {
        $restante = $_SESSION['login_bloqueado_hasta'] - $ahora;
        $error = "Demasiados intentos fallidos. Intenta de nuevo en {$restante} segundos.";
    } else {
        if ($_SESSION['login_bloqueado_hasta'] !== 0 && $_SESSION['login_bloqueado_hasta'] <= $ahora) {
            $_SESSION['login_intentos'] = 0;
            $_SESSION['login_bloqueado_hasta'] = 0;
        }

        $usuario_ingresado = trim($_POST['username'] ?? '');
        $passwordIngresada = $_POST['password'] ?? '';
        $recordarme = isset($_POST['remember']);

        if ($usuario_ingresado === '' || $passwordIngresada === '') {
            $error = 'Por favor, completa todos los campos.';
        } else {
            $stmt = $pdo->prepare(
                'SELECT id, usuario, password, nombre, rol, status
                 FROM usuario
                 WHERE usuario = :usuario OR email = :email
                 LIMIT 1'
            );
            $stmt->execute([
                'usuario' => $usuario_ingresado,
                'email' => $usuario_ingresado,
            ]);
            $user = $stmt->fetch();

            if ($user && (int) $user['status'] === 1 && password_verify($passwordIngresada, $user['password'])) {
                $_SESSION['login_intentos'] = 0;
                $_SESSION['login_bloqueado_hasta'] = 0;

                session_regenerate_id(true);
                $_SESSION['usuario_id'] = (int) $user['id'];
                $_SESSION['usuario_nombre'] = $user['nombre'];
                $_SESSION['usuario_usuario'] = $user['usuario'];
                $_SESSION['usuario_rol'] = $user['rol'] ?? 'Cliente';

                setcookie('sgtm_user', $recordarme ? $user['usuario'] : '', [
                    'expires' => $recordarme ? time() + (86400 * 30) : time() - 3600,
                    'path' => '/',
                    'secure' => $isHttps,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);

                header('Location: dashboard.php');
                exit;
            }

            $_SESSION['login_intentos']++;
            if ($_SESSION['login_intentos'] >= $maxIntentos) {
                $_SESSION['login_bloqueado_hasta'] = $ahora + $tiempoBloqueo;
                $error = "Has superado el límite de intentos. Acceso bloqueado por 2 minutos.";
            } else {
                $intentosRestantes = $maxIntentos - $_SESSION['login_intentos'];
                $error = "Usuario o contraseña incorrectos (te quedan {$intentosRestantes} intentos).";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SGTM / MecaGest - Iniciar Sesión</title>
    <link rel="stylesheet" href="css/styles_2.css">
    <style>
    .alert-error {
        background-color: #fef2f2;
        border: 1px solid #f87171;
        color: #b91c1c;
        padding: 0.8rem 1rem;
        border-radius: 8px;
        font-size: 0.85rem;
        font-weight: 600;
        margin-bottom: 1.2rem;
        text-align: center;
    }
    .register-hint {
        margin-top: 16px;
        text-align: center;
        font-size: 0.88rem;
        color: var(--muted);
    }
    .register-hint a {
        color: var(--cyan);
        font-weight: 700;
        text-decoration: none;
    }
    .register-hint a:hover {
        text-decoration: underline;
    }
    </style>
</head>
<body>
    <div class="bg-decoration" aria-hidden="true">
        <div class="dots-top-right"></div>
        <div class="dots-bottom-left"></div>
    </div>

    <main class="login-wrapper">
        <header class="brand-header">
            <div class="logo-container">
                <img src="assets/logotipo.png" alt="Logotipo SGTM" class="brand-logo">
            </div>
            <h1 class="system-title"><span class="highlight">SGTM</span> - Sistema Gestor de<br>Talleres Mecánicos</h1>
        </header>

        <section class="login-card" aria-labelledby="login-title">
            <div class="card-header">
                <div class="user-badge" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="currentColor" width="22" height="22">
                        <path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/>
                    </svg>
                </div>
                <div class="card-titles">
                    <h2 id="login-title">Bienvenido de nuevo</h2>
                    <p>Inicia sesión para continuar</p>
                </div>
            </div>

            <?php if ($error !== ''): ?>
                <div class="alert-error" role="alert">
                    <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <form action="login.php" method="POST" class="login-form" id="loginForm">
                <div class="form-group">
                    <label for="username">Usuario o correo electrónico</label>
                    <div class="input-wrapper">
                        <input type="text" id="username" name="username" placeholder="Ingresa tu usuario o correo" value="<?= htmlspecialchars($usuario_ingresado, ENT_QUOTES, 'UTF-8') ?>" autocomplete="username" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="password">Contraseña</label>
                    <div class="input-wrapper">
                        <input type="password" id="password" name="password" placeholder="Ingresa tu contraseña" autocomplete="current-password" required>
                        <button type="button" class="toggle-password" id="togglePassword" aria-label="Mostrar contraseña" aria-pressed="false">Ver</button>
                    </div>
                </div>

                <div class="form-options">
                    <label class="checkbox-container">
                        <input type="checkbox" name="remember" value="1" <?= $usuario_ingresado !== '' ? 'checked' : '' ?>>
                        <span>Recordarme</span>
                    </label>
                    <a href="registro.php" class="forgot-link">Crear cuenta de Cliente</a>
                </div>

                <button type="submit" class="btn-submit" id="submitBtn">
                    <span id="btnText">INGRESAR</span>
                </button>
            </form>

            <p class="register-hint">¿Eres cliente nuevo? <a href="registro.php">Regístrate aquí</a></p>
        </section>

        <footer class="security-footer">
            <p>© <?= date('Y') ?> SGTM · Práctica 06</p>
        </footer>
    </main>

    <script>
    const togglePassword = document.querySelector('#togglePassword');
    const passwordField = document.querySelector('#password');
    if (togglePassword && passwordField) {
        togglePassword.addEventListener('click', () => {
            const showing = passwordField.type === 'password';
            passwordField.type = showing ? 'text' : 'password';
            togglePassword.textContent = showing ? 'Ocultar' : 'Ver';
            togglePassword.setAttribute('aria-pressed', String(showing));
        });
    }
    const loginForm = document.querySelector('#loginForm');
    const submitBtn = document.querySelector('#submitBtn');
    const btnText = document.querySelector('#btnText');
    if (loginForm && submitBtn && btnText) {
        loginForm.addEventListener('submit', () => {
            submitBtn.disabled = true;
            btnText.textContent = 'VERIFICANDO...';
        });
    }
    </script>
</body>
</html>
