<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Env;
use App\Demo\ModoDemo;
use App\Helpers\Totp;
use PDO;

/**
 * VERIFICACIÓN EN DOS PASOS DE ADMINISTRADORES Y MÉDICOS (tabla `dos_pasos`)
 *
 * Se activa con TWO_FACTOR=true. Nunca en la demo: sus cuentas son compartidas y
 * cualquier visitante podría dejar fuera a los demás.
 */
final class DosPasos
{
    private const CODIGOS_RESPALDO = 8;

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public static function disponible(): bool
    {
        return Env::get('TWO_FACTOR', 'false') === 'true' && !ModoDemo::activo();
    }

    public function activo(int $idUsuario): bool
    {
        return $this->obtener($idUsuario) !== null;
    }

    /**
     * Activa los dos pasos si el código corresponde al secreto.
     *
     * @return list<string>|null Códigos de respaldo (solo se ven esta vez), o null si el código no es válido.
     */
    public function activar(int $idUsuario, string $secreto, string $codigo): ?array
    {
        $paso = Totp::verificar($secreto, $codigo);
        if ($paso === null) {
            return null;
        }

        $respaldo = array_map(static fn (): string => bin2hex(random_bytes(5)), range(1, self::CODIGOS_RESPALDO));
        $this->desactivar($idUsuario);
        $this->db->prepare('INSERT INTO dos_pasos (id_usuario, secreto, ultimo_paso, codigos, activado_en) VALUES (?, ?, ?, ?, ?)')
            ->execute([$idUsuario, $secreto, $paso, json_encode(array_map(static fn (string $c): string => hash('sha256', $c), $respaldo)), date('Y-m-d H:i:s')]);

        return $respaldo;
    }

    /**
     * Comprueba un código de la aplicación o uno de respaldo, y lo gasta.
     */
    public function verificar(int $idUsuario, string $codigo): bool
    {
        $fila = $this->obtener($idUsuario);
        if ($fila === null) {
            return false;
        }

        $codigo = strtolower(str_replace(' ', '', $codigo));
        $paso = Totp::verificar((string) $fila['secreto'], $codigo, (int) $fila['ultimo_paso']);
        if ($paso !== null) {
            // La condición impide que dos peticiones simultáneas usen el mismo código.
            $stmt = $this->db->prepare('UPDATE dos_pasos SET ultimo_paso = ? WHERE id_usuario = ? AND ultimo_paso < ?');
            $stmt->execute([$paso, $idUsuario, $paso]);

            return $stmt->rowCount() === 1;
        }

        $codigos = (array) json_decode((string) $fila['codigos'], true);
        $resto = array_values(array_diff($codigos, [hash('sha256', $codigo)]));
        if (count($resto) === count($codigos)) {
            return false;
        }

        $stmt = $this->db->prepare('UPDATE dos_pasos SET codigos = ? WHERE id_usuario = ? AND codigos = ?');
        $stmt->execute([json_encode($resto), $idUsuario, $fila['codigos']]);

        return $stmt->rowCount() === 1;
    }

    public function desactivar(int $idUsuario): void
    {
        $this->db->prepare('DELETE FROM dos_pasos WHERE id_usuario = ?')->execute([$idUsuario]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function obtener(int $idUsuario): ?array
    {
        $stmt = $this->db->prepare('SELECT secreto, ultimo_paso, codigos FROM dos_pasos WHERE id_usuario = ?');
        $stmt->execute([$idUsuario]);
        $fila = $stmt->fetch();

        return $fila ?: null;
    }
}
