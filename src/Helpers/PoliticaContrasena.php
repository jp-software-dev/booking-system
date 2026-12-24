<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Core\Env;

/**
 * CONTRASEÑAS FILTRADAS
 *
 * Consulta Have I Been Pwned por «k-anonimato»: solo salen del servidor los
 * primeros 5 caracteres del SHA-1 de la contraseña, nunca ella ni su hash
 * completo. Si el servicio no responde, la contraseña se acepta.
 */
final class PoliticaContrasena
{
    public const MENSAJE_FILTRADA = 'Esa contraseña apareció en filtraciones conocidas. Elige otra.';

    public static function filtrada(string $password): bool
    {
        if (Env::get('HIBP_CHECK', 'true') !== 'true') {
            return false;
        }

        $sha1 = strtoupper(sha1($password));
        $url = rtrim((string) Env::get('HIBP_URL', 'https://api.pwnedpasswords.com/range'), '/') . '/' . substr($sha1, 0, 5);
        $contexto = stream_context_create(['http' => ['timeout' => 2, 'header' => "User-Agent: MediAgenda\r\nAdd-Padding: true\r\n"]]);
        $respuesta = @file_get_contents($url, false, $contexto);

        if ($respuesta === false) {
            error_log('No se pudo consultar la lista de contraseñas filtradas.');
            return false;
        }

        // Cada línea es "resto_del_hash:veces"; las de relleno vienen con 0.
        return preg_match('/^' . substr($sha1, 5) . ':0*[1-9]/m', $respuesta) === 1;
    }
}
