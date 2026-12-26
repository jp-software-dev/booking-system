# Informe de auditoría de MediAgenda

Fecha: 24 de diciembre de 2026 · Código auditado: `44415e3` (mismo contenido que `origin/main`, `bc55741`).

> **Estado al 26 de diciembre de 2026:** el plan de la sección 5 se implementó en los PR #26 a #35, ya fusionados. El texto que sigue se conserva como se escribió antes de los cambios: los hallazgos, las mediciones y las preguntas describen el código de entonces. La cola de correos, la verificación en dos pasos, la confirmación de correo y el cifrado vienen apagados por defecto.

No se ha cambiado código. Este informe espera tu visto bueno.

## 1. Resumen

- **No encontré hallazgos críticos.** Las consultas revisadas van parametrizadas, las vistas escapan la salida, los POST validan CSRF y las recetas, citas, tratamientos y tomas comprueban propiedad.
- **3 hallazgos altos:** se puede saltar el límite de intentos de login, la demo expone los datos de quien se registra y un médico dado de baja conserva el acceso mientras dure su sesión.
- **Las páginas ya son ligeras en servidor** (5 a 61 ms en local y de 4 a 14 consultas, salvo el PDF). Lo que más pesa en celular son los recursos de CDN que bloquean el pintado (LCP 3.8 s; meta 2.5 s).
- **Con muchos datos** hay dos consultas lentas: el panel de citas en MariaDB (354 ms) y el conteo de la bitácora (980 ms en MariaDB, 417 ms en PostgreSQL).
- Las 126 pruebas de integración pasan en MariaDB y en PostgreSQL, sin avisos de PHP.

## 2. Mediciones base

### 2.1 Demo pública

Lighthouse 12, perfil móvil por defecto (4G lento simulado), una ejecución por página.

| Página | Rendimiento | Accesibilidad | Buenas prácticas | FCP | LCP | TBT | CLS | Peso |
|---|---|---|---|---|---|---|---|---|
| `login.php` | 79 | 100 | 100 | 3.7 s | 3.8 s | 0 ms | 0 | 261 KiB |
| `index.php` | 80 | 100 | 100 | 3.7 s | 3.8 s | 20 ms | 0 | 263 KiB |

- Bloqueo de pintado estimado: 1.2 a 1.3 s (Bootstrap, Bootstrap Icons y Google Fonts).
- Mayores descargas: fuente de iconos 131 KB, Nunito Sans 50 KB, Bootstrap CSS 23 KB y JS 21 KB.
- TTFB desde tu equipo, mediana de 5 (incluye unos 185 ms de TLS): `index` 396 ms, `login` 406 ms, `contacto` 386 ms.
- Región: `x-vercel-id: sfo1::pdx1`, es decir, la función corre en `pdx1`, junto a la base.
- Compresión: Vercel ya entrega **Brotli** en HTML y CSS.
- Mozilla Observatory: **B (70/100)**, 10 de 12 pruebas.
- Cabeceras presentes: HSTS `max-age=63072000` (lo pone Vercel, sin `includeSubDomains`), `nosniff`, `referrer-policy`, `X-Frame-Options: SAMEORIGIN`.

### 2.2 Local (MariaDB 10.4, PHP 8.2, punto de entrada de Vercel, datos de demostración: 802 citas)

Tiempo mediano de 9 peticiones. Las consultas incluyen sesión y zona horaria.

| Ruta | ms | KB sin comprimir | Consultas |
|---|---|---|---|
| Páginas públicas | 5–26 | 11–17 | 4 |
| `tratamientos.php` | 11 | 53 | 11 |
| `agenda.php` / `historial.php` / `cuenta.php` | 8–25 | 12–23 | 6–7 |
| `doctor.php` / `doctor_recetas.php` | 8–12 | 18–35 | 6–7 |
| `admin.php` (50 filas) | 20 | 178 | 9 |
| `admin.php?per_page=500` | 42 | **1 491** | 9 |
| `admin_historial.php` / `admin_equipo.php` | 24 | 69–71 | 8–9 |
| `admin_bitacora.php` / `admin_pacientes.php` / `admin_consultorios.php` | 8–29 | 20–32 | 7–8 |
| `get_citas.php` | 5 | 9 | 6 |
| `get_totales.php` (30 días / 12 meses) | 15 / 20 | 3 | 14 |
| `exportar_datos_paciente.php` (PDF) | 61 | 4 | 7 |
| `generar_pdf.php?estado=Pendiente` | **2 081** | 27 | 7 |

Las consultas no crecen con el número de filas (9 con 50 y con 500): **no hay N+1 en las páginas**.

