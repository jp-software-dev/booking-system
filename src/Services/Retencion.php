<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Env;
use PDO;

/**
 * CONSERVACIÓN DE DATOS
 *
 * La tarea programada borra enlaces de un solo uso y registros de intentos con
 * más de 30 días. La bitácora solo se recorta si se define
 * RETENCION_BITACORA_DIAS.
 */
final class Retencion
{
    private const DIAS_TECNICOS = 30;

    public function depurar(?PDO $db = null): int
    {
        $db ??= Database::getInstance();
        $limite = date('Y-m-d H:i:s', time() - self::DIAS_TECNICOS * 86400);
        $consultas = [
            ['DELETE FROM password_resets WHERE expira < ?', [$limite]],
            ['DELETE FROM cambios_password_pendientes WHERE expira < ?', [$limite]],
            ['DELETE FROM login_attempts WHERE first_attempt < ? AND (blocked_until IS NULL OR blocked_until < ?)', [$limite, date('Y-m-d H:i:s')]],
        ];

        $dias = (int) Env::get('RETENCION_BITACORA_DIAS', '0');
        if ($dias > 0) {
            $consultas[] = ['DELETE FROM bitacora WHERE fecha < ?', [date('Y-m-d H:i:s', time() - $dias * 86400)]];
        }

        $borrados = 0;
        foreach ($consultas as [$sql, $params]) {
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $borrados += $stmt->rowCount();
        }

        return $borrados;
    }
}
