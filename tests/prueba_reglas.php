<?php

/**
 * PRUEBAS DE REGLAS DE CITAS
 *
 * Comprueba contra la base reglas que no se pueden provocar desde las páginas:
 * una cita que ya pasó, un médico inactivo y varias reservas simultáneas.
 *
 * Uso (con datos de demostración recién generados y MAIL_DRIVER=log):
 *     php tests/prueba_reglas.php
 *
 * ¡Crea y modifica registros! Nunca la ejecutes contra una base real.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

use App\Controllers\AppointmentController;
use App\Core\Database;
use App\Http\Sesion;

if (PHP_SAPI !== 'cli' || \App\Demo\ModoDemo::activo() === false) {
    exit("Solo se ejecuta desde la consola y con DEMO_MODE=true.\n");
}

// === PROCESO HIJO: una reserva que arranca a la hora indicada ===
if (($argv[1] ?? '') === 'agendar') {
    [, , $inicio, $idPaciente, $idDoctor, $fecha, $hora] = $argv;
    Database::getInstance();
    while (microtime(true) < (float) $inicio) {
        usleep(1000);
    }
    $resultado = (new AppointmentController())->create(
        ['id_doctor' => $idDoctor, 'fecha_cita' => $fecha, 'hora_inicio' => $hora, 'motivo' => 'Simultánea'],
        (int) $idPaciente,
        Sesion::ROL_PACIENTE
    );
    echo $resultado['codigo'];
    exit;
}

$db = Database::getInstance();
$fallas = 0;
$total = 0;

$comprobar = static function (string $nombre, bool $condicion, mixed $detalle = null) use (&$fallas, &$total): void {
    $total++;
    $fallas += $condicion ? 0 : 1;
    echo ($condicion ? 'OK    ' : 'FALLA ') . $nombre . ($condicion ? '' : '  -> ' . json_encode($detalle)) . "\n";
};

$valor = static function (string $sql, array $params = []) use ($db): mixed {
    $stmt = $db->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchColumn();
};

/** Próximo lunes dentro de al menos las semanas indicadas. */
$lunes = static fn (int $semanas): string => (new DateTimeImmutable('next monday'))->modify("+{$semanas} weeks")->format('Y-m-d');

$idDoctor = (int) $valor("SELECT id_doctor FROM doctores WHERE estado = 'Activo' AND id_consultorio IS NOT NULL ORDER BY id_doctor LIMIT 1");
$idConsultorio = (int) $valor('SELECT id_consultorio FROM doctores WHERE id_doctor = ?', [$idDoctor]);

// Paciente propio de la prueba, sin citas.
$idPaciente = Database::insertar(
    $db,
    'INSERT INTO pacientes (nombre, apellido_paterno, fecha_nacimiento, genero, email) VALUES (?, ?, ?, ?, ?)',
    ['Prueba', 'Reglas', '1990-01-01', 'Otro', 'reglas' . bin2hex(random_bytes(4)) . '@example.com'],
    'id_paciente'
);

$crearCita = static fn (string $fecha, string $hora): int => Database::insertar(
    $db,
    "INSERT INTO citas (id_paciente, id_doctor, id_consultorio, fecha_cita, hora_inicio, motivo_consulta, estado_cita)
     VALUES (?, ?, ?, ?, ?, 'Prueba', 'Pendiente')",
    [$idPaciente, $idDoctor, $idConsultorio, $fecha, $hora],
    'id_cita'
);

$citas = new AppointmentController();

// === CITA QUE YA PASÓ ===
$idPasada = $crearCita('2020-01-06', '06:00');
$r = $citas->reschedule($idPasada, ['fecha_cita' => $lunes(8), 'hora_inicio' => '07:00'], $idPaciente, Sesion::ROL_PACIENTE);
$comprobar('el paciente no reprograma una cita que ya pasó', $r['codigo'] === 409, $r);

// === MÉDICO INACTIVO ===
$idFutura = $crearCita($lunes(9), '07:00');
$db->prepare("UPDATE doctores SET estado = 'Inactivo' WHERE id_doctor = ?")->execute([$idDoctor]);
$r = $citas->reschedule($idFutura, ['fecha_cita' => $lunes(9), 'hora_inicio' => '07:30'], $idPaciente, Sesion::ROL_PACIENTE);
$db->prepare("UPDATE doctores SET estado = 'Activo' WHERE id_doctor = ?")->execute([$idDoctor]);
$comprobar('no se reprograma con un médico inactivo', $r['codigo'] === 409, $r);
$db->prepare('DELETE FROM citas WHERE id_paciente = ?')->execute([$idPaciente]);

// === MÁXIMO DE CITAS CON RESERVAS SIMULTÁNEAS ===
// El paciente tiene una plaza libre y pide varias a la vez: solo puede entrar una.
for ($ronda = 0; $ronda < 3; $ronda++) {
    for ($i = 0; $i < MAX_CITAS_ACTIVAS - 1; $i++) {
        $crearCita($lunes(10 + $ronda), sprintf('%02d:00', 7 + $i));
    }

    $inicio = (string) (microtime(true) + 2);
    $procesos = [];
    foreach (['15:00', '15:30', '16:00', '16:30', '17:00', '17:30'] as $hora) {
        $orden = array_merge(
            [PHP_BINARY],
            // Los avisos y correos del hijo van al mismo log que los del padre.
            ini_get('error_log') ? ['-d', 'error_log=' . ini_get('error_log')] : [],
            // Las extensiones cargadas con -d no pasan solas al proceso hijo.
            PHP_OS_FAMILY === 'Windows' && Database::driver() === Database::PGSQL ? ['-d', 'extension=pdo_pgsql'] : [],
            [__FILE__, 'agendar', $inicio, (string) $idPaciente, (string) $idDoctor, $lunes(13 + $ronda), $hora]
        );
        $proceso = proc_open($orden, [1 => ['pipe', 'w']], $tubos);
        $procesos[] = [$proceso, $tubos[1]];
    }

    $codigos = [];
    foreach ($procesos as [$proceso, $salida]) {
        $codigos[] = (int) stream_get_contents($salida);
        fclose($salida);
        proc_close($proceso);
    }

    $activas = (int) $valor("SELECT COUNT(*) FROM citas WHERE id_paciente = ? AND estado_cita = 'Pendiente'", [$idPaciente]);
    $comprobar("ronda {$ronda}: reservas simultáneas no superan el máximo", $activas === MAX_CITAS_ACTIVAS, $codigos);
    $db->prepare('DELETE FROM citas WHERE id_paciente = ?')->execute([$idPaciente]);
}

$db->prepare('DELETE FROM pacientes WHERE id_paciente = ?')->execute([$idPaciente]);

echo "\nTOTAL: {$total} pruebas, {$fallas} fallas\n";
exit($fallas === 0 ? 0 : 1);
