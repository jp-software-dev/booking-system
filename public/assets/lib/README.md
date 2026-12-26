# Bibliotecas de terceros

Se alojan aquí para no depender de CDN, aplicar una CSP estricta y evitar CSS de
otro dominio que bloquee el pintado. No las edites a mano: para actualizar una,
descarga la versión nueva y cambia esta tabla.

| Carpeta | Biblioteca | Versión | Origen | Licencia |
|---|---|---|---|---|
| `bootstrap/` | Bootstrap | 5.3.0 | cdn.jsdelivr.net/npm/bootstrap | MIT |
| `bootstrap-icons/` | Bootstrap Icons (solo woff2, recortado a los iconos en uso) | 1.11.1 | cdn.jsdelivr.net/npm/bootstrap-icons | MIT |
| `chart/` | Chart.js y chartjs-plugin-datalabels | 4.4.4 y 2.2.0 | cdn.jsdelivr.net/npm | MIT |
| `fuentes/` | Nunito Sans (latin y latin-ext) | v19 | fonts.gstatic.com | OFL 1.1 |

## Añadir un icono

La fuente de iconos solo trae los que la app usa. Al usar uno nuevo:

1. Descarga el paquete `bootstrap-icons` 1.11.1 y localiza su carpeta `font/`.
2. `pip install fonttools brotli`
3. `python herramientas/recortar_iconos.py ruta/a/font`

Si se olvida, `php tests/prueba_unidades.php` falla y dice cuál falta. Escribe
el nombre completo del icono en el código (`bi-key-fill`), no por partes.
