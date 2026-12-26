# MediAgenda - Sistema de citas médicas

![PHP](https://img.shields.io/badge/php-%23777BB4.svg?style=for-the-badge&logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/mysql-%2300f.svg?style=for-the-badge&logo=mysql&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/postgresql-%23316192.svg?style=for-the-badge&logo=postgresql&logoColor=white)
![JavaScript](https://img.shields.io/badge/javascript-%23323330.svg?style=for-the-badge&logo=javascript&logoColor=%23F7DF1E)
![Bootstrap](https://img.shields.io/badge/bootstrap-%238511FA.svg?style=for-the-badge&logo=bootstrap&logoColor=white)
![Composer](https://img.shields.io/badge/composer-%23885630.svg?style=for-the-badge&logo=composer&logoColor=white)
![Vercel](https://img.shields.io/badge/vercel-%23000000.svg?style=for-the-badge&logo=vercel&logoColor=white)
![Supabase](https://img.shields.io/badge/supabase-%233ECF8E.svg?style=for-the-badge&logo=supabase&logoColor=white)

**MediAgenda** es una plataforma de citas médicas hecha en **PHP puro con programación orientada a objetos** (sin framework). Reúne a pacientes, médicos y la recepción de la clínica: los pacientes agendan y siguen sus citas y medicamentos, los médicos ven su semana y emiten recetas, y la administración gestiona toda la clínica desde un panel.

## 🌐 Demo en vivo

**[mediagenda-demo.vercel.app](https://mediagenda-demo.vercel.app)** — todos los datos son ficticios y se reinician cada día. Como la cuenta de administrador es pública, el panel oculta el correo y el teléfono de quienes se registran.

| Rol | Usuario | Contraseña |
|-----|---------|------------|
| Administrador | `demo.admin` | `Demo2026!` |
| Médico | `demo.doctor` | `Demo2026!` |
| Paciente | `paciente@example.com` | `Demo2026!` |

Está publicada en Vercel (PHP sin servidor) con una base PostgreSQL en Supabase. La guía completa está en [`docs/DESPLIEGUE.md`](docs/DESPLIEGUE.md).

## ✨ Funciones principales

### Pacientes
* **Agenda de citas:** calendario de disponibilidad por médico; agendar, reprogramar y cancelar, y consultar el historial.
* **Recetas:** cada receta que emite un médico se convierte en un tratamiento dentro de la semana del paciente, con PDF descargable.
* **Recordatorios de medicamentos:** vista semanal tipo pastillero con cada toma, recordatorios propios (medicamento, cada N horas, durante N días), marcar cada toma como tomada u omitida y avisos push del navegador a la hora exacta (la app se puede instalar en el teléfono).
* **Mi cuenta:** editar el perfil, cambiar la contraseña, exportar en PDF todos sus datos y eliminar la cuenta.

### Médicos
* **Semana de consultas:** la semana como pastillero (día × mañana / tarde / noche) con todas las citas y la lista por día.
* **Emisión de recetas:** diagnóstico, indicaciones y uno o varios medicamentos con dosis, frecuencia, duración y primera toma. Una vista previa muestra cuántas tomas habrá y a qué horas; al emitir se programan automáticamente.
* **Historial de recetas:** búsqueda por paciente y fechas, con el apego de cada paciente (tomadas u omitidas) y el PDF de cada receta.

### Administración
* **Panel de citas y métricas** con gráficas de operación y desempeño.
* **Gestión del equipo:** médicos, enfermeros, especialidades y consultorios, incluido crear, restablecer y quitar el acceso de cada médico.
* **Directorio de pacientes** con el estado de su cuenta.
* **Bitácora de auditoría (solo lectura)** con exportación a CSV y PDF.

### En toda la plataforma
* **Correos** (PHPMailer): agenda, confirmación y cancelación de citas, recordatorios, recuperación y cambio de contraseña, con cola y reintentos opcionales.
* **Seguridad y privacidad:** límites de peticiones, política de contenido, verificación en dos pasos opcional y control del paciente sobre sus datos (ver [Seguridad](#-seguridad)).
* **Documentos PDF** (Dompdf): reportes de citas, recetas y datos personales del paciente.
* **Sistema de diseño** tipo pastillero semanal, con transiciones, esqueletos de carga y soporte para `prefers-reduced-motion`. Ver [`DESIGN.md`](DESIGN.md).

## 🏗 Arquitectura

* **Capas:** las páginas de `public/` y los endpoints JSON de `api/` delegan en los modelos (`src/Models`), un controlador con las reglas de las citas (`src/Controllers`), utilidades y servicios. Las clases se cargan con el autoload PSR-4 de Composer (`App\` → `src/`).
* **Roles:** administrador, médico y paciente, verificados en cada página y endpoint.
* **Programación exacta de tomas:** al crear un tratamiento se calcula cada toma desde la primera, cada N horas durante toda la duración (por ejemplo, cada 8 h por 7 días = 21 tomas), y se guarda con su hora.
* **Arranque único:** cada entrada carga `config/config.php`, que lee `.env`, configura los errores e inicia una sesión protegida (HttpOnly, SameSite). Las sesiones pueden guardarse en la base para el alojamiento sin servidor.
* **SQL portable:** el mismo código funciona en MySQL/MariaDB y PostgreSQL.
* **API JSON:** las respuestas tienen la forma `{ "status", "message" }` con códigos HTTP correctos; las operaciones que modifican datos exigen token CSRF.

## 🛡 Seguridad

* **Base:** sentencias preparadas, token CSRF en cada cambio, contraseñas y tokens guardados como hash, cookie de sesión HttpOnly y SameSite, y bitácora de solo lectura.
* **Inicio de sesión:** bloqueo progresivo por IP (5 fallos) y por cuenta (10 fallos desde cualquier IP), y campo trampa contra bots. Ver [Acceso a las cuentas](#-acceso-a-las-cuentas).
* **Navegador:** CSP con nonce sin scripts de terceros (las bibliotecas se sirven desde el propio proyecto), `Permissions-Policy`, COOP y CORP.
* **Límites de peticiones**, con respuesta `429`:

  | Acción | Límite |
  |---|---|
  | Agendar, y reprogramar o cancelar como paciente | 30 en 10 minutos |
  | Generar PDF | 10 en 5 minutos |
  | Registro | 3 por hora y por IP |
  | Recuperar contraseña | 5 por hora y por IP, 3 por correo |
  | Cambiar contraseña | 5 en 15 minutos |
  | Aviso push de prueba | 3 en 10 minutos |

* **Entradas y errores:** cuerpo JSON de hasta 64 KB (`413`), identificador `X-Request-Id` en cada respuesta y errores que no muestran detalles internos.
* **Despliegue:** en Vercel un enrutador de lista blanca no sirve el código fuente.
* **Integración continua:** `composer audit`, búsqueda de secretos en el historial (gitleaks), análisis estático y actualizaciones mensuales con Dependabot.

El detalle de los hallazgos que motivaron estas medidas está en [`INFORME-AUDITORIA.md`](INFORME-AUDITORIA.md).

## 🛠 Tecnologías

* **Backend:** PHP 8.2+ (POO) con PDO. No usa Laravel ni otro framework.
* **Base de datos:** MySQL / MariaDB (XAMPP) o PostgreSQL (Supabase).
* **Frontend:** HTML5, CSS3 (variables de diseño sobre Bootstrap 5), JavaScript sin framework, Chart.js y Bootstrap Icons.
* **Dependencias:** Composer (Dompdf, PHPMailer, Web Push).
* **Alojamiento:** Vercel (`vercel-php`, PHP 8.3) y Supabase.

## 📁 Estructura del proyecto

```
booking-system/
├── public/               # Páginas de cada rol, manifiesto PWA y service worker
├── api/                  # Endpoints JSON (citas, recetas, tomas, personal, push, PDF, acceso)
├── src/
│   ├── Controllers/      # Reglas de negocio de las citas
│   ├── Models/           # Acceso a datos con PDO
│   ├── Services/         # Correo, PDF, avisos push, cola, recordatorios y conservación de datos
│   ├── Core/ · Http/     # Conexión PDO, lector de .env, respuestas JSON y sesiones
│   ├── Helpers/          # Validaciones, límites, cifrado, TOTP, paginación y demás utilidades
│   ├── Demo/             # Modo demo y generador de datos ficticios
│   └── views/            # Diseño base, parciales y plantillas PDF
├── config/config.php     # Arranque: .env, errores, cabeceras y sesión protegida
├── database/             # Esquemas MySQL y PostgreSQL, migraciones y datos demo
├── tests/                # Pruebas de integración (Python), de reglas y unitarias (PHP)
├── herramientas/         # Recorte de la fuente de iconos
├── docs/DESPLIEGUE.md    # Guía de despliegue (Vercel + Supabase)
├── DESIGN.md · PRODUCT.md # Sistema de diseño y notas del producto
├── INFORME-AUDITORIA.md  # Auditoría de seguridad y rendimiento
└── vercel.json           # Función PHP, rutas y tareas programadas
```

## 🚀 Instalación local (XAMPP / WAMP)

Requisitos: PHP 8.2+, MySQL o MariaDB 10.4+, Composer y Apache con `mod_rewrite` y `AllowOverride All`.

1. Clona el repositorio en la raíz web (por ejemplo `C:\xampp\htdocs` o `C:\wamp64\www`):
   ```bash
   git clone https://github.com/jp-software-dev/booking-system.git
   ```
2. Instala las dependencias:
   ```bash
   composer install
   ```
3. Crea el archivo de configuración y completa los datos de la base y SMTP:
   ```bash
   cp .env.example .env
   ```
   En desarrollo usa `MAIL_DRIVER=log` para que los correos se escriban en el log de PHP en lugar de enviarse. Ajusta `URL_BASE` a la carpeta donde quedó el proyecto.
4. Crea la base con [`database/schema_mysql.sql`](database/schema_mysql.sql). Para llenarla con datos ficticios (incluidas las tres cuentas de prueba), pon `DEMO_MODE=true` en `.env` y ejecuta `php database/sembrar_demo.php --confirmar` (**borra** la base configurada). Si ya tienes una base, aplica las migraciones indicadas en [`database/README.md`](database/README.md).
5. Abre `http://localhost/<carpeta-del-proyecto>/` en el navegador.

> El volcado original de la base no se versiona porque contiene datos reales.

## ✉️ Correo con Gmail

Gmail no acepta la contraseña normal de la cuenta: necesita una **contraseña de aplicación**.

1. Activa la verificación en dos pasos de la cuenta que enviará los correos.
2. Crea la contraseña en [myaccount.google.com/apppasswords](https://myaccount.google.com/apppasswords) y copia las 16 letras (solo se muestran una vez).
3. Completa el `.env`, sin subirlo al repositorio:

```
MAIL_DRIVER=smtp
SMTP_HOST=smtp.gmail.com
SMTP_PORT=587
SMTP_USER=tu-correo@gmail.com
SMTP_PASS=las16letrassinespacios
SMTP_FROM=tu-correo@gmail.com
ADMIN_EMAIL=tu-correo@gmail.com
```

`ADMIN_EMAIL` recibe el aviso de cada cita nueva; si queda vacío, ese aviso no se envía. El registro no verifica que la dirección sea de quien la escribe, así que la demo publicada solo debe escribir a las direcciones de `MAIL_ALLOWLIST` (separadas por comas). En producción con `DEMO_MODE=true` y la lista vacía no se envía a nadie.

### Cola de correos (opcional)

Con `MAIL_QUEUE=true` las páginas no esperan al servidor SMTP: cada correo se guarda en la tabla `trabajos` y lo envía la misma tarea programada de los recordatorios, con reintentos a 1, 5, 15 y 60 minutos. Los que fallan quedan marcados en la tabla, sin su contenido. Aplica antes `database/migration_cola_trabajos.sql` (o la versión `_pgsql`). **No lo actives sin la tarea programada: no saldría ningún correo.**

## 🔔 Recordatorios de citas y medicamentos

Las citas pendientes o confirmadas se recuerdan 24 horas antes, y cada toma a su hora, por correo y con aviso push. Los correos respetan la preferencia de notificaciones del paciente. Si tu base ya existía, aplica `database/migration_recordatorios_citas.sql` (o la versión `_pgsql`).

El paciente activa los avisos push en «Mi semana» con **Activar avisos** y puede comprobarlos con **Enviar prueba**. En iPhone primero hay que agregar la app a la pantalla de inicio.

* Necesitan las claves `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY` y `VAPID_SUBJECT` en el `.env`, y HTTPS (o `localhost`).
* Una tarea programada los envía cada minuto: en la demo, `pg_cron` de Supabase llama a `api/enviar_recordatorios.php`; en XAMPP, programa `php database/enviar_recordatorios.php`.
* El reinicio diario de la demo borra las suscripciones. Se vuelven a registrar al abrir «Mi semana».

## 🔐 Acceso a las cuentas

* **Sesiones:** terminan a las 12 horas (`SESSION_MAX_HOURS`) aunque se usen sin parar.
* **Contraseñas filtradas:** al crear o cambiar una contraseña se consulta [Have I Been Pwned](https://haveibeenpwned.com/Passwords) enviando solo 5 caracteres de su SHA-1 (`HIBP_CHECK`). Si el servicio no responde, se acepta.
* **Verificación en dos pasos** (`TWO_FACTOR=true`): administradores y médicos la activan en «Seguridad», con cualquier aplicación TOTP y 8 códigos de respaldo.
* **Confirmación de correo** (`EMAIL_VERIFICATION=true`): las cuentas nuevas entran después de abrir el enlace. Necesita que el correo funcione.

Las dos últimas están apagadas por defecto, no se usan en la demo y requieren antes `database/migration_autenticacion.sql` (o `_pgsql`). Si alguien pierde el teléfono y los códigos, un administrador de la base borra su fila de `dos_pasos`.

## 🧾 Privacidad de los datos

* **Acceso y portabilidad:** «Mi cuenta» descarga en PDF el perfil, citas, recetas, tratamientos, tomas, navegadores y actividad.
* **Eliminación de cuenta:** borra contacto, fecha de nacimiento, género, textos clínicos, tratamientos, avisos y los detalles de la bitácora. Las citas y recetas quedan sin identificar.
* **Conservación:** la tarea de recordatorios borra enlaces vencidos e intentos de más de 30 días; la bitácora solo con `RETENCION_BITACORA_DIAS`.
* **Cifrado opcional:** con `DATA_ENCRYPTION_KEY` los textos clínicos nuevos se guardan cifrados (libsodium). Los anteriores se siguen leyendo en claro. **Si pierdes la clave, no se recuperan.**
* **Aviso de privacidad:** `public/privacidad.php`. Es una plantilla: revísala con quien sea responsable de los datos antes de usarla.

## ⚡ Interfaz y rendimiento

* Cambiar el estado de una cita no recarga el panel; el panel de métricas y la agenda muestran esqueletos de carga.
* El Service Worker guarda solo CSS, JS, fuentes e imágenes con versión, nunca páginas ni datos.
* La fuente de iconos incluye solo los que usa la app (de 130 KB a 5.6 KB). Para añadir uno, ver [`public/assets/lib/README.md`](public/assets/lib/README.md).
* El panel y la bitácora paginan de 50 a 200 registros.

Lighthouse 12.8.2 en móvil (red lenta simulada), en `login.php` e `index.php` de la demo:

| Medida | 24/12/2026 (antes) | 26/12/2026 (ahora) |
|---|---|---|
| Rendimiento | 79 / 80 | 99 / 99 |
| LCP | 3.8 s / 3.8 s | 1.80 s / 1.81 s |
| Peso | 261 / 263 KiB | 146 / 147 KiB |

«Antes» es una ejecución por página; «ahora», la mediana de tres.

## ✅ Pruebas automáticas

[`tests/prueba_integracion.py`](tests/prueba_integracion.py) recorre la aplicación: registro, agenda, reprogramación, panel de administración, recuperación de contraseña, recetas, recordatorios, archivos protegidos y modo demo. GitHub Actions ([`.github/workflows/pruebas.yml`](.github/workflows/pruebas.yml)) la ejecuta en cada pull request hacia `main` y en cada push a `development`, con MariaDB 10.4 y PostgreSQL 15 y el mismo punto de entrada que Vercel. Para correrla en tu equipo, la app necesita `TRUST_PROXY=true`, porque los límites se prueban simulando varias IP. [`tests/prueba_reglas.php`](tests/prueba_reglas.php) comprueba contra la base las reglas de citas que no se pueden provocar desde las páginas, incluidas las reservas simultáneas.

Para ejecutarla en local contra una base **desechable** con datos demo (crea y borra registros):

```bash
python tests/prueba_integracion.py --base http://localhost/<carpeta-del-proyecto> --log <ruta-del-log-de-php>
```

Otras pruebas cubren la cola de correos, la verificación en dos pasos y de correo, la privacidad y la caché del Service Worker. La CI también ejecuta análisis estático (PHPStan nivel 6), pruebas unitarias (`php tests/prueba_unidades.php`), búsqueda de secretos (gitleaks) y Lighthouse móvil, que solo avisa. Dependabot propone las actualizaciones cada mes.

## 🌿 Ramas

| Rama | Uso |
|------|-----|
| `main` | Principal. Se publica en producción. |
| `development` | Trabajo diario. Genera vistas previas en Vercel y se integra a `main` con un pull request. |

## 🔭 Posible evolución

Migrar a **Laravel** es una opción a futuro. Hoy el proyecto no lo usa.
