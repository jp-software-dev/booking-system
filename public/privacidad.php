<?php

/**
 * VISTA: AVISO DE PRIVACIDAD (PÚBLICA)
 */

require_once __DIR__ . '/../config/config.php';

$tituloPagina = 'Aviso de privacidad';
require __DIR__ . '/../src/views/layout/header.php';
?>
<div class="container ma-pagina" style="max-width: 720px;">
    <h1 class="ma-titulo">Aviso de privacidad</h1>
    <section class="ma-panel">
        <?php if (\App\Demo\ModoDemo::activo()): ?>
            <p><strong>Esta es una demostración:</strong> todos los datos son de ejemplo. No escribas información real.</p>
        <?php endif; ?>
        <h2 class="ma-panel-titulo">Qué datos guardamos</h2>
        <p>Nombre, fecha de nacimiento, género, correo y teléfono; tus citas y su motivo; las recetas, tratamientos y tomas; los navegadores donde activas avisos y un registro de actividad de tu cuenta.</p>
        <h2 class="ma-panel-titulo">Para qué se usan</h2>
        <p>Para agendar y atender tus citas, enviarte los avisos que pidas y proteger tu cuenta. No se venden ni se usan para publicidad.</p>
        <h2 class="ma-panel-titulo">Quién los ve</h2>
        <p>Tú, el personal administrativo y los médicos que te atienden. El servicio se aloja con proveedores de infraestructura que los procesan por cuenta del consultorio.</p>
        <h2 class="ma-panel-titulo">Cuánto se conservan</h2>
        <p>Mientras tu cuenta exista. Al eliminarla se borran tus datos de contacto, textos clínicos, tratamientos y avisos; queda el registro de las citas sin datos que te identifiquen.</p>
        <h2 class="ma-panel-titulo">Tus derechos</h2>
        <p class="mb-0">En «Mi cuenta» puedes descargar una copia, corregir tus datos, apagar los correos o eliminar la cuenta. Para cualquier otra solicitud usa la página de <a href="contacto.php">contacto</a>.</p>
    </section>
</div>
<?php require __DIR__ . '/../src/views/layout/footer.php'; ?>
