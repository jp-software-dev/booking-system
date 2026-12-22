<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\RecordatorioCita;

/**
 * Avisa por correo y push de las citas de las próximas 24 horas. Lo llama la
 * misma tarea programada que los recordatorios de tomas.
 */
final class RecordatoriosCitas
{
    /**
     * @return array{citas: int, correos: int, push: int}
     */
    public function enviarPendientes(): array
    {
        $recordatorios = new RecordatorioCita();
        $push = new NotificadorPush();
        $resumen = ['citas' => 0, 'correos' => 0, 'push' => 0];

        foreach ($recordatorios->pendientes() as $cita) {
            if (!$recordatorios->reservar($cita)) {
                continue;
            }
            $resumen['citas']++;

            if (EmailService::enviarRecordatorioCita($cita)) {
                $resumen['correos']++;
            }

            if (NotificadorPush::configurado()) {
                $envio = $push->enviarAPaciente((int) $cita['id_paciente'], [
                    'titulo'   => 'Recordatorio de tu cita',
                    'cuerpo'   => fecha_corta((string) $cita['fecha_cita']) . ' a las ' . hora_corta((string) $cita['hora_inicio']),
                    'url'      => 'historial.php',
                    'etiqueta' => 'cita-' . $cita['id_cita'],
                ]);
                $resumen['push'] += $envio['enviados'];
            }
        }

        return $resumen;
    }
}
