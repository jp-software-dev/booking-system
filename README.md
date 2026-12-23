# MediAgenda - Medical Appointment System

![PHP](https://img.shields.io/badge/php-%23777BB4.svg?style=for-the-badge&logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/mysql-%2300f.svg?style=for-the-badge&logo=mysql&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/postgresql-%23316192.svg?style=for-the-badge&logo=postgresql&logoColor=white)
![JavaScript](https://img.shields.io/badge/javascript-%23323330.svg?style=for-the-badge&logo=javascript&logoColor=%23F7DF1E)
![Bootstrap](https://img.shields.io/badge/bootstrap-%238511FA.svg?style=for-the-badge&logo=bootstrap&logoColor=white)
![Composer](https://img.shields.io/badge/composer-%23885630.svg?style=for-the-badge&logo=composer&logoColor=white)
![Vercel](https://img.shields.io/badge/vercel-%23000000.svg?style=for-the-badge&logo=vercel&logoColor=white)
![Supabase](https://img.shields.io/badge/supabase-%233ECF8E.svg?style=for-the-badge&logo=supabase&logoColor=white)

**MediAgenda** is a medical appointment platform built in **plain PHP with object-oriented programming** (no framework). It brings together patients, doctors and the clinic's front desk: patients book and follow their appointments and medications, doctors see their week and issue prescriptions, and the administration manages the whole clinic from a dashboard.

## 🌐 Live demo

**[mediagenda-demo.vercel.app](https://mediagenda-demo.vercel.app)** — all data is fictional and resets every day.

| Role | User | Password |
|-----|---------|------------|
| Administrator | `demo.admin` | `Demo2026!` |
| Doctor | `demo.doctor` | `Demo2026!` |
| Patient | `paciente@example.com` | `Demo2026!` |

It is published on Vercel (serverless PHP) with a PostgreSQL database on Supabase. The full guide is in [`docs/DESPLIEGUE.md`](docs/DESPLIEGUE.md).

## ✨ Key features

### Patients
* **Appointment booking:** availability calendar per doctor; book, reschedule and cancel, and review the history.
* **Prescriptions:** every prescription a doctor issues becomes a treatment in the patient's week, with a downloadable PDF.
* **Medication reminders:** a weekly pill-organizer view with every dose, personal reminders (medication, every N hours, for N days), marking each dose as taken or skipped, and browser push notifications at the exact time (the app can be installed on the phone).
* **My account:** edit the profile, change the password, export your data as a PDF and delete the account.

### Doctors
* **Consultation week:** the week as a pill organizer (day × morning / afternoon / night) with all appointments and the list per day.
* **Prescription issuing:** diagnosis, instructions and one or more medications with dose, frequency, duration and first dose. A preview shows how many doses there will be and at what times; when issued they are scheduled automatically.
* **Prescription history:** search by patient and dates, with each patient's adherence (taken or skipped) and the PDF of each prescription.

### Administration
* **Appointment dashboard and metrics** with operations and performance charts.
* **Team management:** doctors, nurses, specialties and offices, including creating, resetting and removing each doctor's access.
* **Patient directory** with the status of their account.
* **Audit log (read-only)** with CSV and PDF export.

### Across the platform
* **Emails** (PHPMailer): appointment booking, confirmation and cancellation, password recovery and change.
* **PDF documents** (Dompdf): appointment reports, prescriptions and the patient's personal data.
* **Design system** based on the weekly pill organizer, with transitions, loading skeletons and `prefers-reduced-motion` support. See [`DESIGN.md`](DESIGN.md).

## 🏗 Architecture

* **Layers:** the pages in `public/` and the JSON endpoints in `api/` delegate to the models (`src/Models`), a controller with the appointment rules (`src/Controllers`), utilities and services. Classes are loaded with Composer's PSR-4 autoload (`App\` → `src/`).
* **Roles:** administrator, doctor and patient, verified on every page and endpoint.
* **Exact dose scheduling:** when a treatment is created, each dose is calculated from the first one, every N hours for the whole duration (for example, every 8 h for 7 days = 21 doses), and stored with its time.
* **Single bootstrap:** every entry point loads `config/config.php`, which reads `.env`, configures errors and starts a protected session (HttpOnly, SameSite). Sessions can be stored in the database for serverless hosting.
* **Portable SQL:** the same code works on MySQL/MariaDB and PostgreSQL.
* **JSON API:** responses have the shape `{ "status", "message" }` with proper HTTP codes; operations that modify data require a CSRF token.
* **Security:** prepared statements, CSRF protection, progressive login attempt limits, honeypot fields, encrypted single-use tokens, an audit log and an allowlist router on Vercel that does not serve the source code.

## 🛠 Tech stack

* **Backend:** PHP 8.2+ (OOP) with PDO. It does not use Laravel or any other framework.
* **Database:** MySQL / MariaDB (XAMPP) or PostgreSQL (Supabase).
* **Frontend:** HTML5, CSS3 (design variables on top of Bootstrap 5), vanilla JavaScript, Chart.js and Bootstrap Icons.
* **Dependencies:** Composer (Dompdf, PHPMailer, Web Push).
* **Hosting:** Vercel (`vercel-php`, PHP 8.3) and Supabase.

## 📁 Project structure

```
booking-system/
├── public/               # Pages for each role, PWA manifest and service worker
├── api/                  # JSON endpoints (appointments, prescriptions, doses, staff, push, PDF, access)
├── src/
│   ├── Controllers/      # Appointment business rules
│   ├── Models/           # Data access with PDO
│   ├── Services/         # Email, PDF and push notifications
│   ├── Core/ · Http/     # PDO connection, .env reader, JSON responses and sessions
│   ├── Helpers/          # Shared utilities
│   ├── Demo/             # Demo mode and fictional data generator
│   └── views/            # Base layout, partials and PDF templates
├── config/config.php     # Bootstrap: .env, errors and protected session
├── database/             # MySQL and PostgreSQL schemas, migrations and demo data
├── tests/                # End-to-end integration test (Python)
├── docs/DESPLIEGUE.md    # Deployment guide (Vercel + Supabase)
├── DESIGN.md · PRODUCT.md # Design system and product notes
└── vercel.json           # PHP function, routes and scheduled jobs
```

## 🚀 Local installation (XAMPP / WAMP)

Requirements: PHP 8.2+, MySQL or MariaDB 10.4+, Composer and Apache with `mod_rewrite` and `AllowOverride All`.

1. Clone the repository into the web root (for example `C:\xampp\htdocs` or `C:\wamp64\www`):
   ```bash
   git clone https://github.com/jp-software-dev/booking-system.git
   ```
2. Install the dependencies:
   ```bash
   composer install
   ```
3. Create the configuration file and fill in the database and SMTP details:
   ```bash
   cp .env.example .env
   ```
   In development use `MAIL_DRIVER=log` so emails are written to the PHP log instead of being sent. Adjust `URL_BASE` to the folder where the project ended up.
4. Create the database with [`database/schema_mysql.sql`](database/schema_mysql.sql). To fill it with fictional data (including the three test accounts), set `DEMO_MODE=true` in `.env` and run `php database/sembrar_demo.php --confirmar` (it **erases** the configured database). If you already have a database, apply the migrations listed in [`database/README.md`](database/README.md).
5. Open `http://localhost/<project-folder>/` in the browser.

> The original database dump is not versioned because it contains real data.

## ✉️ Email with Gmail

Gmail does not accept the account's normal password: it needs an **app password**.

1. Turn on two-step verification for the account that will send the emails.
2. Create the password at [myaccount.google.com/apppasswords](https://myaccount.google.com/apppasswords) and copy the 16 letters (shown only once).
3. Fill in `.env`, without committing it to the repository:

```
MAIL_DRIVER=smtp
SMTP_HOST=smtp.gmail.com
SMTP_PORT=587
SMTP_USER=your-email@gmail.com
SMTP_PASS=the16letterswithoutspaces
SMTP_FROM=your-email@gmail.com
ADMIN_EMAIL=your-email@gmail.com
```

`ADMIN_EMAIL` receives the notice of every new appointment; if left empty, that notice is not sent. Sign-up does not verify that the address belongs to whoever typed it, so the published demo should only write to the addresses in `MAIL_ALLOWLIST` (comma-separated). In production with `DEMO_MODE=true` and an empty list, nothing is sent to anyone.

## 🔔 Appointment and medication reminders

Pending or confirmed appointments are reminded 24 hours ahead, and every dose at its time, by email and push notification. Emails respect the patient's notification preference. If your database already existed, apply `database/migration_recordatorios_citas.sql` (or the `_pgsql` version).

The patient turns on push notifications in "My week" with **Enable notifications** and can check them with **Send test**. On iPhone the app must first be added to the home screen.

* They need the `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY` and `VAPID_SUBJECT` keys in `.env`, and HTTPS (or `localhost`).
* A scheduled job sends them every minute: in the demo, Supabase's `pg_cron` calls `api/enviar_recordatorios.php`; on XAMPP, schedule `php database/enviar_recordatorios.php`.
* The demo's daily reset deletes the subscriptions. They are registered again when "My week" is opened.

## ✅ Automated tests

[`tests/prueba_integracion.py`](tests/prueba_integracion.py) walks through the application: sign-up, booking, rescheduling, admin dashboard, password recovery, prescriptions, reminders, protected files and demo mode. GitHub Actions ([`.github/workflows/pruebas.yml`](.github/workflows/pruebas.yml)) runs it on every pull request to `main` and on every push to `development`, with MariaDB 10.4 and PostgreSQL 15 and the same entry point as Vercel.

To run it locally against a **disposable** database with demo data (it creates and deletes records):

```bash
python tests/prueba_integracion.py --base http://localhost/<project-folder> --log <path-to-the-php-log>
```

## 🌿 Branches

| Branch | Use |
|------|-----|
| `main` | Main. Published to production. |
| `development` | Day-to-day work. Generates previews on Vercel and is merged into `main` with a pull request. |

## 🔭 Possible evolution

Migrating to **Laravel** is a future option. Today the project does not use it.
