<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\Mailer;
use App\Models\Trabajo;
use Throwable;

/**
 * Ejecuta los trabajos en cola. Lo llama la tarea programada que también envía
 * los recordatorios (api/enviar_recordatorios.php o el script de consola).
 */
final class ColaTrabajos
{
    /**
     * @param int $segundos Tiempo máximo: no se empieza un trabajo pasado este plazo.
     * @return array{enviados: int, fallidos: int}
     */
    public function procesar(int $segundos = 10): array
    {
        $cola = new Trabajo();
        $fin = time() + $segundos;
        $resumen = ['enviados' => 0, 'fallidos' => 0];

        while (time() < $fin && ($trabajo = $cola->reservar()) !== null) {
            try {
                $hecho = $this->ejecutar($trabajo['tipo'], $trabajo['datos']);
                $error = 'No se pudo completar';
            } catch (Throwable $e) {
                $hecho = false;
                $error = $e->getMessage();
            }

            if ($hecho) {
                $cola->completar($trabajo['id_trabajo']);
                $resumen['enviados']++;
            } else {
                $cola->fallar($trabajo['id_trabajo'], $trabajo['intentos'], $error);
                $resumen['fallidos']++;
            }
        }

        return $resumen;
    }

    /**
     * @param array<string, mixed> $datos
     */
    private function ejecutar(string $tipo, array $datos): bool
    {
        return match ($tipo) {
            'correo' => Mailer::enviarAhora(
                (string) ($datos['para'] ?? ''),
                (string) ($datos['asunto'] ?? ''),
                (string) ($datos['mensaje'] ?? ''),
                (bool) ($datos['html'] ?? false)
            ),
            default => false,
        };
    }
}
