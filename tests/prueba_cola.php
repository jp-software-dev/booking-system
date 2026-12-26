<?php

/**
 * PRUEBAS DE LA COLA DE TRABAJOS Y DE LOS AVISOS DUPLICADOS
 *
 * Uso (con datos de demostración recién generados):
 *     MAIL_QUEUE=true MAIL_DRIVER=log php tests/prueba_cola.php
 *
 * ¡Crea y borra registros! Nunca la ejecutes contra una base real.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

use App\Core\Database;
use App\Helpers\Mailer;
use App\Models\Trabajo;
use App\Models\Tratamiento;
use App\Services\ColaTrabajos;

if (PHP_SAPI !== 'cli' || \App\Demo\ModoDemo::activo() === false || !Mailer::enCola()) {
    exit("Solo se ejecuta desde la consola, con DEMO_MODE=true y MAIL_QUEUE=true.\n");
}

$db = Database::getInstance();
$fallas = 0;
$total = 0;

$comprobar = static function (string $nombre, bool $condicion, mixed $detalle = null) use (&$fallas, &$total): void {
    $total++;
    $fallas += $condicion ? 0 : 1;
    echo ($condicion ? 'OK    ' : 'FALLA ') . $nombre . ($condicion ? '' : '  -> ' . json_encode($detalle)) . "\n";
};
$pendientes = static fn (): int => (int) $db->query('SELECT COUNT(*) FROM trabajos')->fetchColumn();

$db->exec('DELETE FROM trabajos');
$cola = new Trabajo();

// === ENVÍO ===
$comprobar('el correo se encola', Mailer::enviarCorreo('cola@example.com', 'Prueba', 'Hola') && $pendientes() === 1, $pendientes());
$resumen = (new ColaTrabajos())->procesar();
$comprobar('la tarea lo envía y lo borra', $resumen['enviados'] === 1 && $pendientes() === 0, $resumen);

// === UN TRABAJO, UN SOLO PROCESO ===
$cola->encolar('correo', ['para' => 'cola@example.com', 'asunto' => 'Uno', 'mensaje' => 'x']);
$primero = $cola->reservar();
$comprobar('un trabajo reservado no se entrega dos veces', $primero !== null && $cola->reservar() === null);
$db->exec('DELETE FROM trabajos');

// === REINTENTOS Y FALLO DEFINITIVO ===
$cola->encolar('desconocido', ['secreto' => 'enlace']);
for ($i = 0; $i < 5; $i++) {
    // Se adelanta el reintento para no esperar los minutos reales.
    $db->prepare('UPDATE trabajos SET disponible_en = ?')->execute(['2020-01-01 00:00:00']);
    (new ColaTrabajos())->procesar();
}
$fila = $db->query('SELECT intentos, datos, fallido_en FROM trabajos')->fetch();
$comprobar('tras 5 intentos queda como fallido', (int) $fila['intentos'] === 5 && $fila['fallido_en'] !== null, $fila);
$comprobar('un trabajo fallido no conserva sus datos', $fila['datos'] === null, $fila);
$comprobar('un trabajo fallido no se vuelve a tomar', $cola->reservar() === null);
$db->exec('DELETE FROM trabajos');

// === AVISO DE UNA TOMA ===
$idToma = (int) $db->query('SELECT MIN(id_toma) FROM tomas WHERE notificada_en IS NULL')->fetchColumn();
$tratamientos = new Tratamiento();
$comprobar('el aviso de una toma se aparta una sola vez', $tratamientos->reservarAviso($idToma) && !$tratamientos->reservarAviso($idToma), $idToma);

echo "\nTOTAL: {$total} pruebas, {$fallas} fallas\n";
exit($fallas === 0 ? 0 : 1);
