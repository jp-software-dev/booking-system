<?php

/**
 * ENDPOINT: ACTIVAR O DESACTIVAR LA VERIFICACIÓN EN DOS PASOS
 *
 * Método:    POST (JSON)
 * Acceso:    administrador o médico, con token CSRF
 * Entrada:   { accion: "activar", codigo } o { accion: "desactivar", password }
 * Respuesta: { status, message, codigos? }  (codigos de respaldo al activar)
 */

require_once __DIR__ . '/../config/config.php';

use App\Core\Database;
use App\Helpers\Bitacora;
use App\Helpers\RateLimiter;
use App\Http\Api;
use App\Http\Sesion;
use App\Models\DosPasos;

Api::iniciar('POST');
$idUsuario = Api::exigirSesion(Sesion::ROL_ADMIN, Sesion::ROL_DOCTOR);
$entrada = Api::leerJson();
Api::exigirCsrf($entrada);

if (!DosPasos::disponible()) {
    Api::error('La verificación en dos pasos no está disponible', 404);
}

$dosPasos = new DosPasos();

if (($entrada['accion'] ?? '') === 'activar') {
    $secreto = (string) ($_SESSION['totp_pendiente'] ?? '');
    $codigos = $secreto !== '' && !$dosPasos->activo($idUsuario)
        ? $dosPasos->activar($idUsuario, $secreto, (string) ($entrada['codigo'] ?? ''))
        : null;

    if ($codigos === null) {
        Api::error('El código no es válido. Revisa la hora de tu teléfono y vuelve a intentar.');
    }

    unset($_SESSION['totp_pendiente']);
    Bitacora::registrar('activar_dos_pasos', 'usuario', $idUsuario);
    Api::exito('Verificación en dos pasos activada. Guarda estos códigos: no se vuelven a mostrar.', ['codigos' => $codigos]);
}

if (($entrada['accion'] ?? '') === 'desactivar') {
    $stmt = Database::getInstance()->prepare('SELECT password_hash FROM usuarios WHERE id_usuario = ?');
    $stmt->execute([$idUsuario]);

    if (!RateLimiter::consumir('dos_pasos_' . $idUsuario, 5, 900)) {
        Api::error('Demasiados intentos. Espera unos minutos.', 429);
    }
    if (!password_verify((string) ($entrada['password'] ?? ''), (string) $stmt->fetchColumn())) {
        Api::error('La contraseña es incorrecta');
    }

    $dosPasos->desactivar($idUsuario);
    Bitacora::registrar('desactivar_dos_pasos', 'usuario', $idUsuario);
    Api::exito('Verificación en dos pasos desactivada');
}

Api::error('Acción no válida');
