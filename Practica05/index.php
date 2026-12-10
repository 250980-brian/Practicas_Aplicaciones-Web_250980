<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mi primera página web en PHP - 250980</title>
</head>
<body>
<?php
// Declaración de variables de tipo string.
$nombre = 'Brian Isael Ramirez Cortes';
$carrera_estudia = 'T.S.U. en Desarrollo de Software Multiplataforma';

echo '<h1>¡Hola mundo desde PHP!</h1>';
echo '<h2>Estás usando la versión de PHP: ' . htmlspecialchars(phpversion(), ENT_QUOTES, 'UTF-8') . '</h2>';
echo '<hr>';
echo '<h3>Mi nombre es: ' . htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8')
    . ' y estudio: ' . htmlspecialchars($carrera_estudia, ENT_QUOTES, 'UTF-8') . '</h3>';

// Alcance global.
$x = 10;
$y = 5;
$z = '3';
echo '<h3>La suma de ' . $x . ' + ' . $y . ' es: ' . ($x + $y) . '</h3>';
echo '<h3>La suma de ' . $x . ' + ' . $y . ' + ' . $z . ' es: ' . ($x + $y + $z) . '</h3>';

// Alcance local: la variable $resultado existe dentro de la función.
function multiplicar($a, $b)
{
    $resultado = $a * $b;
    echo '<h4>La multiplicación de ' . $a . ' × ' . $b . ' es: ' . $resultado . '</h4>';
    return $resultado;
}

$ultimo_resultado = multiplicar(3, 3);
$ultimo_resultado = multiplicar($x, (int) $z);
$ultimo_resultado = multiplicar(1250, 325);
echo '<p>El resultado de la última multiplicación es: ' . $ultimo_resultado . '</p><hr>';

// Alcance estático: conserva su valor entre llamadas a la función.
function myTest()
{
    static $w = 0;
    echo '<p>Valor de $w: ' . $w . '</p>';
    $w++;
}

for ($i = 0; $i < 7; $i++) {
    myTest();
}

// var_dump() permite conocer el tipo de dato y su valor.
echo '<p>La variable <strong>nombre</strong> es de tipo: ';
var_dump($nombre);
echo '</p>';
echo '<p>La variable <strong>carrera_estudia</strong> es de tipo: ';
var_dump($carrera_estudia);
echo '</p>';

// Las fechas deben manejarse como cadenas/objetos DateTime, no restarse como números.
$fecha_nacimiento = new DateTime('2007-09-07');
$fecha_hoy = new DateTime();
$edad_actual = $fecha_hoy->diff($fecha_nacimiento)->y;

echo '<p>La variable <strong>fecha_nacimiento</strong> es de tipo: ';
var_dump($fecha_nacimiento->format('Y/m/d'));
echo '</p>';
echo '<p>La edad actual es: ' . $edad_actual . ' años.</p>';
?>
</body>
</html>
