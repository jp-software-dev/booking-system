<?php

/**
 * VISTA: SEGURIDAD DE LA CUENTA (ADMINISTRADOR Y MÉDICO)
 *
 * Activa o desactiva la verificación en dos pasos. Solo existe con
 * TWO_FACTOR=true y fuera del modo demo.
 */

require_once __DIR__ . '/../config/config.php';

use App\Helpers\Totp;
use App\Http\Sesion;
use App\Models\DosPasos;

Sesion::exigirRol(Sesion::ROL_ADMIN, Sesion::ROL_DOCTOR);

if (!DosPasos::disponible()) {
    Sesion::redirigir(Sesion::paginaInicio());
}

$activo = (new DosPasos())->activo((int) Sesion::usuarioId());
$secreto = $activo ? '' : ($_SESSION['totp_pendiente'] ??= Totp::generarSecreto());

$tituloPagina = 'Seguridad';
$scriptsExtra = ['js/seguridad.js'];
require __DIR__ . '/../src/views/layout/header.php';
?>
<div class="container ma-pagina" style="max-width: 640px;">
    <h1 class="ma-titulo">Seguridad de la cuenta</h1>
    <section class="ma-panel" aria-labelledby="tituloDosPasos">
        <h2 class="ma-panel-titulo" id="tituloDosPasos">Verificación en dos pasos</h2>
        <div id="dosPasosAlert" aria-live="polite"></div>
        <?php if ($activo): ?>
            <p>Está activada: al entrar se te pedirá un código de tu aplicación de autenticación.</p>
            <form id="formDosPasos" data-accion="desactivar">
                <label for="password" class="form-label">Tu contraseña</label>
                <input type="password" id="password" name="password" class="form-control mb-3" autocomplete="current-password" required>
                <button type="submit" class="btn btn-outline-danger">Desactivar</button>
            </form>
        <?php else: ?>
            <ol>
                <li>En tu aplicación de autenticación agrega una cuenta con esta clave:
                    <div class="my-2"><code class="fs-5 text-break"><?= e(trim(chunk_split($secreto, 4, ' '))) ?></code></div>
                    <a href="<?= e(Totp::enlace($secreto, Sesion::nombre())) ?>">Abrir en este dispositivo</a>
                </li>
                <li>Escribe el código de 6 dígitos que muestre.</li>
            </ol>
            <form id="formDosPasos" data-accion="activar">
                <label for="codigo" class="form-label">Código</label>
                <input type="text" id="codigo" name="codigo" class="form-control mb-3" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required>
                <button type="submit" class="btn btn-primary">Activar</button>
            </form>
            <pre id="codigosRespaldo" class="mt-3 d-none"></pre>
        <?php endif; ?>
    </section>
</div>

<?php require __DIR__ . '/../src/views/layout/footer.php'; ?>
