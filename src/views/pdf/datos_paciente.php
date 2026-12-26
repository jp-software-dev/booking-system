<?php
/**
 * PLANTILLA PDF: DATOS PERSONALES DEL PACIENTE (DERECHO ARCO)
 *
 * Variables recibidas desde PdfService::renderizarVista():
 * @var array<string, mixed>       $paciente     Perfil del paciente.
 * @var list<array<string, mixed>> $citas        Historial completo de citas.
 * @var string                     $fechaReporte Fecha y hora de generación.
 * @var list<array<string, mixed>> $recetas      Ver DatosPaciente::reunir().
 * @var list<array<string, mixed>> $tratamientos
 * @var list<array<string, mixed>> $tomas
 * @var list<array<string, mixed>> $dispositivos
 * @var list<array<string, mixed>> $actividad
 */

$nombreCompleto = trim($paciente['nombre'] . ' ' . $paciente['apellido_paterno'] . ' ' . ($paciente['apellido_materno'] ?? ''));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Mis datos personales</title>
    <?php require __DIR__ . '/estilos.php'; ?>
</head>
<body>
    <div class="encabezado">
        <h1>MediAgenda</h1>
        <p>Exportación de datos personales (derecho de acceso ARCO)</p>
        <p>Generado el: <?= e($fechaReporte) ?></p>
    </div>

    <h2>Datos personales</h2>
    <table class="tabla-datos">
        <tr><td>Nombre completo</td><td><?= e($nombreCompleto) ?></td></tr>
        <tr><td>Fecha de nacimiento</td><td><?= e($paciente['fecha_nacimiento'] ?? 'N/A') ?></td></tr>
        <tr><td>Género</td><td><?= e($paciente['genero'] ?? 'N/A') ?></td></tr>
        <tr><td>Teléfono</td><td><?= e($paciente['telefono'] ?? 'N/A') ?></td></tr>
        <tr><td>Correo electrónico</td><td><?= e($paciente['email']) ?></td></tr>
        <tr><td>Recibe notificaciones por correo</td><td><?= $paciente['recibir_notificaciones'] ? 'Sí' : 'No' ?></td></tr>
        <tr><td>Cuenta creada</td><td><?= e($paciente['created_at'] ?? 'N/A') ?></td></tr>
    </table>

    <h2>Historial de citas</h2>
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Fecha y hora</th>
                <th>Médico</th>
                <th>Consultorio</th>
                <th>Motivo</th>
                <th>Estado</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($citas as $cita): ?>
                <tr>
                    <td>#<?= (int) $cita['id_cita'] ?></td>
                    <td><?= fecha_corta($cita['fecha_cita']) ?> <?= hora_corta($cita['hora_inicio']) ?></td>
                    <td>Dr. <?= e($cita['doctor_nombre'] . ' ' . $cita['doctor_apellido']) ?></td>
                    <td><?= e($cita['consultorio_nombre'] ?? 'N/A') ?></td>
                    <td><?= e($cita['motivo_consulta']) ?></td>
                    <td><?= e($cita['estado_cita']) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($citas === []): ?>
                <tr><td colspan="6" class="vacio">Sin citas registradas.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <h2>Recetas</h2>
    <table>
        <thead><tr><th>Fecha</th><th>Médico</th><th>Diagnóstico</th><th>Indicaciones</th></tr></thead>
        <tbody>
            <?php foreach ($recetas as $receta): ?>
                <tr>
                    <td><?= fecha_corta($receta['fecha_emision']) ?></td>
                    <td>Dr. <?= e($receta['doctor_nombre'] . ' ' . $receta['doctor_apellido']) ?></td>
                    <td><?= e($receta['diagnostico']) ?></td>
                    <td><?= e($receta['indicaciones'] ?? '') ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($recetas === []): ?><tr><td colspan="4" class="vacio">Sin recetas.</td></tr><?php endif; ?>
        </tbody>
    </table>

    <h2>Tratamientos y tomas</h2>
    <table>
        <thead><tr><th>Medicamento</th><th>Dosis</th><th>Periodo</th><th>Tomas registradas</th><th>Estado</th><th>Notas</th></tr></thead>
        <tbody>
            <?php foreach ($tratamientos as $t): ?>
                <tr>
                    <td><?= e($t['medicamento']) ?></td>
                    <td><?= e($t['dosis']) ?></td>
                    <td><?= fecha_corta($t['fecha_inicio']) ?> a <?= fecha_corta($t['fecha_fin']) ?></td>
                    <td><?= (int) $t['tomadas'] ?> de <?= (int) $t['total_tomas'] ?></td>
                    <td><?= e($t['estado']) ?></td>
                    <td><?= e($t['notas'] ?? '') ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($tratamientos === []): ?><tr><td colspan="6" class="vacio">Sin tratamientos.</td></tr><?php endif; ?>
        </tbody>
    </table>

    <?php foreach ($tratamientos as $t): ?>
        <?php $suyas = array_filter($tomas, static fn (array $toma): bool => (int) $toma['id_tratamiento'] === (int) $t['id_tratamiento']); ?>
        <p><strong><?= e($t['medicamento']) ?>:</strong>
            <?= e(implode('; ', array_map(static fn (array $toma): string => fecha_corta($toma['programada_en']) . ' ' . hora_corta($toma['programada_en']) . ' ' . $toma['estado'], $suyas))) ?></p>
    <?php endforeach; ?>

    <h2>Navegadores con avisos activados</h2>
    <table>
        <thead><tr><th>Navegador</th><th>Alta</th></tr></thead>
        <tbody>
            <?php foreach ($dispositivos as $d): ?>
                <tr><td><?= e($d['agente'] ?? '') ?></td><td><?= fecha_corta($d['creada_en']) ?></td></tr>
            <?php endforeach; ?>
            <?php if ($dispositivos === []): ?><tr><td colspan="2" class="vacio">Ninguno.</td></tr><?php endif; ?>
        </tbody>
    </table>

    <h2>Actividad de la cuenta</h2>
    <p><?= e(implode('; ', array_map(static fn (array $a): string => fecha_corta($a['fecha']) . ' ' . hora_corta($a['fecha']) . ' ' . str_replace('_', ' ', $a['accion']), $actividad))) ?></p>
</body>
</html>
