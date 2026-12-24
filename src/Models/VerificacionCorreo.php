<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Env;
use App\Demo\ModoDemo;
use PDO;

/**
 * CONFIRMACIÓN DEL CORREO AL REGISTRARSE (tabla `verificaciones_correo`)
 *
 * Se activa con EMAIL_VERIFICATION=true. Mientras exista la fila, la cuenta está
 * pendiente; las cuentas anteriores no tienen fila y siguen entrando igual. No
 * se usa en la demo, que no envía correos a desconocidos.
 */
final class VerificacionCorreo
{
    private const HORAS_VIGENCIA = 24;

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public static function exigida(): bool
    {
        return Env::get('EMAIL_VERIFICATION', 'false') === 'true' && !ModoDemo::activo();
    }

    /** Crea (o renueva) la verificación pendiente y devuelve el token del enlace. */
    public function crear(int $idPaciente): string
    {
        $token = bin2hex(random_bytes(32));
        $this->eliminar($idPaciente);
        $this->db->prepare('INSERT INTO verificaciones_correo (id_paciente, token_hash, expira_en) VALUES (?, ?, ?)')
            ->execute([$idPaciente, hash('sha256', $token), date('Y-m-d H:i:s', time() + self::HORAS_VIGENCIA * 3600)]);

        return $token;
    }

    public function pendiente(int $idPaciente): bool
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM verificaciones_correo WHERE id_paciente = ?');
        $stmt->execute([$idPaciente]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /** Marca el correo como confirmado si el enlace es válido y sigue vigente. */
    public function confirmar(string $token): bool
    {
        $stmt = $this->db->prepare('DELETE FROM verificaciones_correo WHERE token_hash = ? AND expira_en > ?');
        $stmt->execute([hash('sha256', $token), date('Y-m-d H:i:s')]);

        return $stmt->rowCount() === 1;
    }

    public function eliminar(int $idPaciente): void
    {
        $this->db->prepare('DELETE FROM verificaciones_correo WHERE id_paciente = ?')->execute([$idPaciente]);
    }
}
