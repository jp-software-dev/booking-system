// Activa o desactiva la verificación en dos pasos (public/seguridad.php).
document.getElementById('formDosPasos').addEventListener('submit', async (evento) => {
    evento.preventDefault();
    const formulario = evento.target;
    const datos = { accion: formulario.dataset.accion, ...Object.fromEntries(new FormData(formulario)) };
    const respuesta = await apiClient.post('dos_pasos.php', datos);

    if (respuesta?.status !== 'success') {
        mostrarAlerta('dosPasosAlert', 'danger', mensajeDeError(respuesta));
        return;
    }
    if (respuesta.codigos) {
        formulario.remove();
        const lista = document.getElementById('codigosRespaldo');
        lista.textContent = respuesta.codigos.join('\n');
        lista.classList.remove('d-none');
        mostrarAlerta('dosPasosAlert', 'success', respuesta.message);
        return;
    }
    window.location.reload();
});
