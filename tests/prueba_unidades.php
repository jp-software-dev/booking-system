<?php

/**
 * PRUEBAS UNITARIAS de las reglas que no necesitan base de datos.
 *
 * Uso: php tests/prueba_unidades.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use App\Helpers\AppointmentValidator;
use App\Helpers\ValidadorTratamiento;
use App\Helpers\ValidationHelper;
use App\Models\Tratamiento;

$fallas = 0;
$total = 0;
$comprobar = static function (string $nombre, bool $condicion) use (&$fallas, &$total): void {
    $total++;
    $fallas += $condicion ? 0 : 1;
    echo ($condicion ? 'OK    ' : 'FALLA ') . $nombre . "\n";
};

// === VALIDACIONES DE ENTRADA ===
$comprobar('fecha que existe', ValidationHelper::validateDate('2028-02-29'));
$comprobar('fecha que no existe', !ValidationHelper::validateDate('2027-02-29'));
$comprobar('hora válida e inválida', ValidationHelper::validateTime('09:30') && !ValidationHelper::validateTime('25:00'));
$comprobar('correo con +', ValidationHelper::validateEmail('nombre+etiqueta@example.com'));
$comprobar('correo sin dominio', !ValidationHelper::validateEmail('nombre@'));
$comprobar('teléfono de 10 dígitos', ValidationHelper::validatePhone('5500000000') && !ValidationHelper::validatePhone('55-0000-000'));
$comprobar('la longitud se cuenta en letras, no en bytes', !ValidationHelper::excedeLongitud('ááá', 3));

// === CITAS ===
$comprobar('motivo vacío usa el texto por defecto', AppointmentValidator::normalizarMotivo('  ') === AppointmentValidator::MOTIVO_POR_DEFECTO);
$comprobar('motivo demasiado largo', AppointmentValidator::validarMotivo(str_repeat('a', AppointmentValidator::MAX_MOTIVO + 1)) !== null);

// === TRATAMIENTOS ===
$inicio = new DateTimeImmutable('2030-01-01 08:00');
$tomas = Tratamiento::calcularTomas($inicio, 12, 2);
$comprobar('cada 12 horas por 2 días son 4 tomas', count($tomas) === 4 && $tomas[3] === '2030-01-02 20:00:00');
$comprobar('momentos del día', Tratamiento::momentoDelDia('2030-01-01 05:00:00') === 'manana'
    && Tratamiento::momentoDelDia('2030-01-01 12:00:00') === 'tarde'
    && Tratamiento::momentoDelDia('2030-01-01 04:59:00') === 'noche');
[$datos, $error] = ValidadorTratamiento::validar([]);
$comprobar('medicamento sin datos se rechaza', $datos === null && $error !== null);

// === FORMATO Y ESCAPE ===
$comprobar('e() escapa HTML y comillas', e('<a b="c">\'') === '&lt;a b=&quot;c&quot;&gt;&#039;');
$comprobar('edad sin fecha', edad(null) === null && edad('') === null);
$comprobar('edad cumplida', edad((new DateTimeImmutable('-30 years -1 day'))->format('Y-m-d')) === 30);

echo "\nTOTAL: {$total} pruebas, {$fallas} fallas\n";
exit($fallas === 0 ? 0 : 1);