Recursos propios (bytes / gzip): `styles.css` 31 853 / 8 012; los 5 JS, 47 864 / 15 544; iconos PNG, de 1 a 24 KB.

### 2.3 Consultas con volumen (200 000 citas, 500 000 registros de bitácora, 20 000 pacientes)

| Consulta | MariaDB | PostgreSQL 16 |
|---|---|---|
| Panel de citas, página 1 | **354 ms** (recorre pacientes y ordena en temporal) | 2 ms |
| Panel de citas, última página (`OFFSET`) | 348 ms | 301 ms |
| Bitácora, conteo para paginar | **980 ms** | **417 ms** |
| Bitácora, conteo sin la unión de usuarios | 97 ms | 42 ms |
| Bitácora, página 1 | 17 ms | 0.2 ms |
| Totales por estado | 35 ms | no medido |
| Horarios, agenda del médico, citas del paciente, tomas pendientes | 0.5–8 ms | no medido |

- En MariaDB, un índice `citas (fecha_cita, hora_inicio)` **no** arregló el panel. Seleccionar primero las 50 citas y unir después bajó a **6 ms**.
- En PostgreSQL ese índice apenas cambia la página 1 (2.0 a 1.9 ms): **no lo propongo** ahí.

### 2.4 No medido

securityheaders.com, WebPageTest, Android e iPhone reales, INP (requiere usuarios o interacción), Lighthouse de páginas con sesión y tiempos de API con sesión en producción (no inicié sesión en la demo).

## 3. Hallazgos

Verificación: **P** = reproducido con una prueba; **C** = por lectura de código; **M** = medido.

### Críticos

Ninguno.

### Altos

| Id | Hallazgo | Evidencia | Propuesta |
|---|---|---|---|
| A1 (P) | **El límite de login se salta.** Un login correcto borra el contador de la IP (`api/auth.php`, `RateLimiter::resetAttempts`). Alternando 4 intentos fallidos contra una cuenta y 1 correcto con otra, hice 20 fallos sin ningún bloqueo. En la demo las credenciales son públicas; fuera de ella basta registrarse. | Prueba local | Contar por cuenta además de por IP y no reiniciar el contador de la IP al entrar. |
| A2 (C) | **La demo expone datos de visitantes.** El registro está abierto y el administrador de demostración es público, así que cualquiera puede ver nombre, correo y teléfono de quien se registre hasta el reinicio diario. | `ModoDemo`, `admin_pacientes.php` | Decisión tuya (pregunta 1). |
| A3 (P) | **Un médico dado de baja conserva su sesión.** `verificarVigencia()` solo compara la contraseña, no `doctores.estado`. Tras la baja, `doctor.php` respondió 200 con su agenda; por código, también podría emitir recetas. | Prueba local, `Sesion.php` | Comprobar `estado = 'Activo'` en la vigencia. |

### Medios

| Id | Hallazgo | Propuesta |
|---|---|---|
| M1 (C) | **Baja y exportación incompletas.** La exportación solo trae datos personales y citas (faltan recetas, tratamientos, tomas, suscripciones y accesos). La baja conserva suscripciones push, fecha de nacimiento, género, motivos, diagnósticos, y nombres y medicamentos en el detalle de la bitácora. No hay retención ni aviso de privacidad. | Completar exportación y baja; definir retención. |
| M2 (C) | **Sin límite de peticiones fuera de login, registro, recuperación, cambio de contraseña y push de prueba.** Crear y cancelar citas en bucle manda 2 correos por vuelta; `recuperar` limita por IP y no por correo; el PDF de 2 s no tiene límite. | Límite por IP y usuario con 429 y `Retry-After`. |
| M3 (C) | **Sin CSP, `Permissions-Policy`, COOP ni CORP.** Bootstrap, iconos y Chart.js vienen de jsDelivr **sin `integrity`**. Hay 11 páginas con `<script>` en línea, atributos `style=` y un `onchange=`. | Autoalojar las bibliotecas, mover scripts a archivos o usar nonce, y añadir cabeceras. |
| M4 (C) | **Recordatorios frágiles.** Las tomas se marcan después de enviar, así que dos ejecuciones solapadas duplican avisos; el envío es en serie (SMTP hasta 15 s) dentro de 30 s. Los recordatorios de cita se reservan antes: si fallan, no se reintentan. | Cola `trabajos` con `SKIP LOCKED` (MariaDB 10.4 no lo admite: reserva con `UPDATE`), reintentos y cola de fallos. |
| M5 (C) | **Correos dentro de la petición.** Agendar, confirmar o recuperar contraseña esperan al SMTP. En recuperación, la demora además delata si el correo existe. | Encolar (junto con M4). |
| M6 (M) | **Dependencia con aviso:** `spomky-labs/pki-framework` 1.6.4, gravedad media (GHSA-p4fv-3wh4-fgcj), publicado el 23/12. Llega por `web-push`. No vi que la app valide cadenas de certificados, así que el riesgo práctico parece bajo. | Actualizar a 1.6.5 y añadir `composer audit` a la CI. |
| M7 (C) | **Autenticación básica:** contraseña de 8 caracteres sin lista de filtradas, sin verificación de correo, sin 2FA y sin caducidad absoluta de sesión (hay inactividad de 24 min con sesiones en base). | HIBP con tiempo límite, verificación, TOTP y caducidad absoluta. |
| M8 (M) | **LCP móvil 3.8 s** por CSS de terceros que bloquea el pintado. | Autoalojar, subconjunto de iconos y fuente, `preload`. |
| M9 (M) | **Consultas lentas con volumen** (sección 2.3). | Unión diferida en el panel; conteo de bitácora sin unión cuando no se filtra por usuario. |

