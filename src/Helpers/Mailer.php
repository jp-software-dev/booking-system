<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Core\Env;
use App\Models\Trabajo;
use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;
use Throwable;

/**
 * ENVÍO DE CORREOS (SMTP CON PHPMAILER)
 *
 * Variables de entorno usadas:
 *   MAIL_DRIVER  "smtp" (por defecto) envía el correo. "log" no lo envía: lo
 *                escribe en el log de PHP, útil en desarrollo sin servidor SMTP.
 *   MAIL_QUEUE   "true" deja los correos en la tabla `trabajos` y los envía la
 *                tarea programada, con reintentos. Requiere esa tarea.
 *   APP_ENV      Con "production", el modo "log" solo anota el asunto: el cuerpo
 *                puede llevar enlaces de recuperación y datos personales.
 *   SMTP_HOST, SMTP_PORT, SMTP_USER, SMTP_PASS, SMTP_FROM
 *
 * Nunca lanza excepciones: devuelve false y registra el motivo en el log, para
 * que un fallo de correo no rompa la operación que lo originó.
 */
final class Mailer
{
    /** Segundos máximos de espera al servidor SMTP antes de rendirse. */
    private const TIMEOUT_SMTP = 15;

    /**
     * Envía un correo, o lo deja en la cola con MAIL_QUEUE=true para que la
     * petición no espere al servidor SMTP.
     *
     * @param string $destinatario Correo del destinatario.
     * @param string $asunto       Asunto.
     * @param string $mensaje      Cuerpo del correo (texto plano o HTML).
     * @param bool   $esHtml       true si $mensaje es HTML.
     * @return bool true si se envió, se encoló o se registró en modo "log".
     */
    public static function enviarCorreo(string $destinatario, string $asunto, string $mensaje, bool $esHtml = false): bool
    {
        if (self::enCola()) {
            try {
                (new Trabajo())->encolar('correo', ['para' => $destinatario, 'asunto' => $asunto, 'mensaje' => $mensaje, 'html' => $esHtml]);
                return true;
            } catch (Throwable $e) {
                // Sin cola (por ejemplo, falta la migración) se envía en el momento.
                error_log('No se pudo encolar el correo: ' . $e->getMessage());
            }
        }

        return self::enviarAhora($destinatario, $asunto, $mensaje, $esHtml);
    }

    /**
     * Indica si los correos se envían desde la tarea programada.
     */
    public static function enCola(): bool
    {
        return Env::get('MAIL_QUEUE', 'false') === 'true';
    }

    /**
     * Envía el correo sin pasar por la cola (mismos parámetros que enviarCorreo()).
     */
    public static function enviarAhora(string $destinatario, string $asunto, string $mensaje, bool $esHtml = false): bool
    {
        if (!filter_var($destinatario, FILTER_VALIDATE_EMAIL)) {
            error_log('Mailer: destinatario inválido o vacío.');
            return false;
        }

        if (Env::get('MAIL_DRIVER', 'smtp') === 'log') {
            if (Env::get('APP_ENV', 'local') === 'production') {
                error_log(sprintf('Mailer (modo log) -> correo no enviado | Asunto: %s', $asunto));
            } else {
                error_log(sprintf("Mailer (modo log) -> Para: %s | Asunto: %s\n%s", $destinatario, $asunto, $esHtml ? strip_tags($mensaje) : $mensaje));
            }
            return true;
        }

        if (!self::destinatarioPermitido($destinatario)) {
            error_log(sprintf('Mailer: destinatario fuera de MAIL_ALLOWLIST, correo no enviado | Asunto: %s', $asunto));
            return true;
        }

        $mail = new PHPMailer(true);

        try {
            $mail->isSMTP();
            $mail->Host       = (string) Env::get('SMTP_HOST', 'smtp.gmail.com');
            $mail->SMTPAuth   = true;
            $mail->Username   = (string) Env::get('SMTP_USER', '');
            $mail->Password   = (string) Env::get('SMTP_PASS', '');
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = (int) Env::get('SMTP_PORT', '587');
            $mail->Timeout    = self::TIMEOUT_SMTP;
            $mail->CharSet    = PHPMailer::CHARSET_UTF8;

            $mail->setFrom((string) Env::get('SMTP_FROM', 'no-reply@mediagenda.mx'), 'MediAgenda');
            $mail->addAddress($destinatario);

            $mail->isHTML($esHtml);
            $mail->Subject = $asunto;
            $mail->Body    = $mensaje;
            // Versión en texto plano para clientes de correo que no muestran HTML.
            $mail->AltBody = $esHtml ? strip_tags($mensaje) : $mensaje;

            $mail->send();
            return true;
        } catch (PHPMailerException $e) {
            error_log('Error de PHPMailer: ' . ($mail->ErrorInfo ?: $e->getMessage()));
            return false;
        }
    }

    /**
     * Con MAIL_ALLOWLIST (correos separados por comas) solo se escribe a esas
     * direcciones. La demo publicada tiene registro abierto y cuentas públicas:
     * sin lista no envía a nadie, para que no sirva para molestar a terceros.
     */
    private static function destinatarioPermitido(string $destinatario): bool
    {
        $lista = array_filter(array_map('trim', explode(',', strtolower((string) Env::get('MAIL_ALLOWLIST', '')))));
        if ($lista !== []) {
            return in_array(strtolower($destinatario), $lista, true);
        }

        $demo = filter_var(Env::get('DEMO_MODE', 'false'), FILTER_VALIDATE_BOOLEAN);

        return !($demo && Env::get('APP_ENV', 'local') === 'production');
    }
}
