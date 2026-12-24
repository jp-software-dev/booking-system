<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * CÓDIGOS TEMPORALES (TOTP, RFC 6238)
 *
 * Los mismos que generan Google Authenticator, Microsoft Authenticator y
 * similares: SHA-1, 6 dígitos y un código nuevo cada 30 segundos.
 */
final class Totp
{
    private const ALFABETO = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const PERIODO = 30;

    /** Secreto nuevo de 160 bits en base32. */
    public static function generarSecreto(): string
    {
        $secreto = '';
        foreach (str_split(random_bytes(32)) as $byte) {
            $secreto .= self::ALFABETO[ord($byte) & 31];
        }

        return $secreto;
    }

    /** Código que corresponde a un intervalo de 30 segundos. */
    public static function codigo(string $secreto, int $paso): string
    {
        $bits = '';
        foreach (str_split(strtoupper($secreto)) as $letra) {
            $bits .= str_pad(decbin((int) strpos(self::ALFABETO, $letra)), 5, '0', STR_PAD_LEFT);
        }
        $clave = '';
        foreach (str_split(substr($bits, 0, intdiv(strlen($bits), 8) * 8), 8) as $octeto) {
            $clave .= chr((int) bindec($octeto));
        }

        $hmac = hash_hmac('sha1', pack('J', $paso), $clave, true);
        $inicio = ord($hmac[19]) & 0x0F;
        $numero = unpack('N', substr($hmac, $inicio, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($numero % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Comprueba un código, admitiendo un intervalo de desfase de reloj.
     *
     * @param int $ultimoPaso Intervalo del último código aceptado: no se puede repetir.
     * @return int|null Intervalo del código, o null si no es válido.
     */
    public static function verificar(string $secreto, string $codigo, int $ultimoPaso = 0, ?int $ahora = null): ?int
    {
        $actual = intdiv($ahora ?? time(), self::PERIODO);

        foreach ([$actual - 1, $actual, $actual + 1] as $paso) {
            if ($paso > $ultimoPaso && hash_equals(self::codigo($secreto, $paso), $codigo)) {
                return $paso;
            }
        }

        return null;
    }

    /** Enlace que abre la aplicación de autenticación con la cuenta ya cargada. */
    public static function enlace(string $secreto, string $cuenta): string
    {
        return 'otpauth://totp/' . rawurlencode('MediAgenda:' . $cuenta) . '?secret=' . $secreto . '&issuer=MediAgenda';
    }
}
