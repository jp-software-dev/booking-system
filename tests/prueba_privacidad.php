<?php

/**
 * PRUEBAS DE PRIVACIDAD: cifrado, exportación, baja de cuenta y conservación
 *
 * Uso (con datos de demostración recién generados):
 *     DATA_ENCRYPTION_KEY=<32 bytes en base64> php tests/prueba_privacidad.php
 *
 * ¡Crea y borra registros! Nunca la ejecutes contra una base real.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

use App\Core\Database;
use App\Core\Env;
use App\Helpers\Paginacion;
use App\Models\Cita;
use App\Helpers\FiltroCitas;
use App\Models\Paciente;
use App\Models\Receta;
use App\Models\Tratamiento;
use App\Services\DatosPaciente;
use App\Services\Retencion;

if (PHP_SAPI !== 'cli' || \App\Demo\ModoDemo::activo() === false || (string) Env::get('DATA_ENCRYPTION_KEY', '') === '') {
    exit("Solo se ejecuta desde la consola, con DEMO_MODE=true y DATA_ENCRYPTION_KEY.\n");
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

$pacientes = new Paciente($db);
$email = 'privacidad.' . bin2hex(random_bytes(4)) . '@example.com';
$id = $pacientes->registrar([
    'nombre' => 'Prueba', 'apellido_paterno' => 'Privacidad', 'apellido_materno' => null,
    'fecha_nacimiento' => '1990-05-05', 'genero' => 'Femenino', 'telefono' => '5500000000', 'email' => $email,
], password_hash('Una-clave-nueva-8471', PASSWORD_DEFAULT));
$doctor = $db->query("SELECT id_doctor, id_consultorio FROM doctores WHERE estado = 'Activo' AND id_consultorio IS NOT NULL")->fetch();

// === CIFRADO ===
$citas = new Cita($db);
$idCita = $citas->agendar($id, (int) $doctor['id_doctor'], (int) $doctor['id_consultorio'], '2031-03-03', '10:00:00', 'Dolor de cabeza');
$guardado = (string) $valor('SELECT motivo_consulta FROM citas WHERE id_cita = ?', [$idCita]);
$comprobar('el motivo se guarda cifrado', str_starts_with($guardado, 'enc:v1:') && !str_contains($guardado, 'cabeza'), $guardado);
$comprobar('el motivo se lee en claro', $citas->listarPorPaciente($id, true)[0]['motivo_consulta'] === 'Dolor de cabeza');

$pagina = new Paginacion(1, []);
$comprobar('la lista paginada del paciente lo lee en claro',
    $citas->listarPorPaciente($id, true, Cita::ESTADOS, $pagina)[0]['motivo_consulta'] === 'Dolor de cabeza');
$filtro = FiltroCitas::desdeConsulta(['paciente' => 'Privacidad']);
foreach (['el panel paginado' => $pagina, 'el panel sin paginar' => null] as $nombre => $conPagina) {
    $filas = array_column($citas->listarConFiltro($filtro, $conPagina), 'motivo_consulta', 'id_cita');
    $comprobar("{$nombre} lo lee en claro", ($filas[$idCita] ?? null) === 'Dolor de cabeza', $filas[$idCita] ?? null);
}

$db->prepare('UPDATE citas SET motivo_consulta = ? WHERE id_cita = ?')->execute(['Texto anterior', $idCita]);
$comprobar('lo escrito sin cifrar se sigue leyendo', $citas->listarPorPaciente($id, true)[0]['motivo_consulta'] === 'Texto anterior');

$diagnostico = str_repeat('á', 255);
$idReceta = (new Receta($db))->crear($id, (int) $doctor['id_doctor'], $idCita, $diagnostico, 'Reposo');
$comprobar('un diagnóstico de 255 letras cabe cifrado', (new Receta($db))->obtenerDetalle($idReceta)['diagnostico'] === $diagnostico);

foreach (['las recetas paginadas' => new Paginacion(1, []), 'las recetas sin paginar' => null] as $nombre => $conPagina) {
    $filas = array_column((new Receta($db))->listarPorDoctor((int) $doctor['id_doctor'], ['paciente' => 'Privacidad'], $conPagina), 'diagnostico', 'id_receta');
    $comprobar("{$nombre} del médico se leen en claro", ($filas[$idReceta] ?? null) === $diagnostico);
}

(new Tratamiento($db))->crear([
    'id_paciente' => $id, 'id_receta' => $idReceta, 'origen' => 'doctor', 'medicamento' => 'Ejemplol', 'dosis' => '1 tableta',
    'frecuencia_horas' => 12, 'duracion_dias' => 2, 'fecha_inicio' => new DateTimeImmutable('2031-03-04 08:00'), 'notas' => 'Con comida',
]);

// === EXPORTACIÓN ===
$datos = (new DatosPaciente($db))->reunir($id);
$comprobar('la exportación trae la receta en claro', $datos['recetas'][0]['indicaciones'] === 'Reposo', $datos['recetas']);
$comprobar('la exportación trae el tratamiento y sus tomas', $datos['tratamientos'][0]['notas'] === 'Con comida' && count($datos['tomas']) === 4, count($datos['tomas']));

// === BAJA DE CUENTA ===
$db->prepare('INSERT INTO suscripciones_push (id_paciente, endpoint, endpoint_hash, clave_p256dh, clave_auth, creada_en) VALUES (?, ?, ?, ?, ?, ?)')
    ->execute([$id, 'https://push.example.com/x', hash('sha256', $email), 'a', 'b', date('Y-m-d H:i:s')]);
$db->prepare("INSERT INTO bitacora (id_usuario, rol, accion, entidad, id_entidad, detalle, fecha) VALUES (?, 'paciente', 'crear_recordatorio', 'tratamiento', 1, 'Ejemplol', ?)")
    ->execute([$id, date('Y-m-d H:i:s')]);

$db->beginTransaction();
(new DatosPaciente($db))->borrar($id);
$pacientes->anonimizar($id);
$db->commit();

$fila = $db->query("SELECT fecha_nacimiento, genero, telefono FROM pacientes WHERE id_paciente = {$id}")->fetch();
$comprobar('se borran nacimiento, género y teléfono', $fila['fecha_nacimiento'] === '1900-01-01' && $fila['genero'] === 'Otro' && $fila['telefono'] === null, $fila);
$comprobar('una cuenta borrada no muestra edad', edad($fila['fecha_nacimiento']) === null);
$comprobar('se borran motivo y diagnóstico',
    $valor('SELECT motivo_consulta FROM citas WHERE id_cita = ?', [$idCita]) === DatosPaciente::TEXTO_BORRADO
    && $valor('SELECT diagnostico FROM recetas WHERE id_receta = ?', [$idReceta]) === DatosPaciente::TEXTO_BORRADO);
$comprobar('se borran tratamientos y avisos',
    (int) $valor('SELECT COUNT(*) FROM tratamientos WHERE id_paciente = ?', [$id]) === 0
    && (int) $valor('SELECT COUNT(*) FROM suscripciones_push WHERE id_paciente = ?', [$id]) === 0);
$comprobar('la bitácora queda sin detalles del paciente',
    (int) $valor("SELECT COUNT(*) FROM bitacora WHERE rol = 'paciente' AND id_usuario = ? AND detalle IS NOT NULL", [$id]) === 0);

// === CONSERVACIÓN ===
$db->prepare('INSERT INTO password_resets (email, token, expira) VALUES (?, ?, ?)')->execute([$email, 'viejo', '2020-01-01 00:00:00']);
$antes = (int) $valor('SELECT COUNT(*) FROM bitacora');
(new Retencion())->depurar($db);
$comprobar('se borran los enlaces vencidos', (int) $valor('SELECT COUNT(*) FROM password_resets WHERE email = ?', [$email]) === 0);
$comprobar('sin configurarlo, la bitácora no se recorta', (int) $valor('SELECT COUNT(*) FROM bitacora') === $antes);

echo "\nTOTAL: {$total} pruebas, {$fallas} fallas\n";
exit($fallas === 0 ? 0 : 1);
