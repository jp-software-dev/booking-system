<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Helpers\Cifrado;
use PDO;

/**
 * DERECHOS DEL PACIENTE SOBRE SUS DATOS
 *
 * Reúne todo lo que se guarda de una persona (acceso y portabilidad) y lo borra
 * cuando cierra su cuenta (cancelación). Las citas y recetas se conservan sin
 * texto clínico, para que el historial administrativo siga cuadrando.
 */
final class DatosPaciente
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    /**
     * Todo lo del paciente que no está ya en su perfil y sus citas.
     *
     * @return array{recetas: array<mixed>, tratamientos: array<mixed>, tomas: array<mixed>, dispositivos: array<mixed>, actividad: array<mixed>}
     */
    public function reunir(int $idPaciente): array
    {
        return [
            'recetas' => Cifrado::descifrarCampos($this->filas(
                'SELECT r.fecha_emision, r.diagnostico, r.indicaciones, d.nombre AS doctor_nombre, d.apellido_paterno AS doctor_apellido
                 FROM recetas r INNER JOIN doctores d ON d.id_doctor = r.id_doctor
                 WHERE r.id_paciente = ? ORDER BY r.fecha_emision DESC',
                [$idPaciente]
            ), 'diagnostico', 'indicaciones'),
            'tratamientos' => Cifrado::descifrarCampos($this->filas(
                "SELECT t.id_tratamiento, t.origen, t.medicamento, t.dosis, t.frecuencia_horas, t.duracion_dias,
                        t.fecha_inicio, t.fecha_fin, t.notas, t.estado,
                        (SELECT COUNT(*) FROM tomas tm WHERE tm.id_tratamiento = t.id_tratamiento AND tm.estado = 'Tomada') AS tomadas,
                        (SELECT COUNT(*) FROM tomas tm WHERE tm.id_tratamiento = t.id_tratamiento) AS total_tomas
                 FROM tratamientos t WHERE t.id_paciente = ? ORDER BY t.fecha_inicio DESC",
                [$idPaciente]
            ), 'notas'),
            'tomas' => $this->filas(
                'SELECT tm.id_tratamiento, tm.programada_en, tm.estado, tm.registrada_en
                 FROM tomas tm INNER JOIN tratamientos t ON t.id_tratamiento = tm.id_tratamiento
                 WHERE t.id_paciente = ? ORDER BY tm.programada_en',
                [$idPaciente]
            ),
            'dispositivos' => $this->filas(
                'SELECT agente, creada_en, ultimo_envio FROM suscripciones_push WHERE id_paciente = ? ORDER BY creada_en',
                [$idPaciente]
            ),
            'actividad' => $this->filas(
                "SELECT fecha, accion FROM bitacora WHERE rol = 'paciente' AND id_usuario = ? ORDER BY fecha DESC",
                [$idPaciente]
            ),
        ];
    }

    /**
     * @param list<mixed> $params
     * @return list<array<string, mixed>>
     */
    private function filas(string $sql, array $params): array
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

}
