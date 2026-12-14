<?php
require_once __DIR__ . '/auth.php';

// Si ya hay sesión no tiene sentido registrarse otra vez
if (isset($_SESSION['usuario_id'])) {
    header('Location: dashboard.php');
    exit;
}

const TITULOS = ['Sr.', 'Sra.', 'Srita.', 'Ing.', 'Dr.', 'Mtro.', 'Ninguno'];
const GENEROS = ['F' => 'Femenino', 'M' => 'Masculino', 'X' => 'Prefiero no decirlo'];
const ESTADOS_MX = ['Aguascalientes', 'Baja California', 'Baja California Sur', 'Campeche', 'Chiapas', 'Chihuahua',
    'Ciudad de México', 'Coahuila', 'Colima', 'Durango', 'Estado de México', 'Guanajuato', 'Guerrero', 'Hidalgo',
    'Jalisco', 'Michoacán', 'Morelos', 'Nayarit', 'Nuevo León', 'Oaxaca', 'Puebla', 'Querétaro', 'Quintana Roo',
    'San Luis Potosí', 'Sinaloa', 'Sonora', 'Tabasco', 'Tamaulipas', 'Tlaxcala', 'Veracruz', 'Yucatán', 'Zacatecas'];
const RE_NOMBRE = '/^[\p{L}\p{M}\s.\'-]{2,60}$/u';
const EDAD_MINIMA = 18;
const RE_HORA = '/^([01]\d|2[0-3]):[0-5]\d$/';
const RE_FACEBOOK = '#^https?://(www\.)?facebook\.com/\S+$#i';
const RE_LINKEDIN = '#^https?://([a-z]{2,3}\.)?linkedin\.com/in/\S+$#i';
const RE_RFC = '/^[A-ZÑ&]{3,4}[0-9]{6}[A-Z0-9]{3}$/u';
const CONSTANCIA_MAX = 2 * 1024 * 1024;   // 2 MB
const REGIMENES = ['601' => '601 - General de Ley Personas Morales', '603' => '603 - Personas Morales con Fines no Lucrativos',
    '605' => '605 - Sueldos y Salarios', '606' => '606 - Arrendamiento', '612' => '612 - Personas Físicas con Actividades Empresariales',
    '621' => '621 - Incorporación Fiscal', '626' => '626 - Régimen Simplificado de Confianza'];
const USOS_CFDI = ['G01' => 'G01 - Adquisición de mercancías', 'G03' => 'G03 - Gastos en general', 'P01' => 'P01 - Por definir', 'S01' => 'S01 - Sin efectos fiscales'];
// Municipios de ejemplo -> código postal sugerido (solo datos académicos)
const MUNICIPIOS_CP = ['Xicotepec' => '73080', 'Huauchinango' => '73160', 'Zacatlán' => '73310', 'Teziutlán' => '73800',
    'Puebla' => '72000', 'Cholula' => '72760', 'Atlixco' => '74200', 'Tehuacán' => '75700', 'San Martín Texmelucan' => '74000'];

/** Valores iniciales del formulario (también se usan al limpiar tras un registro exitoso). */
function valores_iniciales(array $campos): array
{
    $old = array_fill_keys($campos, '');
    $old['pais'] = 'México';
    $old['horario_desde'] = '09:00';
    $old['horario_hasta'] = '18:00';
    return $old;
}

/** Valida la constancia de situación fiscal (opcional): PDF real de hasta 2 MB. */
function validar_constancia(?array $f): ?string
{
    if ($f === null || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;   // es opcional
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        return 'No se pudo subir la constancia. Inténtalo de nuevo.';
    }
    if ($f['size'] > CONSTANCIA_MAX) {
        return 'La constancia no puede pesar más de 2 MB.';
    }
    $mime = function_exists('finfo_open') ? finfo_file(finfo_open(FILEINFO_MIME_TYPE), $f['tmp_name']) : 'application/pdf';
    $cabecera = (string) file_get_contents($f['tmp_name'], false, null, 0, 5);
    if ($mime !== 'application/pdf' || $cabecera !== '%PDF-') {
        return 'La constancia debe ser un archivo PDF válido.';
    }
    return null;
}

