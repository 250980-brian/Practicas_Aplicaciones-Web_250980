<?php
/**
 * auth.php - Sesión segura, control de roles, CSRF y validación de teléfono.
 * Todas las páginas hacen: require_once __DIR__ . '/auth.php';
 */
require_once __DIR__ . '/config.php';

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

const ROLES = ['Gerente', 'Trabajador', 'Cliente'];
const TEL_MAX = 10;   // máximo de dígitos
const TEL_MIN = 1;    // pon 10 aquí si quieres EXACTAMENTE 10 dígitos
const PASS_MIN = 8;   // longitud mínima de contraseña para cuentas nuevas
const USER_MIN = 4;   // longitud mínima del nombre de usuario

/** Escapa texto para imprimirlo en HTML. */
function h($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

/** Largo en caracteres (usa mbstring si está disponible; si no, strlen). */
function largo(string $t): int
{
    return function_exists('mb_strlen') ? mb_strlen($t, 'UTF-8') : strlen($t);
}

/**
 * Exige sesión iniciada. Además vuelve a consultar la BD en cada petición:
 * si el usuario fue desactivado o le cambiaron el rol, se aplica de inmediato.
 */
function requerir_login(): void
{
    global $pdo;
    if (!isset($_SESSION['usuario_id'])) {
        header('Location: login.php');
        exit;
    }
    $stmt = $pdo->prepare('SELECT nombre, usuario, rol, status FROM usuario WHERE id = :id');
    $stmt->execute(['id' => (int) $_SESSION['usuario_id']]);
    $u = $stmt->fetch();
    if (!$u || (int) $u['status'] !== 1) {
        $_SESSION = [];
        session_destroy();
        header('Location: login.php');
        exit;
    }
    $_SESSION['usuario_nombre'] = $u['nombre'];
    $_SESSION['usuario_usuario'] = $u['usuario'];
    $_SESSION['usuario_rol'] = $u['rol'];
}

/** Exige sesión y que el rol esté en la lista permitida (si no, 403). */
function requerir_rol(array $rolesPermitidos): void
{
    requerir_login();
    if (!in_array($_SESSION['usuario_rol'], $rolesPermitidos, true)) {
        http_response_code(403);
        exit('Acceso restringido: tu rol (' . h($_SESSION['usuario_rol']) . ') no tiene permiso para esta página.');
    }
}

/* ----------------------------- CSRF ----------------------------- */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_campo(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

/** Devuelve true si el token enviado por POST coincide con el de la sesión. */
function csrf_valido(): bool
{
    return isset($_POST['csrf'], $_SESSION['csrf'])
        && hash_equals($_SESSION['csrf'], (string) $_POST['csrf']);
}

/* ------------------------- Mensajes flash ------------------------- */
function flash(string $tipo, string $texto): void
{
    $_SESSION['flash'] = ['tipo' => $tipo, 'texto' => $texto];
}

function flash_tomar(): ?array
{
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function flash_html(): string
{
    $f = flash_tomar();
    if (!$f) {
        return '';
    }
    $clase = $f['tipo'] === 'ok' ? 'mensaje-simulacion' : 'alerta';
    return '<div class="' . $clase . '" role="alert">' . h($f['texto']) . '</div>';
}

/* ------------------------ Validaciones ------------------------ */

/**
 * Teléfono: SOLO dígitos (0-9), de TEL_MIN a TEL_MAX.
 * No "limpia" letras en silencio: si hay letras, espacios o símbolos, lo rechaza.
 * @return array [valor|null, mensajeError|null]
 */
function validar_telefono(string $telefono): array
{
    $telefono = trim($telefono);
    if ($telefono === '') {
        return [null, 'El teléfono es obligatorio.'];
    }
    if (!preg_match('/^[0-9]+$/', $telefono)) {
        return [null, 'El teléfono solo puede contener números (sin letras, espacios ni símbolos).'];
    }
    if (strlen($telefono) > TEL_MAX) {
        return [null, 'El teléfono no puede tener más de ' . TEL_MAX . ' dígitos.'];
    }
    if (strlen($telefono) < TEL_MIN) {
        return [null, 'El teléfono debe tener al menos ' . TEL_MIN . ' dígitos.'];
    }
    return [$telefono, null];
}

/**
 * Contraseña nueva: mínimo PASS_MIN caracteres, una mayúscula y un símbolo.
 * @return string|null mensaje de error o null si es válida
 */
function validar_password(string $p): ?string
{
    if (strlen($p) < PASS_MIN) {
        return 'La contraseña debe tener al menos ' . PASS_MIN . ' caracteres.';
    }
    if (!preg_match('/\p{Lu}/u', $p)) {
        return 'La contraseña debe incluir al menos una letra mayúscula.';
    }
    if (!preg_match('/[^\p{L}\p{N}\s]/u', $p)) {
        return 'La contraseña debe incluir al menos un símbolo especial (por ejemplo ! # $ %).';
    }
    return null;
}

/** Devuelve true si ya existe ese campo ('usuario' o 'email') en la tabla usuario. */
function usuario_campo_existe(string $campo, string $valor): bool
{
    global $pdo;
    if (!in_array($campo, ['usuario', 'email'], true)) {
        return false;
    }
    $s = $pdo->prepare("SELECT 1 FROM usuario WHERE {$campo} = :v LIMIT 1");
    $s->execute(['v' => $valor]);
    return (bool) $s->fetch();
}

/**
 * Valida los datos comunes de alta de usuario (registro de cliente y alta por Gerente).
 * @return string|null mensaje de error, o null si todo está bien. Rellena $d con los valores limpios.
 */
function validar_alta_usuario(array $post, ?array &$d): ?string
{
    global $pdo;
    $d = [
        'nombre'   => trim($post['nombre'] ?? ''),
        'usuario'  => trim($post['usuario'] ?? ''),
        'email'    => trim($post['email'] ?? ''),
        'telefono' => '',
        'password' => $post['password'] ?? '',
    ];

    if ($d['nombre'] === '' || $d['usuario'] === '' || $d['email'] === '' || $d['password'] === '') {
        return 'Completa todos los campos obligatorios.';
    }
    if (largo($d['nombre']) > 100 || largo($d['email']) > 150) {
        return 'El nombre o el correo son demasiado largos.';
    }
    if (!preg_match('/^[A-Za-z0-9._-]{' . USER_MIN . ',50}$/', $d['usuario'])) {
        return 'El usuario debe tener de ' . USER_MIN . ' a 50 caracteres: letras, números, punto, guion o guion bajo (sin espacios).';
    }
    if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
        return 'El correo electrónico no tiene un formato válido.';
    }
    [$tel, $errTel] = validar_telefono($post['telefono'] ?? '');
    if ($errTel !== null) {
        return $errTel;
    }
    $d['telefono'] = $tel;
    if (($errPass = validar_password($d['password'])) !== null) {
        return $errPass;
    }

    $check = $pdo->prepare('SELECT id FROM usuario WHERE usuario = :u OR email = :e LIMIT 1');
    $check->execute(['u' => $d['usuario'], 'e' => $d['email']]);
    if ($check->fetch()) {
        return 'Ese nombre de usuario o correo ya está registrado.';
    }
    return null;
}

/** Inserta un usuario ya validado (acepta además los datos opcionales del registro por pasos). */
function crear_usuario(array $d, string $rol): void
{
    global $pdo;
    $valores = [
        'nombre'   => $d['nombre'],
        'usuario'  => $d['usuario'],
        'email'    => $d['email'],
        'telefono' => $d['telefono'],
        'password' => password_hash($d['password'], PASSWORD_DEFAULT),
        'rol'      => $rol,
    ];
    // Lista fija (nunca viene del usuario) de columnas opcionales
    foreach (['titulo_cortesia', 'ap_paterno', 'ap_materno', 'genero', 'fecha_nacimiento',
              'direccion', 'pais', 'estado_entidad', 'ciudad', 'codigo_postal',
              'horario_desde', 'horario_hasta', 'facebook_url', 'linkedin_url',
              'fact_rfc', 'fact_razon_social', 'fact_regimen', 'fact_uso_cfdi', 'fact_cp', 'fact_constancia'] as $col) {
        if (isset($d[$col]) && $d[$col] !== '') {
            $valores[$col] = $d[$col];
        }
    }
    $cols = implode(', ', array_keys($valores));
    $marcas = ':' . implode(', :', array_keys($valores));
    $pdo->prepare("INSERT INTO usuario ({$cols}, status) VALUES ({$marcas}, 1)")->execute($valores);
}

/* --------------------------- Navegación --------------------------- */
function render_nav(string $activa): string
{
    $rol = $_SESSION['usuario_rol'] ?? 'Cliente';
    $items = ['dashboard.php' => 'Panel'];
    if ($rol === 'Cliente') {
        $items['almacen.php'] = 'Mis refacciones';
    } else {
        $items['almacen.php'] = 'Almacén e Inventario';
    }
    if ($rol === 'Gerente') {
        $items['crear_personal.php'] = 'Usuarios';
    }
    $items['logout.php'] = 'Cerrar sesión';

    $html = '<nav class="menu-nav">';
    foreach ($items as $archivo => $texto) {
        $cls = $archivo === $activa ? ' class="activo"' : '';
        $html .= '<a href="' . h($archivo) . '"' . $cls . '>' . h($texto) . '</a>';
    }
    return $html . '</nav>';
}
