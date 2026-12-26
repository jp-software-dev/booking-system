/**
 * SERVICE WORKER DE MEDIAGENDA
 *
 * Recibe los avisos push del servidor (App\Services\NotificadorPush) y los
 * muestra como notificación aunque MediAgenda esté cerrada. Al tocar la
 * notificación abre (o enfoca) "Mi semana".
 *
 * Vive en /public/sw.js para que su alcance cubra todas las páginas de /public/.
 * En caché solo guarda CSS, JS, fuentes e imágenes de assets/ que llevan versión
 * (?v=...). Las páginas y la API nunca: llevan datos de la sesión.
 */

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (evento) => evento.waitUntil(self.clients.claim()));

const CACHE_RECURSOS = 'mediagenda-recursos-v1';

/** Un recurso versionado no cambia nunca: se sirve de la caché y se guarda la primera vez. */
async function recurso(peticion) {
    const cache = await caches.open(CACHE_RECURSOS);
    const guardado = await cache.match(peticion);
    if (guardado) {
        return guardado;
    }

    const respuesta = await fetch(peticion);
    if (respuesta.ok) {
        // Se quitan las versiones anteriores del mismo archivo.
        const ruta = new URL(peticion.url).pathname;
        for (const anterior of await cache.keys()) {
            if (new URL(anterior.url).pathname === ruta) {
                await cache.delete(anterior);
            }
        }
        await cache.put(peticion, respuesta.clone());
    }
    return respuesta;
}

self.addEventListener('fetch', (evento) => {
    const url = new URL(evento.request.url);
    const esRecurso = evento.request.method === 'GET'
        && url.origin === self.location.origin
        && url.pathname.startsWith(new URL('assets/', self.registration.scope).pathname)
        && url.searchParams.has('v');

    if (esRecurso) {
        evento.respondWith(recurso(evento.request));
    }
});

self.addEventListener('push', (evento) => {
    let aviso = { titulo: 'MediAgenda', cuerpo: 'Tienes un recordatorio pendiente.', url: 'tratamientos.php', etiqueta: 'mediagenda' };
    try {
        aviso = { ...aviso, ...evento.data.json() };
    } catch (error) {
        // Sin contenido o con un formato inesperado: se usa el aviso genérico.
    }

    evento.waitUntil(self.registration.showNotification(aviso.titulo, {
        body: aviso.cuerpo,
        icon: 'assets/images/icono-192.png',
        badge: 'assets/images/favicon-32.png',
        tag: aviso.etiqueta,
        renotify: true,
        data: { url: aviso.url },
    }));
});

self.addEventListener('notificationclick', (evento) => {
    evento.notification.close();
    const destino = new URL(evento.notification.data?.url || 'tratamientos.php', self.registration.scope).href;

    evento.waitUntil((async () => {
        const ventanas = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        for (const ventana of ventanas) {
            if (ventana.url.startsWith(self.registration.scope)) {
                await ventana.focus();
                return ventana.navigate(destino);
            }
        }
        return self.clients.openWindow(destino);
    })());
});
