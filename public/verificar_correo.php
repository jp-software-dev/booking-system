<?php

/**
 * VISTA: CONFIRMAR EL CORREO DE UNA CUENTA NUEVA
 *
 * El enlace abre la página con un botón y la confirmación se hace por POST, para
 * que los analizadores de enlaces del correo no la confirmen solos.
 */

require_once __DIR__ . '/../config/config.php';

use App\Helpers\CsrfHelper;
use App\Models\VerificacionCorreo;

$esPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$fuente = $esPost ? $_POST : $_GET;
$token = is_string($fuente['token'] ?? null) ? trim($fuente['token']) : '';

$estado = preg_match('/^[0-9a-f]{64}$/', $token) === 1 && VerificacionCorreo::exigida() ? 'confirmar' : 'invalido';

if ($estado === 'confirmar' && $esPost) {
    $valido = CsrfHelper::validateToken(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : null)
        && (new VerificacionCorreo())->confirmar($token);
    $estado = $valido ? 'aplicado' : 'invalido';
}

$tituloPagina = 'Confirmar correo';
require __DIR__ . '/../src/views/layout/header.php';
?>
<div class="d-flex align-items-center justify-content-center auth-bg flex-grow-1 py-5">
    <div class="card auth-card p-5 w-100 text-center" style="max-width: 480px;">
        <?php if ($estado === 'confirmar'): ?>
            <h1 class="ma-titulo fs-3 mb-3">Confirma tu correo</h1>
            <form method="POST">
                <input type="hidden" name="token" value="<?= e($token) ?>">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <button type="submit" class="btn btn-primary w-100 btn-lg">Confirmar</button>
            </form>
        <?php elseif ($estado === 'aplicado'): ?>
            <h1 class="ma-titulo fs-3 mb-2">Correo confirmado</h1>
            <p class="text-secondary mb-4">Ya puedes iniciar sesión.</p>
            <a href="login.php" class="btn btn-primary w-100 btn-lg">Ir a iniciar sesión</a>
        <?php else: ?>
            <h1 class="ma-titulo fs-3 mb-2">Enlace inválido</h1>
            <p class="text-secondary mb-4">El enlace ya se usó o venció. Inicia sesión y te enviaremos otro.</p>
            <a href="login.php" class="btn btn-outline-primary w-100 btn-lg">Ir a iniciar sesión</a>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../src/views/layout/footer.php'; ?>
