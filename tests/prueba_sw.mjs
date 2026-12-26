// Pruebas de la caché del Service Worker (public/sw.js) sin navegador.
// Uso: node tests/prueba_sw.mjs
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const BASE = 'https://app.example/public/';
const oyentes = {};
const guardado = new Map();
let descargas = 0;
let fallas = 0;

const cache = {
    match: async (p) => guardado.get(p.url),
    put: async (p, r) => guardado.set(p.url, r),
    keys: async () => [...guardado.keys()].map((url) => ({ url })),
    delete: async (p) => guardado.delete(p.url),
};
vm.runInNewContext(readFileSync(new URL('../public/sw.js', import.meta.url), 'utf8'), {
    URL,
    caches: { open: async () => cache },
    fetch: async () => { descargas += 1; return { ok: true, clone() { return this; } }; },
    self: {
        addEventListener: (tipo, fn) => { oyentes[tipo] = fn; },
        location: new URL(BASE),
        registration: { scope: BASE },
    },
});

/** Devuelve la respuesta del Service Worker, o null si deja pasar la petición. */
async function pedir(ruta, method = 'GET') {
    let respuesta = null;
    oyentes.fetch({ request: { url: new URL(ruta, BASE).href, method }, respondWith: (r) => { respuesta = r; } });
    return respuesta && await respuesta;
}

function comprobar(nombre, condicion) {
    fallas += condicion ? 0 : 1;
    console.log(`${condicion ? 'OK   ' : 'FALLA'} ${nombre}`);
}

comprobar('las páginas no pasan por la caché', await pedir('historial.php') === null);
comprobar('la API no pasa por la caché', await pedir('../api/get_citas.php?v=1') === null);
comprobar('un recurso sin versión no se guarda', await pedir('assets/js/calendar.js') === null);
comprobar('un POST no se toca', await pedir('assets/js/calendar.js?v=1', 'POST') === null);
comprobar('otro origen no se toca', await pedir('https://otro.example/public/assets/a.js?v=1') === null);
await pedir('assets/css/styles.css?v=1');
await pedir('assets/css/styles.css?v=1');
comprobar('un recurso versionado se descarga una vez', descargas === 1);
await pedir('assets/css/styles.css?v=2');
comprobar('la versión nueva reemplaza a la anterior', guardado.size === 1 && [...guardado.keys()][0].endsWith('v=2'));

process.exit(fallas === 0 ? 0 : 1);
