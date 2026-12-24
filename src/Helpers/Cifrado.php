<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Core\Env;
use RuntimeException;

/**
 * CIFRADO DE LOS TEXTOS CLÍNICOS (libsodium)
 *
 * Motivo de consulta, diagnóstico, indicaciones y notas se guardan cifrados solo
 * si existe DATA_ENCRYPTION_KEY (32 bytes en base64). Sin la clave todo se
 * comporta como siempre, y lo escrito antes de activarla se sigue leyendo.
 *
 * Si la clave se pierde, lo cifrado no se puede recuperar.
 */
final class Cifrado
{
    private const PREFIJO = 'enc:v1:';

    public static function cifrar(?string $texto): ?string
    {
        $clave = self::clave();
        if ($clave === null || $texto === null || $texto === '') {
            return $texto;
        }

        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return self::PREFIJO . base64_encode($nonce . sodium_crypto_secretbox($texto, $nonce, $clave));
    }

    public static function descifrar(?string $texto): ?string
    {
        if ($texto === null || !str_starts_with($texto, self::PREFIJO)) {
            return $texto;
        }

        $clave = self::clave();
        $datos = (string) base64_decode(substr($texto, strlen(self::PREFIJO)), true);
        $claro = false;

        if ($clave !== null && strlen($datos) > SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            $claro = sodium_crypto_secretbox_open(
                substr($datos, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
                substr($datos, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
                $clave
            );
        }

        if ($claro === false) {
            error_log('No se pudo descifrar un texto: revisa DATA_ENCRYPTION_KEY.');
            return '[Texto cifrado no disponible]';
        }

        return $claro;
    }

    /**
     * Descifra las columnas indicadas de una fila o de una lista de filas.
     *
     * @param array<mixed> $datos
     * @return array<mixed>
     */
    public static function descifrarCampos(array $datos, string ...$campos): array
    {
        if (array_is_list($datos)) {
            return array_map(static fn (array $fila): array => self::descifrarCampos($fila, ...$campos), $datos);
        }

        foreach ($campos as $campo) {
            if (isset($datos[$campo])) {
                $datos[$campo] = self::descifrar((string) $datos[$campo]);
            }
        }

        return $datos;
    }

    private static function clave(): ?string
    {
        $valor = (string) Env::get('DATA_ENCRYPTION_KEY', '');
        if ($valor === '') {
            return null;
        }

        $clave = base64_decode($valor, true);
        // Con una clave mal puesta se falla: guardar en claro sin avisar sería peor.
        if (!function_exists('sodium_crypto_secretbox') || $clave === false || strlen($clave) !== 32) {
            throw new RuntimeException('DATA_ENCRYPTION_KEY requiere la extensión sodium y 32 bytes en base64.');
        }

        return $clave;
    }
}
