<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * COLA DE TRABAJOS EN SEGUNDO PLANO (tabla `trabajos`)
 *
 * Cada trabajo se reserva con un UPDATE condicionado, que funciona igual en
 * MariaDB 10.4 (sin SKIP LOCKED) y en PostgreSQL con el pooler de transacciones:
 * si dos ejecuciones ven el mismo trabajo, solo una logra reservarlo.
 *
 * Un trabajo que falla se reintenta cada vez más tarde. Al agotar los intentos
 * queda marcado como fallido y se borran sus datos, que pueden llevar enlaces
 * de un solo uso o datos personales.
 */
final class Trabajo
{
    /** Minutos de espera antes de cada reintento. Agotados, el trabajo falla. */
    private const REINTENTOS = [1, 5, 15, 60];

    /** Minutos que dura una reserva; si el proceso muere, el trabajo vuelve a la cola. */
    private const MINUTOS_RESERVA = 5;

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    /**
     * @param array<string, mixed> $datos Lo que necesita el trabajo para ejecutarse.
     */
    public function encolar(string $tipo, array $datos): void
    {
        $ahora = date('Y-m-d H:i:s');
        $this->db->prepare('INSERT INTO trabajos (tipo, datos, disponible_en, creado_en) VALUES (?, ?, ?, ?)')
            ->execute([$tipo, json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $ahora, $ahora]);
    }

    /**
     * Reserva el trabajo pendiente más antiguo, o null si no hay ninguno.
     *
     * @return array{id_trabajo: int, tipo: string, datos: array<string, mixed>, intentos: int}|null
     */
    public function reservar(): ?array
    {
        $ahora = date('Y-m-d H:i:s');
        $libre = 'fallido_en IS NULL AND disponible_en <= ? AND (reservado_hasta IS NULL OR reservado_hasta < ?)';

        $stmt = $this->db->prepare("SELECT id_trabajo FROM trabajos WHERE {$libre} ORDER BY disponible_en, id_trabajo LIMIT 10");
        $stmt->execute([$ahora, $ahora]);

        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $reserva = bin2hex(random_bytes(16));
            $tomar = $this->db->prepare("UPDATE trabajos SET reserva = ?, reservado_hasta = ? WHERE id_trabajo = ? AND {$libre}");
            $tomar->execute([$reserva, date('Y-m-d H:i:s', time() + self::MINUTOS_RESERVA * 60), (int) $id, $ahora, $ahora]);

            if ($tomar->rowCount() !== 1) {
                continue;
            }

            $fila = $this->db->prepare('SELECT id_trabajo, tipo, datos, intentos FROM trabajos WHERE id_trabajo = ?');
            $fila->execute([(int) $id]);
            $trabajo = $fila->fetch();

            return [
                'id_trabajo' => (int) $trabajo['id_trabajo'],
                'tipo'       => (string) $trabajo['tipo'],
                'datos'      => (array) json_decode((string) $trabajo['datos'], true),
                'intentos'   => (int) $trabajo['intentos'],
            ];
        }

        return null;
    }

    public function completar(int $idTrabajo): void
    {
        $this->db->prepare('DELETE FROM trabajos WHERE id_trabajo = ?')->execute([$idTrabajo]);
    }

    /**
     * Programa el siguiente reintento o marca el trabajo como fallido.
     *
     * @param int $intentosPrevios Intentos que ya habían fallado.
     */
    public function fallar(int $idTrabajo, int $intentosPrevios, string $error): void
    {
        $intentos = $intentosPrevios + 1;
        $espera = self::REINTENTOS[$intentosPrevios] ?? null;
        $sql = 'UPDATE trabajos SET intentos = ?, error = ?, reserva = NULL, reservado_hasta = NULL, ';
        $sql .= $espera === null ? 'fallido_en = ?, datos = NULL' : 'disponible_en = ?';

        $this->db->prepare($sql . ' WHERE id_trabajo = ?')->execute([
            $intentos,
            mb_substr($error, 0, 255),
            date('Y-m-d H:i:s', time() + ($espera ?? 0) * 60),
            $idTrabajo,
        ]);
    }
}
