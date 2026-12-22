<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use DateTimeImmutable;
use PDO;
use PDOException;

/**
 * Recordatorios de citas ya enviados. La clave incluye fecha y hora, así que una
 * cita reprogramada vuelve a tener su recordatorio.
 */
final class RecordatorioCita
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    /**
     * Citas activas que empiezan dentro de las próximas horas y no se han avisado.
     *
     * @return list<array<string, mixed>>
     */
    public function pendientes(int $horas = 24, int $limite = 10): array
    {
        $ahora = new DateTimeImmutable();
        $hasta = $ahora->modify("+{$horas} hours");

        $stmt = $this->db->prepare(
            "SELECT c.id_cita, c.id_paciente, c.fecha_cita, c.hora_inicio,
                    p.nombre AS paciente_nombre, p.email AS paciente_email, p.recibir_notificaciones,
                    d.nombre AS doctor_nombre, d.apellido_paterno AS doctor_apellido,
                    co.nombre AS consultorio_nombre
             FROM citas c
             INNER JOIN pacientes p ON p.id_paciente = c.id_paciente
             INNER JOIN doctores d ON d.id_doctor = c.id_doctor
             LEFT JOIN consultorios co ON co.id_consultorio = c.id_consultorio
             LEFT JOIN recordatorios_citas r ON r.id_cita = c.id_cita
                  AND r.fecha_cita = c.fecha_cita AND r.hora_inicio = c.hora_inicio
             WHERE r.id_cita IS NULL AND p.cuenta_eliminada = 0
               AND c.estado_cita IN ('Pendiente', 'Confirmada')
               AND (c.fecha_cita > ? OR (c.fecha_cita = ? AND c.hora_inicio > ?))
               AND (c.fecha_cita < ? OR (c.fecha_cita = ? AND c.hora_inicio <= ?))
             ORDER BY c.fecha_cita, c.hora_inicio
             LIMIT " . max(1, $limite)
        );
        $hoy = $ahora->format('Y-m-d');
        $fin = $hasta->format('Y-m-d');
        $stmt->execute([$hoy, $hoy, $ahora->format('H:i:s'), $fin, $fin, $hasta->format('H:i:s')]);

        return $stmt->fetchAll();
    }

    /**
     * Aparta el recordatorio antes de enviarlo. Devuelve false si otra ejecución ya lo tomó.
     *
     * @param array<string, mixed> $cita
     */
    public function reservar(array $cita): bool
    {
        try {
            $this->db->prepare(
                'INSERT INTO recordatorios_citas (id_cita, fecha_cita, hora_inicio, enviado_en) VALUES (?, ?, ?, ?)'
            )->execute([(int) $cita['id_cita'], $cita['fecha_cita'], $cita['hora_inicio'], date('Y-m-d H:i:s')]);
        } catch (PDOException $e) {
            // 23000 / 23505: ya existe.
            if (str_starts_with((string) $e->getCode(), '23')) {
                return false;
            }
            throw $e;
        }

        return true;
    }
}
