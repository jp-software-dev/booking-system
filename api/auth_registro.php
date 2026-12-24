<?php

/**
 * ENDPOINT: REGISTRO DE PACIENTES
 *
 * Crea la cuenta de un paciente mayor de edad e inicia su sesión.
 *
 * Método:    POST (multipart/form-data, enviado con FormData desde registro.php)
 * Acceso:    público, con token CSRF
 * Entrada:   nombre, apellido_paterno, apellido_materno, email, telefono,
 *            fecha_nacimiento, genero, password, confirm_password,
 *            sitio_web (honeypot, debe venir vacío)
 * Respuesta: { status, message, redirect }
 *
 * Si el correo ya tiene cuenta, la respuesta es un mensaje genérico. Como un
 * registro correcto sí se distingue de uno rechazado, el límite por IP cuenta
 * todos los intentos para impedir consultar correos en masa.
 */

require_once __DIR__ . '/../config/config.php';

use App\Models\VerificacionCorreo;
use App\Services\EmailService;
use App\Helpers\PoliticaContrasena;
use App\Core\Database;
use App\Helpers\Bitacora;
use App\Helpers\RateLimiter;
use App\Helpers\ValidationHelper;
use App\Http\Api;
use App\Http\Sesion;
use App\Models\Paciente;

/** Edad mínima para registrarse. */
const EDAD_MINIMA = 18;

/** Respuesta cuando no se puede crear la cuenta (no dice si el correo existe). */
const MENSAJE_SIN_REGISTRO = 'No fue posible crear la cuenta con esos datos. Si ya tienes una, inicia sesión o recupera tu contraseña.';

Api::iniciar('POST');

// === HONEYPOT ===
if (!empty($_POST['sitio_web'])) {
    error_log('Honeypot activado en registro desde la IP ' . RateLimiter::ipCliente());
    Api::error('No fue posible procesar el registro.');
}

Api::exigirCsrf($_POST);

// === LECTURA DE CAMPOS ===
// Un campo enviado como lista (nombre[]=...) se trata como vacío.
$texto = static fn (string $nombre): string => is_string($_POST[$nombre] ?? null) ? $_POST[$nombre] : '';
$campo = static fn (string $nombre): string => trim($texto($nombre));

$nombre          = $campo('nombre');
$apellidoPaterno = $campo('apellido_paterno');
$apellidoMaterno = $campo('apellido_materno');
$email           = $campo('email');
$telefono        = $campo('telefono');
$fechaNacimiento = $campo('fecha_nacimiento');
$genero          = $campo('genero');
$password        = $texto('password');
$confirmacion    = $texto('confirm_password');

// === CAMPOS OBLIGATORIOS ===
$faltantes = array_keys(array_filter([
    'nombre'                => $nombre,
    'apellido paterno'      => $apellidoPaterno,
    'correo'                => $email,
    'teléfono'              => $telefono,
    'fecha de nacimiento'   => $fechaNacimiento,
    'género'                => $genero,
    'contraseña'            => $password,
    'confirmar contraseña'  => $confirmacion,
], static fn (string $valor): bool => $valor === ''));

if ($faltantes !== []) {
    Api::error('Faltan campos obligatorios: ' . implode(', ', $faltantes));
}

// === FORMATO Y LONGITUD ===
foreach ([$nombre, $apellidoPaterno, $apellidoMaterno] as $texto) {
    if (ValidationHelper::excedeLongitud($texto, Paciente::MAX_NOMBRE)) {
        Api::error('Nombre y apellidos pueden tener como máximo ' . Paciente::MAX_NOMBRE . ' caracteres');
    }
}

if (!ValidationHelper::validateEmail($email)) {
    Api::error('El correo electrónico no es válido');
}

if (!ValidationHelper::validatePhone($telefono)) {
    Api::error('El teléfono debe tener exactamente 10 dígitos');
}

if (!in_array($genero, Paciente::GENEROS, true)) {
    Api::error('Selecciona un género válido');
}

if ($password !== $confirmacion) {
    Api::error('Las contraseñas no coinciden');
}

if (strlen($password) < 8 || strlen($password) > 200) {
    Api::error('La contraseña debe tener entre 8 y 200 caracteres');
}

if (PoliticaContrasena::filtrada($password)) {
    Api::error(PoliticaContrasena::MENSAJE_FILTRADA);
}

// === FECHA DE NACIMIENTO Y MAYORÍA DE EDAD ===
if (!ValidationHelper::validateDate($fechaNacimiento)) {
    Api::error('Fecha de nacimiento inválida');
}

$edad = (new DateTimeImmutable($fechaNacimiento))->diff(new DateTimeImmutable('today'));
if ($edad->invert === 1 || $edad->y > 120) {
    Api::error('Fecha de nacimiento inválida');
}
if ($edad->y < EDAD_MINIMA) {
    Api::error('Debes ser mayor de ' . EDAD_MINIMA . ' años para registrarte');
}

// === LÍMITE DE INTENTOS DE REGISTRO POR IP (3 por hora) ===
// Se cuenta aquí, con los datos ya válidos: un error de captura no gasta intentos.
if (!RateLimiter::consumir(RateLimiter::claveParaIp('registro'), 3, 3600)) {
    Api::error('Límite de registros alcanzado. Intenta más tarde.', 429);
}

// === REGISTRO ===
$pacientes = new Paciente();

// El hash se calcula antes de revisar si el correo existe: password_hash() es la
// operación más lenta, y hacerla siempre iguala el tiempo de respuesta de ambos casos.
$hash = password_hash($password, PASSWORD_DEFAULT);

if ($pacientes->existeEmail($email)) {
    Api::error(MENSAJE_SIN_REGISTRO);
}

try {
    $idPaciente = $pacientes->registrar([
        'nombre'           => $nombre,
        'apellido_paterno' => $apellidoPaterno,
        'apellido_materno' => $apellidoMaterno !== '' ? $apellidoMaterno : null,
        'fecha_nacimiento' => $fechaNacimiento,
        'genero'           => $genero,
        'telefono'         => $telefono,
        'email'            => $email,
    ], $hash);
} catch (PDOException $e) {
    // Dos registros simultáneos con el mismo correo: el índice único rechaza el segundo.
    if (Database::esLlaveDuplicada($e)) {
        Api::error(MENSAJE_SIN_REGISTRO);
    }
    throw $e;
}

// Con la verificación activa no se abre sesión hasta confirmar el correo.
if (VerificacionCorreo::exigida()) {
    $token = (new VerificacionCorreo())->crear($idPaciente);
    EmailService::enviarVerificacionCorreo($email, BASE_URL . 'public/verificar_correo.php?token=' . $token);
    Bitacora::registrarComo($idPaciente, Sesion::ROL_PACIENTE, 'registro_paciente', 'paciente', $idPaciente);
    Api::exito('Te enviamos un enlace para confirmar tu correo.', ['pendiente' => true]);
}

Sesion::autenticar($idPaciente, $nombre, Sesion::ROL_PACIENTE);
Bitacora::registrar('registro_paciente', 'paciente', $idPaciente);

Api::exito('Registro exitoso', ['redirect' => 'agenda.php']);