/** Guarda la constancia fuera del alcance público (uploads/constancias, con .htaccess que la bloquea). */
function guardar_constancia(?array $f): ?string
{
    if ($f === null || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }
    $dir = __DIR__ . '/uploads/constancias';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        return null;
    }
    if (!is_file($dir . '/.htaccess')) {
        file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
    }
    $nombre = bin2hex(random_bytes(16)) . '.pdf';
    return move_uploaded_file($f['tmp_name'], $dir . '/' . $nombre) ? $nombre : null;
}

/**
 * Valida TODO el formulario por pasos (el JS ya lo hizo, pero aquí no nos fiamos del navegador).
 * @return array [mensaje|null, índice del paso donde está el error|null]
 */
function validar_registro(array $p, ?array &$d): array
{
    $g = fn(string $k) => trim((string) ($p[$k] ?? ''));
    $d = [
        'titulo_cortesia' => $g('titulo'), 'nombre_pila' => $g('nombre'), 'ap_paterno' => $g('ap_paterno'),
        'ap_materno' => $g('ap_materno'), 'genero' => $g('genero'), 'fecha_nacimiento' => $g('fecha_nacimiento'),
        'email' => $g('email'), 'telefono' => $g('telefono'), 'usuario' => $g('usuario'),
        'password' => (string) ($p['password'] ?? ''), 'direccion' => $g('direccion'), 'pais' => $g('pais'),
        'estado_entidad' => $g('estado_entidad'), 'ciudad' => $g('ciudad'), 'codigo_postal' => $g('codigo_postal'),
        'horario_desde' => $g('horario_desde'), 'horario_hasta' => $g('horario_hasta'),
        'facebook_url' => $g('facebook_url'), 'linkedin_url' => $g('linkedin_url'),
        'fact_rfc' => strtoupper($g('fact_rfc')), 'fact_razon_social' => $g('fact_razon_social'),
        'fact_regimen' => $g('fact_regimen'), 'fact_uso_cfdi' => $g('fact_uso_cfdi'), 'fact_cp' => $g('fact_cp'),
        'fact_constancia' => '',
    ];

    // ---- Paso 1: datos personales
    if ($d['titulo_cortesia'] !== '' && !in_array($d['titulo_cortesia'], TITULOS, true)) {
        return ['Selecciona un título de cortesía válido.', 0];
    }
    if (!preg_match(RE_NOMBRE, $d['nombre_pila'])) {
        return ['Escribe tu nombre (2 a 60 letras).', 0];
    }
    if (!preg_match(RE_NOMBRE, $d['ap_paterno'])) {
        return ['Escribe tu apellido paterno (2 a 60 letras).', 0];
    }
    if ($d['ap_materno'] !== '' && !preg_match(RE_NOMBRE, $d['ap_materno'])) {
        return ['El apellido materno solo puede tener letras (2 a 60).', 0];
    }
    if ($d['genero'] !== '' && !isset(GENEROS[$d['genero']])) {
        return ['Selecciona un género válido.', 0];
    }
    if ($d['fecha_nacimiento'] === '') {
        return ['Selecciona tu fecha de nacimiento.', 0];
    }
    $f = DateTime::createFromFormat('!Y-m-d', $d['fecha_nacimiento']);
    $ok = $f && $f->format('Y-m-d') === $d['fecha_nacimiento'];
    if (!$ok || $f > new DateTime('today') || $f < new DateTime('1900-01-01')) {
        return ['La fecha de nacimiento no es válida (no puede ser futura).', 0];
    }
    if ($f->diff(new DateTime('today'))->y < EDAD_MINIMA) {
        return ['Debes ser mayor de edad (' . EDAD_MINIMA . ' años o más) para registrarte.', 0];
    }

    // ---- Paso 2: contacto
    if ($d['email'] === '' || strlen($d['email']) > 150 || !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
        return ['El correo electrónico no tiene un formato válido.', 1];
    }
    [$tel, $errTel] = validar_telefono($d['telefono']);
    if ($errTel !== null) {
        return [$errTel, 1];
    }
    $d['telefono'] = $tel;

    if ($d['horario_desde'] !== '' || $d['horario_hasta'] !== '') {
        if (!preg_match(RE_HORA, $d['horario_desde']) || !preg_match(RE_HORA, $d['horario_hasta'])) {
            return ['Indica el horario de contacto completo (desde y hasta).', 1];
        }
        if ($d['horario_desde'] >= $d['horario_hasta']) {
            return ['La hora «Hasta» debe ser posterior a la hora «Desde».', 1];
        }
    }
    foreach ([['fb_activo', 'facebook_url', RE_FACEBOOK, 'Facebook', 'https://facebook.com/usuario'],
              ['li_activo', 'linkedin_url', RE_LINKEDIN, 'LinkedIn', 'https://linkedin.com/in/usuario']] as [$chk, $k, $re, $red, $ej]) {
        if (empty($p[$chk])) {
            $d[$k] = '';   // casilla apagada: se ignora lo que venga en el campo
        } elseif (strlen($d[$k]) > 255 || !preg_match($re, $d[$k])) {
            return ["El enlace de {$red} no es válido (ejemplo: {$ej}).", 1];
        }
    }

    // ---- Paso 3: acceso
    if (!preg_match('/^[A-Za-z0-9._-]{' . USER_MIN . ',50}$/', $d['usuario'])) {
        return ['El usuario debe tener de ' . USER_MIN . ' a 50 caracteres: letras, números, punto, guion o guion bajo.', 2];
    }
    if (($e = validar_password($d['password'])) !== null) {
        return [$e, 2];
    }
    if ($d['password'] !== (string) ($p['confirmar_password'] ?? '')) {
        return ['Las contraseñas no coinciden.', 2];
    }

    // ---- Paso 4: ubicación
    foreach ([['direccion', 'la calle y número', 150], ['pais', 'el país', 60], ['estado_entidad', 'el estado', 60], ['ciudad', 'la ciudad o municipio', 80]] as [$k, $txt, $max]) {
        if ($d[$k] === '' || largo($d[$k]) > $max) {
            return ["Indica {$txt} (máximo {$max} caracteres).", 3];
        }
    }
    if ($d['codigo_postal'] !== '' && !preg_match('/^[0-9]{5}$/', $d['codigo_postal'])) {
        return ['El código postal debe tener 5 dígitos numéricos.', 3];
    }

    // ---- Paso 5: facturación (opcional) y términos
    if (!empty($p['fact_activa'])) {
        if (!preg_match(RE_RFC, $d['fact_rfc'])) {
            return ['El RFC no tiene un formato válido (ejemplo: ABCD010203XYZ).', 4];
        }
        if ($d['fact_razon_social'] === '' || largo($d['fact_razon_social']) > 150) {
            return ['Escribe el nombre o razón social para facturar (máximo 150 caracteres).', 4];
        }
        if (!isset(REGIMENES[$d['fact_regimen']])) {
            return ['Selecciona un régimen fiscal.', 4];
        }
        if (!isset(USOS_CFDI[$d['fact_uso_cfdi']])) {
            return ['Selecciona el uso del CFDI.', 4];
        }
        if (!preg_match('/^[0-9]{5}$/', $d['fact_cp'])) {
            return ['El código postal fiscal debe tener 5 dígitos.', 4];
        }
        if (($errArchivo = validar_constancia($_FILES['constancia'] ?? null)) !== null) {
            return [$errArchivo, 4];
        }
    } else {
        foreach (['fact_rfc', 'fact_razon_social', 'fact_regimen', 'fact_uso_cfdi', 'fact_cp'] as $k) {
            $d[$k] = '';   // sin casilla de facturación no se guarda nada
        }
    }
    if (empty($p['terminos'])) {
        return ['Debes aceptar los términos y condiciones para crear la cuenta.', 4];
    }

    // ---- Duplicados
    if (usuario_campo_existe('email', $d['email'])) {
        return ['Ese correo ya está registrado.', 1];
    }
    if (usuario_campo_existe('usuario', $d['usuario'])) {
        return ['Ese nombre de usuario ya está en uso.', 2];
    }

    $d['nombre'] = trim($d['nombre_pila'] . ' ' . $d['ap_paterno'] . ' ' . $d['ap_materno']);
    if (largo($d['nombre']) > 100) {
        return ['El nombre completo es demasiado largo (máximo 100 caracteres).', 0];
    }
    return [null, null];
}