### Bajos

| Id | Hallazgo |
|---|---|
| B1 (C) | El paciente puede reprogramar una cita pasada que siga Pendiente o Confirmada (cancelar sí lo impide) o de un médico ya inactivo. |
| B2 (C) | El máximo de citas activas se cuenta fuera de la transacción: dos peticiones simultáneas pueden superarlo. |
| B3 (C) | Sin límite de tamaño del JSON; un arreglo donde se espera texto produce un aviso de PHP. |
| B4 (C) | `APP_ENV` vale `local` por defecto: si faltara en producción, se mostrarían errores. No hay identificador de correlación. |
| B5 (C) | Sin límite de suscripciones push por paciente; el cliente HTTP sigue redirecciones. El destino inicial sí está restringido. |
| B6 (C) | Cada visita anónima crea una sesión en la base (el token CSRF va en el layout). |
| B7 (M) | Estáticos con caché de 1 día aunque llevan versión; pueden ser `immutable` por un año. |
| B8 (C) | CI sin análisis estático, gitleaks ni Dependabot; acciones fijadas por etiqueta; sin pruebas unitarias. |
| B9 (C) | La documentación no explica SPF, DKIM ni DMARC. |
| B10 (C) | 12 `location.reload()`; el panel de métricas no cancela la petición anterior al cambiar de rango. |
| B11 (C) | Sin paginación en historial del paciente, recetas del médico y detalle de paciente. |

## 4. Los 30 puntos de rendimiento

| Punto | Decisión | Motivo |
|---|---|---|
| 1 Skeletons | Solo en dashboard y agenda | El resto llega ya pintado desde el servidor. |
| 2 WebP/AVIF | **Descartar** | No hay fotos; solo iconos pequeños que el navegador y la PWA piden en PNG/SVG. Como mucho, recomprimir. |
| 3 Deduplicar y no recargar | Parcial | Actualizar el DOM y cancelar en el dashboard. No vi llamadas duplicadas. |
| 4 Debounce | **Descartar** | Los filtros son formularios GET que se envían a mano; no hay búsqueda en vivo. |
| 5 Paginación | Hacer | B11 y M9. Bajar el máximo de 500 a 200 (1.5 MB de HTML). Cursor solo en bitácora si hace falta. |
| 6 Caché larga | Hacer | B7. |
| 7 Cola | Hacer | M4 y M5. |
| 8 N+1 y contador | Parcial | No hay N+1 en páginas. Sí bucles en los recordatorios. `SembradorDemo` tarda 0.5 s una vez al día: no tocar. |
| 9 Compresión | Parcial | Vercel ya usa Brotli; añadir `mod_deflate` para XAMPP. |
| 10 Redis | **Descartar** | Consultas de milisegundos; el limitador en base basta. Añade un proveedor y secretos. |
| 11 Dependencias | **Descartar** | Las 5 directas se usan; `nyholm/psr7` lo requiere `Psr18Client`. |
| 12 Timeouts | Hacer con HIBP | SMTP ya tiene; en push añadir duración máxima y sin redirecciones. |
| 13 IA | **No aplica** | No propongo funciones de IA. |
| 14 Optimista | Solo marcar toma | Cancelar y confirmar envían correos y conviene esperar la respuesta. |
| 15 Paralelo | **Descartar** | No hay pantallas que encadenen varias APIs. |
| 16 Índices | Sin índices nuevos por ahora | Ver 2.3: el problema es la forma de la consulta. |
| 17 OpenTelemetry | **Aplazar** | Con este tráfico, basta registrar peticiones lentas con identificador. |
| 18 Región | Hecho | Verificado `pdx1`; documentarlo. |
| 19 SSR | Hecho | Ya es PHP en servidor. |
| 20 Scripts de terceros | Hacer | `defer` y autoalojado. |
| 21 Dividir y minificar JS | Parcial | Ya se carga por página; minificar ahorra poco (15 KB gzip en total). |
| 22 Virtualizar | **Descartar** | Basta con el punto 5. |
| 23 Columnas explícitas | **Descartar** | El único `SELECT *` relevante lee una fila; sin mejora medible. |
| 24 Pool | Hecho | Pooler en modo transacción; no usar conexiones persistentes. |
| 25 Reflows | **Descartar** | TBT 0–20 ms y CLS 0. |
| 26 Service Worker | Hacer | Solo CSS, JS, fuentes e iconos; nunca HTML autenticado ni APIs. |
| 27 Escalado | Hecho | Sesiones en base; `/tmp` solo guarda caché de fuentes del PDF. Documentar. |
| 28 Fuentes propias | Hacer | M8. |
| 29 RUM | Propongo Vercel Speed Insights | Requiere que lo actives y revisar la CSP. |
| 30 Redes lentas y Lighthouse CI | Hacer CI | Las pruebas en teléfonos reales las tienes que hacer tú. |

