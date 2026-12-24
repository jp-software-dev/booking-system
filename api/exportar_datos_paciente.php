<?php

/**
 * ENDPOINT: EXPORTACIÓN DE DATOS PERSONALES (DERECHO ARCO DE ACCESO)
 *
 * El paciente descarga sus datos personales y su historial completo de citas,
 * incluidas las que ocultó de su vista: el derecho de acceso cubre todo lo que
 * el sistema conserva sobre él.
 *
 * Método:    GET (enlace de descarga, sin efectos secundarios, por eso no usa CSRF)
 * Acceso:    paciente autenticado
 * Respuesta: archivo PDF como descarga
 */

require_once __DIR__ . '/../config/config.php';

use App\Http\Api;
use App\Services\DatosPaciente;
use App\Http\Sesion;
use App\Models\Cita;
use App\Models\Paciente;
use App\Services\PdfService;

if (!Sesion::tieneRol(Sesion::ROL_PACIENTE)) {
    http_response_code(403);
    exit('Acceso denegado.');
}

// Generar el documento es costoso.
Api::limitar('pdf', (int) Sesion::usuarioId(), 10, 300);

$idPaciente = (int) Sesion::usuarioId();
$paciente = (new Paciente())->obtenerPorId($idPaciente);

if ($paciente === null) {
    http_response_code(404);
    exit('Cuenta no encontrada.');
}

$citas = (new Cita())->listarPorPaciente($idPaciente, true);

$otros = (new DatosPaciente())->reunir($idPaciente);

$html = PdfService::renderizarVista('datos_paciente', $otros + [
    'paciente'     => $paciente,
    'citas'        => $citas,
    'fechaReporte' => date('d/m/Y H:i'),
]);

PdfService::descargar($html, 'Mis_Datos_MediAgenda.pdf');