$error = '';
$exito = '';
$paso = 0;
$campos = ['titulo', 'nombre', 'ap_paterno', 'ap_materno', 'genero', 'fecha_nacimiento', 'email', 'telefono',
    'usuario', 'direccion', 'pais', 'estado_entidad', 'ciudad', 'codigo_postal',
    'horario_desde', 'horario_hasta', 'fb_activo', 'facebook_url', 'li_activo', 'linkedin_url',
    'fact_activa', 'fact_rfc', 'fact_razon_social', 'fact_regimen', 'fact_uso_cfdi', 'fact_cp'];
$old = valores_iniciales($campos);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($campos as $k) {
        $old[$k] = trim((string) ($_POST[$k] ?? ''));
    }
    if (!csrf_valido()) {
        $error = 'La sesión del formulario expiró. Recarga la página e inténtalo de nuevo.';
    } else {
        [$error, $pasoErr] = validar_registro($_POST, $datos);
        $error = $error ?? '';
        if ($error !== '') {
            $paso = $pasoErr ?? 0;
        } else {
            if (!empty($_POST['fact_activa'])) {
                $datos['fact_constancia'] = guardar_constancia($_FILES['constancia'] ?? null) ?? '';
            }
            // El cliente SIEMPRE se crea con rol Cliente; el rol nunca viene del formulario.
            crear_usuario($datos, 'Cliente');
            $exito = 'Cuenta de Cliente creada correctamente. Ya puedes iniciar sesión.';
            $old = valores_iniciales($campos);
        }
    }
}
$sel = fn(string $k, string $v) => $old[$k] === $v ? 'selected' : '';
$chk = fn(string $k) => $old[$k] === '1' ? 'checked' : '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MecaGest: Registro de Nuevos Usuarios</title>
    <link rel="stylesheet" href="styles.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
