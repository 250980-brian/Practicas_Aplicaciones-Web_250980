<?php
// Configurar la cookie de sesión antes de iniciar la sesión.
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

// Control básico de intentos fallidos (Máximo 5 intentos, bloqueo de 2 minutos)
$maxIntentos = 5;
$tiempoBloqueo = 120; // segundos
$_SESSION['login_intentos'] = $_SESSION['login_intentos'] ?? 0;
$_SESSION['login_bloqueado_hasta'] = $_SESSION['login_bloqueado_hasta'] ?? 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ahora = time();

    if ($_SESSION['login_bloqueado_hasta'] > $ahora) {
        $restante = $_SESSION['login_bloqueado_hasta'] - $ahora;
        $error = "Demasiados intentos fallidos. Intenta de nuevo en {$restante} segundos.";
    } else {
        // Si ya pasó el tiempo de bloqueo, reiniciar contador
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
                'SELECT id, usuario, password, nombre, status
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
                // Login exitoso: limpiar bloqueos y regenerar ID de sesión
                $_SESSION['login_intentos'] = 0;
                $_SESSION['login_bloqueado_hasta'] = 0;

                session_regenerate_id(true);
                $_SESSION['usuario_id'] = (int) $user['id'];
                $_SESSION['usuario_nombre'] = $user['nombre'];
                $_SESSION['usuario_usuario'] = $user['usuario'];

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

            // Registrar intento fallido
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
    <title>SGTM - Iniciar Sesión</title>
    <link rel="preconnect" href="https://googleapis.com">
    <link rel="preconnect" href="https://gstatic.com" crossorigin>
    <link href="https://googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/styles.css">
    <style>
        .alert-error {
            background: rgba(220, 38, 38, 0.14);
            border: 1px solid rgba(248, 113, 113, 0.35);
            color: #fca5a5;
            padding: 0.8rem 1rem;
            border-radius: 10px;
            font-size: 0.85rem;
            font-weight: 500;
            margin-bottom: 1.2rem;
            text-align: center;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.04);
        }
    </style>
</head>
<body>
    <div class="bg-decoration" aria-hidden="true">
        <div class="dots-top-right"></div>
        <div class="dots-bottom-left"></div>
        <svg class="bg-gear" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2">
            <path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"/>
            <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1Z"/>
        </svg>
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
                        <svg class="input-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>
                        </svg>
                        <input type="text" id="username" name="username" placeholder="Ingresa tu usuario o correo" value="<?= htmlspecialchars($usuario_ingresado, ENT_QUOTES, 'UTF-8') ?>" autocomplete="username" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="password">Contraseña</label>
                    <div class="input-wrapper">
                        <svg class="input-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                        </svg>
                        <input type="password" id="password" name="password" placeholder="Ingresa tu contraseña" autocomplete="current-password" required>
                        <button type="button" class="toggle-password" id="togglePassword" aria-label="Mostrar contraseña" aria-pressed="false">
                            <svg id="eyeIcon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" width="18" height="18" aria-hidden="true">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <div class="form-options">
                    <label class="checkbox-container">
                        <input type="checkbox" name="remember" value="1" <?= $usuario_ingresado !== '' ? 'checked' : '' ?>>
                        <span class="checkmark"></span>
                        Recordarme
                    </label>
                    <a href="recuperar.php" class="forgot-link">¿Olvidaste tu contraseña?</a>
                </div>

                <button type="submit" class="btn-submit" id="submitBtn">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18" aria-hidden="true">
                        <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/>
                    </svg>
                    <span id="btnText">INGRESAR</span>
                </button>
            </form>
        </section>

        <footer class="security-footer">
            <p>© <?= date('Y') ?> SGTM · Acceso restringido a personal autorizado</p>
        </footer>
    </main>

    <script>
     const togglePassword = document.querySelector('#togglePassword');
     const passwordField = document.querySelector('#password');
     const eyeIcon = document.querySelector('#eyeIcon');
     const eyeOpenSVG = '';
     const eyeOffSVG = '';
     togglePassword.addEventListener('click', () => {
     const showing = passwordField.type === 'password';
     passwordField.type = showing ? 'text' : 'password';
     eyeIcon.innerHTML = showing ? eyeOffSVG : eyeOpenSVG;
     togglePassword.setAttribute('aria-pressed', String(showing));
     togglePassword.setAttribute('aria-label', showing ? 'Ocultar contraseña' : 'Mostrar contraseña');
     });
     const loginForm = document.querySelector('#loginForm');
     const submitBtn = document.querySelector('#submitBtn');
     const btnText = document.querySelector('#btnText');
     loginForm.addEventListener('submit', () => {
     submitBtn.disabled = true;
     btnText.textContent = 'VERIFICANDO...';
     });
    </script>
</body>
</html>