## 5. Plan por PR

Cada PR lleva pruebas, medición antes y después, documentación, y pasa en MariaDB y PostgreSQL.

| Orden | Rama | Incluye | Esfuerzo |
|---|---|---|---|
| 1 | `fix/acceso-sesiones` | A1, A3, B1, B2, M6 | Bajo |
| 2 | `fix/privacidad-demo` | A2 | Bajo |
| 3 | `feat/seguridad-cabeceras` | M3, M8, B7, `mod_deflate` | Medio |
| 4 | `feat/limites-peticiones` | M2, B3, B4, B5 | Medio |
| 5 | `perf/consultas-paginacion` | M9, B11, contador de consultas | Medio |
| 6 | `feat/cola-trabajos` | M4, M5 (migración en ambos motores) | Alto |
| 7 | `feat/autenticacion` | M7 | Alto |
| 8 | `feat/privacidad-datos` | M1, cifrado con libsodium de motivo, diagnóstico, indicaciones y notas | Alto |
| 9 | `ci/calidad-seguridad` | B8, B9, Lighthouse CI | Medio |
| 10 | `perf/interfaz` | B10, Service Worker, skeletons | Medio |

## 6. Funcionalidad (Bloque 3)

Propuesta basada en mi conocimiento de este tipo de productos; **no hice una comparativa en vivo** con Doctoralia, Jane ni Cal.com. Puedo hacerla antes de este bloque.

| Función | Impacto | Esfuerzo |
|---|---|---|
| Confirmar con un clic desde el recordatorio | Alto | Bajo |
| Exportar a calendario (iCal) | Alto | Bajo |
| Bloqueo de horarios (comida, vacaciones) | Alto | Medio |
| Lista de espera al cancelarse un horario | Alto | Medio (requiere la cola) |
| Métricas de ausentismo | Medio | Bajo |
| Receta con QR verificable | Medio | Medio |
| Videoconsulta por enlace | Medio | Bajo |
| Modo oscuro | Bajo | Medio |
| WhatsApp con plantillas | Alto | Alto (proveedor de pago y alta en Meta) |
| Adjuntos cifrados, sucursales, i18n, API `/api/v1` | Variable | Alto; no los recomiendo ahora |

La reprogramación por el paciente **ya existe**.

## 7. Preguntas antes de implementar

1. **A2:** en la demo, ¿cierro el registro, enmascaro correo y teléfono al administrador de prueba, o lo dejo abierto con un aviso? Recomiendo enmascarar.
2. **Verificación de correo y 2FA:** la demo no envía correos a desconocidos y sus cuentas son compartidas. Recomiendo desactivar ambas en `DEMO_MODE`.
3. **Ramas:** tu texto pide ramas desde `main` con un PR por bloque; antes trabajábamos en `development`. Seguiré tu texto salvo que digas otra cosa.
4. **Cifrado (M1):** necesita una clave nueva en Vercel y en XAMPP; si se pierde, esos textos no se recuperan. ¿La aceptas?
5. **Servicios externos:** Speed Insights requiere que lo actives en tu cuenta. ¿Lo quieres?
6. **Este informe** describe fallos sin corregir de la demo. El repositorio es **público**: no lo he confirmado en git y recomiendo subirlo después de fusionar los PR 1 y 2.