<header>
    <h1>MecaGest</h1>
    <h2>Registro de Nuevos Usuarios</h2>
    <p>Complete los campos para crear su cuenta de Cliente en el sistema.</p>
</header>

<nav class="menu-nav" aria-label="Acceso">
    <a href="registro.php" class="activo"><i class="fas fa-user-plus"></i> Registro de usuarios</a>
    <a href="login.php"><i class="fas fa-right-to-bracket"></i> Iniciar sesión</a>
</nav>

<main>
    <?php if ($exito !== ''): ?>
        <div class="mensaje-simulacion"><i class="fas fa-circle-check"></i> <?= h($exito) ?> <a href="login.php">Iniciar sesión</a></div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="alerta" role="alert"><i class="fas fa-exclamation-circle"></i> <?= h($error) ?></div>
    <?php endif; ?>
    <div id="alerta-global" class="alerta oculta" role="alert">
        <i class="fas fa-exclamation-circle"></i> Revisa los campos señalados antes de continuar.
    </div>

    <div class="wizard-bar">
        <div class="wizard-paso-item activo" id="ind-0" title="Datos personales"><i class="fas fa-user"></i></div>
        <div class="line"></div>
        <div class="wizard-paso-item" id="ind-1" title="Contacto"><i class="fas fa-address-book"></i></div>
        <div class="line"></div>
        <div class="wizard-paso-item" id="ind-2" title="Acceso"><i class="fas fa-lock"></i></div>
        <div class="line"></div>
        <div class="wizard-paso-item" id="ind-3" title="Ubicación"><i class="fas fa-map-marker-alt"></i></div>
        <div class="line"></div>
        <div class="wizard-paso-item" id="ind-4" title="Facturación"><i class="fas fa-file-lines"></i></div>
    </div>

    <form id="registroForm" action="registro.php" method="post" enctype="multipart/form-data" novalidate data-paso-inicial="<?= (int) $paso ?>" autocomplete="off">
        <?= csrf_campo() ?>

        <!-- PASO 1 -->
        <fieldset class="wizard-paso paso-activo" id="paso-0">
            <legend>Datos Personales</legend>
            <div class="grid-2-col">
                <div class="input-group">
                    <label for="titulo">Título de Cortesía:</label>
                    <select id="titulo" name="titulo">
                        <option value="">Selecciona una opción</option>
                        <?php foreach (TITULOS as $t): ?>
                            <option <?= $sel('titulo', $t) ?>><?= h($t) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="input-group">
                    <label for="nombre">Nombre: *</label>
                    <input type="text" id="nombre" name="nombre" maxlength="60" placeholder="Brian Isael" value="<?= h($old['nombre']) ?>">
                </div>
                <div class="input-group">
                    <label for="ap_paterno">Apellido Paterno: *</label>
                    <input type="text" id="ap_paterno" name="ap_paterno" maxlength="60" placeholder="Ramirez" value="<?= h($old['ap_paterno']) ?>">
                </div>
                <div class="input-group">
                    <label for="ap_materno">Apellido Materno:</label>
                    <input type="text" id="ap_materno" name="ap_materno" maxlength="60" placeholder="Cortes" value="<?= h($old['ap_materno']) ?>">
                </div>
                <div class="input-group">
                    <label for="genero">Género:</label>
                    <select id="genero" name="genero">
                        <option value="">Selecciona una opción</option>
                        <?php foreach (GENEROS as $k => $txt): ?>
                            <option value="<?= h($k) ?>" <?= $sel('genero', $k) ?>><?= h($txt) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="input-group">
                    <label for="fecha_nacimiento">Fecha de Nacimiento: *</label>
                    <input type="date" id="fecha_nacimiento" name="fecha_nacimiento" max="<?= date('Y-m-d') ?>" value="<?= h($old['fecha_nacimiento']) ?>">
                </div>
            </div>
            <p id="resultadoEdad">Selecciona una fecha para calcular tu edad (debes ser mayor de 18 años).</p>
            <div class="btn-group right">
                <input type="reset" class="btn-secondary" value="Limpiar">
                <button type="button" class="btn-primary" onclick="moverPaso(1)">Siguiente paso &raquo;</button>
            </div>
        </fieldset>

        <!-- PASO 2 -->
        <fieldset class="wizard-paso" id="paso-1">
            <legend>Datos de Contacto</legend>
            <div class="grid-2-col">
                <div class="input-group">
                    <label for="email">Correo Electrónico: *</label>
                    <input type="email" id="email" name="email" maxlength="150" placeholder="brian@ejemplo.com" value="<?= h($old['email']) ?>">
                </div>
                <div class="input-group">
                    <label for="telefono">Número Telefónico: * <small>(solo números, máx. 10)</small></label>
                    <input type="tel" id="telefono" name="telefono" data-telefono inputmode="numeric" maxlength="10" placeholder="7711234567" value="<?= h($old['telefono']) ?>">
                </div>
            </div>

            <h4>Horario preferido de contacto</h4>
            <div class="grid-2-col">
                <div class="input-group">
                    <label for="horario_desde">Desde</label>
                    <input type="time" id="horario_desde" name="horario_desde" value="<?= h($old['horario_desde']) ?>">
                </div>
                <div class="input-group">
                    <label for="horario_hasta">Hasta</label>
                    <input type="time" id="horario_hasta" name="horario_hasta" value="<?= h($old['horario_hasta']) ?>">
                </div>
            </div>

            <h4>Redes sociales y mensajería</h4>
            <div class="grid-2-col">
                <div class="input-group">
                    <div class="checkbox-linea" style="margin-top:0"><input type="checkbox" id="fb_activo" name="fb_activo" value="1" <?= $chk('fb_activo') ?>><label for="fb_activo">Facebook</label></div>
                    <input type="url" id="facebook_url" name="facebook_url" maxlength="255" placeholder="https://facebook.com/usuario" value="<?= h($old['facebook_url']) ?>" disabled>
                    <small class="ayuda" data-ayuda-de="facebook_url">Activa la casilla para habilitar este campo.</small>
                </div>
                <div class="input-group">
                    <div class="checkbox-linea" style="margin-top:0"><input type="checkbox" id="li_activo" name="li_activo" value="1" <?= $chk('li_activo') ?>><label for="li_activo">LinkedIn</label></div>
                    <input type="url" id="linkedin_url" name="linkedin_url" maxlength="255" placeholder="https://linkedin.com/in/usuario" value="<?= h($old['linkedin_url']) ?>" disabled>
                    <small class="ayuda" data-ayuda-de="linkedin_url">Activa la casilla para habilitar este campo.</small>
                </div>
                <div class="input-group span-2">
                    <div class="checkbox-linea"><input type="checkbox" id="wa_activo"><label for="wa_activo">WhatsApp: Adjuntar QR</label></div>
                    <input type="file" id="wa_qr" accept="image/*" disabled>
                    <small class="ayuda" data-ayuda-de="wa_qr">Activa la casilla para habilitar este campo.</small>
                </div>
            </div>
            <div class="preview-card" id="wa_preview_card">
                <h4><i class="fas fa-qrcode"></i> Vista previa de WhatsApp</h4>
                <p class="preview-text" id="wa_texto">Selecciona un archivo de imagen para visualizar tu código QR.</p>
                <div class="preview-box" id="wa_preview"><div><i class="fas fa-image fa-3x"></i><p>Ningún archivo seleccionado</p></div></div>
                <p class="preview-note">Solo vista previa local; no se envía al servidor.</p>
            </div>

            <div class="btn-group between">
                <button type="button" class="btn-secondary" onclick="moverPaso(-1)">&laquo; Anterior</button>
                <div style="display:flex; gap:10px;"><input type="reset" class="btn-secondary" value="Limpiar"><button type="button" class="btn-primary" onclick="moverPaso(1)">Siguiente paso &raquo;</button></div>
            </div>
        </fieldset>

        <!-- PASO 3 -->
        <fieldset class="wizard-paso" id="paso-2">
            <legend>Datos de Acceso</legend>
            <div class="grid-2-col">
                <div class="input-group span-2">
                    <label for="usuario">Nombre de usuario: *</label>
                    <input type="text" id="usuario" name="usuario" maxlength="50" placeholder="brianisael" autocomplete="username" value="<?= h($old['usuario']) ?>">
                    <small class="ayuda">Utiliza al menos <?= USER_MIN ?> caracteres (letras, números, punto, guion o guion bajo).</small>
                </div>
                <div class="input-group">
                    <label for="password">Contraseña: *</label>
                    <div class="campo-password">
                        <input type="password" id="password" name="password" placeholder="**********" autocomplete="new-password">
                        <button type="button" class="btn-ojo" data-ojo="password" aria-label="Mostrar contraseña"><i class="fas fa-eye"></i></button>
                    </div>
                </div>
                <div class="input-group">
                    <label for="confirmar_password">Confirmar contraseña: *</label>
                    <div class="campo-password">
                        <input type="password" id="confirmar_password" name="confirmar_password" placeholder="***********" autocomplete="new-password">
                        <button type="button" class="btn-ojo" data-ojo="confirmar_password" aria-label="Mostrar contraseña"><i class="fas fa-eye"></i></button>
                    </div>
                </div>
            </div>
            <small class="ayuda">Requisitos: mínimo <?= PASS_MIN ?> caracteres, al menos una mayúscula y un símbolo especial. Ambas contraseñas deben coincidir.</small>
            <div class="btn-group between">
                <button type="button" class="btn-secondary" onclick="moverPaso(-1)">&laquo; Anterior</button>
                <div style="display:flex; gap:10px;"><input type="reset" class="btn-secondary" value="Limpiar"><button type="button" class="btn-primary" onclick="moverPaso(1)">Siguiente paso &raquo;</button></div>
            </div>
        </fieldset>

        <!-- PASO 4 -->
        <fieldset class="wizard-paso" id="paso-3">
            <legend>Datos de Ubicación</legend>
            <div class="grid-2-col">
                <div class="input-group span-2">
                    <label for="direccion">Calle y número: *</label>
                    <input type="text" id="direccion" name="direccion" maxlength="150" placeholder="Ej. Av. Juárez 125, Col. Centro" value="<?= h($old['direccion']) ?>">
                </div>
                <div class="input-group">
                    <label for="pais">País: *</label>
                    <input type="text" id="pais" name="pais" maxlength="60" value="<?= h($old['pais']) ?>">
                </div>
                <div class="input-group">
                    <label for="estado_entidad">Estado / entidad federativa: *</label>
                    <input type="text" id="estado_entidad" name="estado_entidad" list="listaEstados" maxlength="60" placeholder="Ej. Puebla" value="<?= h($old['estado_entidad']) ?>">
                    <datalist id="listaEstados">
                        <?php foreach (ESTADOS_MX as $e): ?><option value="<?= h($e) ?>"><?php endforeach; ?>
                    </datalist>
                </div>
                <div class="input-group">
                    <label for="ciudad">Ciudad / municipio: *</label>
                    <input type="text" id="ciudad" name="ciudad" list="listaCiudades" maxlength="80" placeholder="Ej. Huauchinango" value="<?= h($old['ciudad']) ?>">
                    <datalist id="listaCiudades">
                        <?php foreach (array_keys(MUNICIPIOS_CP) as $m): ?><option value="<?= h($m) ?>"><?php endforeach; ?>
                    </datalist>
                </div>
                <div class="input-group">
                    <label for="codigo_postal">Código postal:</label>
                    <input type="text" id="codigo_postal" name="codigo_postal" inputmode="numeric" maxlength="5" placeholder="73160" value="<?= h($old['codigo_postal']) ?>">
                </div>
                <div class="span-2">
                    <p class="nota-cp oculta" id="notaCP"><i class="fas fa-circle-info"></i> Código postal sugerido para una colonia de ejemplo. Confirma tu CP real antes de continuar.</p>
                </div>
            </div>
            <div class="btn-group between">
                <button type="button" class="btn-secondary" onclick="moverPaso(-1)">&laquo; Anterior</button>
                <div style="display:flex; gap:10px;"><input type="reset" class="btn-secondary" value="Limpiar"><button type="button" class="btn-primary" onclick="moverPaso(1)">Siguiente paso &raquo;</button></div>
            </div>
        </fieldset>

        <!-- PASO 5 -->
        <fieldset class="wizard-paso" id="paso-4">
            <legend>Facturación (opcional)</legend>
            <div class="checkbox-linea">
                <input type="checkbox" id="fact_activa" name="fact_activa" value="1" <?= $chk('fact_activa') ?>>
                <label for="fact_activa">Deseo proporcionar datos de facturación</label>
            </div>
            <div class="grid-2-col" id="bloqueFact">
                <div class="input-group">
                    <label for="fact_rfc">RFC</label>
                    <input type="text" id="fact_rfc" name="fact_rfc" maxlength="13" placeholder="Ej. ABCD010203XYZ" value="<?= h($old['fact_rfc']) ?>" disabled>
                </div>
                <div class="input-group">
                    <label for="fact_razon_social">Nombre o razón social</label>
                    <input type="text" id="fact_razon_social" name="fact_razon_social" maxlength="150" placeholder="Nombre para facturación" value="<?= h($old['fact_razon_social']) ?>" disabled>
                </div>
                <div class="input-group">
                    <label for="fact_regimen">Régimen fiscal</label>
                    <select id="fact_regimen" name="fact_regimen" disabled>
                        <option value="">Seleccionar régimen</option>
                        <?php foreach (REGIMENES as $c => $txt): ?><option value="<?= h($c) ?>" <?= $sel('fact_regimen', (string) $c) ?>><?= h($txt) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="input-group">
                    <label for="fact_uso_cfdi">Uso del CFDI</label>
                    <select id="fact_uso_cfdi" name="fact_uso_cfdi" disabled>
                        <option value="">Seleccionar uso</option>
                        <?php foreach (USOS_CFDI as $c => $txt): ?><option value="<?= h($c) ?>" <?= $sel('fact_uso_cfdi', (string) $c) ?>><?= h($txt) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="input-group">
                    <label for="fact_cp">Código postal fiscal</label>
                    <input type="text" id="fact_cp" name="fact_cp" inputmode="numeric" maxlength="5" placeholder="5 dígitos" value="<?= h($old['fact_cp']) ?>" disabled>
                </div>
                <div class="input-group">
                    <label for="constancia">Constancia de situación fiscal (PDF)</label>
                    <input type="file" id="constancia" name="constancia" accept="application/pdf,.pdf" disabled>
                    <small class="ayuda">Archivo opcional, PDF de hasta 2 MB.</small>
                </div>
            </div>
            <p class="nota-pie">Datos de ejemplo para fines académicos. Antes de una facturación real, deberán comprobarse los catálogos del SAT, el régimen y los requisitos de CFDI vigentes.</p>
            <div class="checkbox-linea">
                <input type="checkbox" id="terminos" name="terminos" value="1">
                <label for="terminos">Acepto los términos y condiciones de uso de la plataforma MecaGest. *</label>
            </div>
            <div class="btn-group between">
                <button type="button" class="btn-secondary" onclick="moverPaso(-1)">&laquo; Anterior</button>
                <div style="display:flex; gap:10px;"><input type="reset" class="btn-secondary" value="Limpiar"><input type="submit" class="btn-success" value="Enviar Solicitud"></div>
            </div>
        </fieldset>
    </form>
</main>
<script>window.REGISTRO = { passMin: <?= PASS_MIN ?>, userMin: <?= USER_MIN ?>, edadMinima: <?= EDAD_MINIMA ?>, cpMunicipios: <?= json_encode(MUNICIPIOS_CP, JSON_UNESCAPED_UNICODE) ?> };</script>
<script src="js/telefono.js"></script>
<script src="js/registro.js"></script>
</body>
</html>
