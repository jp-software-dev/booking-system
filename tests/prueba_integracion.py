"""
PRUEBAS DE INTEGRACIÓN DE MEDIAGENDA

Recorre la aplicación como lo haría un usuario: registro, inicio de sesión,
agenda, reprogramación, cancelación, perfil, exportación de datos, recuperación
de contraseña, panel de administración, archivos protegidos, modo demo, recetas
del médico, recordatorios y tomas del paciente, accesos de médicos y bitácora.

Requisitos de la base de datos: datos de demostración recién generados
(php database/sembrar_demo.php --confirmar) y DEMO_MODE=true.

Uso:
    python tests/prueba_integracion.py --base http://127.0.0.1:8000 --log /ruta/php.log

    --base  URL donde corre la aplicación (sin "/" final).
    La app debe correr con TRUST_PROXY=true: los límites de intentos se prueban
    simulando varias IP con la cabecera X-Real-IP.

    --log   Log de PHP donde MAIL_DRIVER=log escribe los correos. Sin él se omite
            la parte de recuperación de contraseña que necesita leer el correo.

Solo usa la biblioteca estándar de Python. Termina con código 1 si alguna prueba falla.
¡Crea y borra registros! Nunca la ejecutes contra una base real.
"""

import argparse
import datetime as dt
import http.cookiejar
import json
import re
import sys
import time
import urllib.error
import urllib.request
import uuid

parametros = argparse.ArgumentParser(description="Pruebas de integración de MediAgenda")
parametros.add_argument("--base", required=True, help="URL base de la aplicación")
parametros.add_argument("--log", help="Log de PHP con los correos en modo log")
ARGS = parametros.parse_args()
BASE = ARGS.base.rstrip("/")

PASSWORD_DEMO = "Demo2026!"
resultados = []


# === UTILIDADES ===

def check(nombre, condicion, detalle=""):
    """Registra el resultado de una prueba y lo imprime."""
    resultados.append((nombre, bool(condicion)))
    print(("OK    " if condicion else "FALLA ") + nombre + ("" if condicion else f"  -> {detalle}"))


def sin_errores_php(texto):
    """True si la página no muestra avisos ni errores de PHP."""
    return not re.search(r"(Fatal error|Warning:|Notice:|Deprecated:|Uncaught|Parse error)", texto)


def proximo(dia_semana, semanas=1):
    """Fecha (AAAA-MM-DD) del próximo día de la semana (0 = lunes) dentro de 'semanas' semanas."""
    hoy = dt.date.today()
    dia = hoy + dt.timedelta(days=(dia_semana - hoy.weekday()) % 7 + 7 * semanas)
    return dia.isoformat()


def ahora_app():
    """Fecha y hora actual en la zona de la aplicación (America/Mexico_City)."""
    try:
        from zoneinfo import ZoneInfo
        return dt.datetime.now(ZoneInfo("America/Mexico_City")).replace(tzinfo=None)
    except Exception:  # Sin base de zonas horarias (p. ej. Windows sin tzdata): hora local.
        return dt.datetime.now()


def leer_log():
    """Contenido actual del log de PHP (vacío si no se indicó)."""
    if not ARGS.log:
        return ""
    try:
        with open(ARGS.log, encoding="utf-8", errors="replace") as archivo:
            return archivo.read()
    except FileNotFoundError:
        return ""


class Cliente:
    """Navegador mínimo: conserva cookies y el token CSRF de la última página."""

    def __init__(self):
        self.abridor = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.csrf = ""
        self.ultimas_cabeceras = {}

    def pedir(self, ruta, datos=None, metodo=None, cabeceras=None, multipart=None):
        """Hace una petición y devuelve (código, cuerpo en bytes)."""
        h = dict(cabeceras or {})
        cuerpo = None
        if multipart is not None:
            limite = uuid.uuid4().hex
            partes = [f'--{limite}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n' for k, v in multipart.items()]
            cuerpo = ("".join(partes) + f"--{limite}--\r\n").encode()
            h["Content-Type"] = f"multipart/form-data; boundary={limite}"
        elif datos is not None:
            cuerpo = json.dumps(datos).encode()
            h["Content-Type"] = "application/json"

        peticion = urllib.request.Request(BASE + ruta, data=cuerpo, headers=h, method=metodo)
        try:
            respuesta = self.abridor.open(peticion)
            codigo, contenido, self.ultimas_cabeceras = respuesta.status, respuesta.read(), respuesta.headers
        except urllib.error.HTTPError as e:
            codigo, contenido, self.ultimas_cabeceras = e.code, e.read(), e.headers
        return codigo, contenido

    def pagina(self, ruta):
        """Abre una página y guarda su token CSRF."""
        codigo, contenido = self.pedir(ruta)
        texto = contenido.decode("utf-8", "replace")
        token = re.search(r'name="csrf-token" content="([^"]+)"', texto)
        if token:
            self.csrf = token.group(1)
        return codigo, texto

    def api(self, endpoint, datos=None, csrf=True, metodo=None):
        """Llama a un endpoint de /api y decodifica el JSON."""
        cabeceras = {"X-CSRF-Token": self.csrf} if csrf else {}
        codigo, contenido = self.pedir("/api/" + endpoint, datos, metodo, cabeceras)
        try:
            return codigo, json.loads(contenido)
        except ValueError:
            return codigo, {"_crudo": contenido[:300]}


# === CABECERAS DE SEGURIDAD ===
cab = Cliente()
codigo, html = cab.pagina("/public/login.php")
csp = cab.ultimas_cabeceras.get("Content-Security-Policy", "")
nonce = re.search(r"script-src 'self' 'nonce-([^']+)'", csp)
check("las páginas envían CSP con nonce", nonce is not None and "object-src 'none'" in csp, csp)
check("los scripts en línea llevan el nonce de la respuesta",
      nonce is not None and f'<script nonce="{nonce.group(1)}">' in html and "<script>" not in html)
check("sin recursos de terceros", not re.search(r'(src|href)="https?://(cdn\.|fonts\.)', html))
for cabecera in ["Permissions-Policy", "Cross-Origin-Opener-Policy", "Cross-Origin-Resource-Policy", "X-Content-Type-Options"]:
    check(f"cabecera {cabecera}", cabecera in cab.ultimas_cabeceras, list(cab.ultimas_cabeceras))
check("no se anuncia la versión de PHP", "X-Powered-By" not in cab.ultimas_cabeceras)
codigo, html = cab.pagina("/public/registro.php")
check("sin manejadores ni etiquetas sin nonce en registro", "<style>" not in html and "<script>" not in html)

# === PACIENTE NUEVO ===
p = Cliente()
codigo, html = p.pagina("/public/registro.php")
check("registro.php carga", codigo == 200 and sin_errores_php(html), codigo)

email = f"prueba+ci{int(time.time())}@example.com"
password = "ClaveSegura123"
codigo, cuerpo = p.pedir("/api/auth_registro.php", cabeceras={"X-CSRF-Token": p.csrf}, multipart=dict(
    nombre="Prueba", apellido_paterno="Integracion", apellido_materno="", email=email, telefono="5512345678",
    fecha_nacimiento="1990-05-05", genero="Otro", password=password, confirm_password=password, sitio_web=""))
check("registro con correo con '+'", codigo == 200 and b'"success"' in cuerpo, cuerpo[:200])
cookie = p.ultimas_cabeceras.get("Set-Cookie", "")
check("cookie de sesión con HttpOnly y SameSite=Lax", "HttpOnly" in cookie and "SameSite=Lax" in cookie, cookie)

# Registrar otra vez el mismo correo: la respuesta no dice que la cuenta existe.
repetido = Cliente()
repetido.pagina("/public/registro.php")
codigo, cuerpo = repetido.pedir("/api/auth_registro.php", cabeceras={"X-CSRF-Token": repetido.csrf}, multipart=dict(
    nombre="Prueba", apellido_paterno="Integracion", apellido_materno="", email=email, telefono="5512345678",
    fecha_nacimiento="1990-05-05", genero="Otro", password=password, confirm_password=password, sitio_web=""))
check("correo repetido: mensaje genérico", codigo == 400 and "registrado" not in cuerpo.decode("utf-8", "replace"), (codigo, cuerpo[:200]))

p = Cliente()
p.pagina("/public/login.php")
codigo, r = p.api("auth.php", {"usuario": email, "password": password, "sitio_web": ""})
check("login con correo con '+'", codigo == 200 and r.get("status") == "success", r)
codigo, r = p.api("auth.php", {"usuario": email, "password": password}, csrf=False)
check("login sin CSRF -> 403", codigo == 403, (codigo, r))
bot = Cliente()
bot.pagina("/public/login.php")
codigo, r = bot.api("auth.php", {"usuario": email, "password": password, "sitio_web": "http://spam"})
check("honeypot en login -> 401", codigo == 401, (codigo, r))

for ruta in ["/public/index.php", "/public/agenda.php", "/public/historial.php", "/public/cuenta.php", "/public/contacto.php"]:
    codigo, html = p.pagina(ruta)
    check(f"paciente: {ruta} carga sin errores", codigo == 200 and sin_errores_php(html), codigo)

codigo, html = p.pagina("/public/agenda.php")
medicos = re.findall(r'<option value="(\d+)" data-consultorio=', html)
check("agenda lista médicos con consultorio", len(medicos) > 0, len(medicos))

codigo, ocupados = p.api("get_citas.php", csrf=False)
check("get_citas devuelve id_doctor, fecha y hora",
      isinstance(ocupados, list) and (not ocupados or {"id_doctor", "fecha", "hora"} <= set(ocupados[0])), str(ocupados)[:150])

# Busca un horario libre (lunes dentro de 2 semanas) con el primer médico.
id_cita, hora_cita, r = None, None, {}
fecha = proximo(0, 2)
for hora in ["10:00", "10:30", "11:00", "11:30", "12:00", "12:30", "13:00"]:
    codigo, r = p.api("create_cita.php", {"id_doctor": medicos[0], "fecha_cita": fecha, "hora_inicio": hora, "motivo": "Prueba automática"})
    if r.get("status") == "success":
        id_cita, hora_cita = r.get("id_cita"), hora
        break
check("paciente agenda una cita", id_cita is not None, r)
codigo, r = p.api("create_cita.php", {"id_doctor": medicos[0], "fecha_cita": fecha, "hora_inicio": hora_cita, "motivo": "dup"})
check("mismo horario otra vez -> 409", codigo == 409, (codigo, r))
codigo, r = p.api("create_cita.php", {"id_doctor": medicos[0], "fecha_cita": "2020-01-06", "hora_inicio": "10:00"})
check("fecha pasada rechazada", codigo == 400, r)
codigo, r = p.api("create_cita.php", {"id_doctor": medicos[0], "fecha_cita": proximo(6, 2), "hora_inicio": "10:00"})
check("domingo rechazado", codigo == 400, r)
codigo, r = p.api("create_cita.php", {"id_doctor": medicos[0], "fecha_cita": fecha, "hora_inicio": "10:15"})
check("hora fuera de la rejilla rechazada", codigo == 400, r)

codigo, ocupados = p.api("get_citas.php", csrf=False)
claves = {(o["id_doctor"], o["fecha"], o["hora"]) for o in ocupados}
check("get_citas incluye la cita nueva con su médico", (int(medicos[0]), fecha, hora_cita) in claves)

codigo, r = p.api("update_cita_user.php", {"id_cita": id_cita, "fecha_cita": fecha, "hora_inicio": "14:00", "motivo": "Reprogramada"})
check("paciente reprograma su cita", r.get("status") == "success", r)
codigo, r = p.api("cancel_cita_user.php", {"id_cita": id_cita})
check("paciente cancela su cita", r.get("status") == "success", r)
codigo, r = p.api("cancel_cita_user.php", {"id_cita": id_cita})
check("cancelar dos veces -> 409", codigo == 409, (codigo, r))
codigo, r = p.api("cancel_cita_user.php", {"id_cita": 1})
check("cancelar cita ajena -> 404", codigo == 404, (codigo, r))

nuevo_email = email.replace("@", ".nuevo@")
perfil = {"nombre": "Prueba", "apellido_paterno": "Integracion", "apellido_materno": "", "telefono": "5512345678", "email": nuevo_email}
codigo, r = p.api("update_perfil.php", perfil)
check("cambiar correo sin contraseña -> rechazado", r.get("status") == "error", r)
codigo, r = p.api("update_perfil.php", {**perfil, "password_actual": password})
check("cambiar correo con contraseña", r.get("status") == "success", r)
email = nuevo_email

codigo, cuerpo = p.pedir("/api/exportar_datos_paciente.php")
check("exportar datos en PDF", codigo == 200 and cuerpo[:4] == b"%PDF", cuerpo[:20])
codigo, cuerpo = p.pedir("/api/exportar_datos_paciente.php?formato=json")
check("el formato JSON ya no existe: se entrega el PDF", codigo == 200 and cuerpo[:4] == b"%PDF" and b"historial_citas" not in cuerpo, cuerpo[:20])
codigo, r = p.api("update_status.php", {"id_cita": 1, "estado": "Confirmada"})
check("paciente no puede usar endpoint de admin -> 403", codigo == 403, (codigo, r))

# === LÍMITE DE INTENTOS DE LOGIN ===
def intentar(cliente, ip, usuario, clave):
    """Intenta entrar como si la petición viniera de la IP indicada."""
    codigo, _ = cliente.pedir("/api/auth.php", {"usuario": usuario, "password": clave},
                              cabeceras={"X-CSRF-Token": cliente.csrf, "X-Real-IP": ip})
    return codigo


def cliente_login():
    cliente = Cliente()
    cliente.pagina("/public/login.php")
    return cliente


# Un acierto con otra cuenta no borra los fallos de la IP.
atacante, propio = cliente_login(), cliente_login()
fallos = [intentar(atacante, "203.0.113.10", "demo.doctor", "incorrecta") for _ in range(4)]
acierto = intentar(propio, "203.0.113.10", "paciente@example.com", PASSWORD_DEMO)
quinto = intentar(atacante, "203.0.113.10", "demo.doctor", "incorrecta")
sexto = intentar(atacante, "203.0.113.10", "demo.doctor", "incorrecta")
check("un login correcto no reinicia los fallos de la IP",
      fallos == [401] * 4 and acierto == 200 and quinto == 401 and sexto == 429, (fallos, acierto, quinto, sexto))

# Los aciertos no gastan intentos.
aciertos = [intentar(cliente_login(), "203.0.113.11", "paciente@example.com", PASSWORD_DEMO) for _ in range(7)]
check("los logins correctos no consumen el límite de la IP", aciertos == [200] * 7, aciertos)

# Intentos repartidos entre varias IP contra la misma cuenta.
objetivo = f"ci.objetivo{int(time.time())}"
repartidos = [intentar(atacante, f"203.0.113.{20 + i}", objetivo, "incorrecta") for i in range(11)]
check("11 fallos contra una cuenta desde IP distintas -> 429", repartidos == [401] * 10 + [429], repartidos)

# === RECUPERACIÓN DE CONTRASEÑA (necesita el log de PHP) ===
rec = Cliente()
rec.pagina("/public/recuperar.php")
tam_log = len(leer_log())
codigo, r = rec.api("recuperar.php", {"email": email})
check("solicitar recuperación", r.get("status") == "success", r)

if ARGS.log:
    time.sleep(0.5)
    token = re.search(r"restablecer\.php\?token=([0-9a-f]{64})", leer_log()[tam_log:])
    check("correo de recuperación escrito en el log", token is not None, leer_log()[-300:])
    if token:
        codigo, html = rec.pagina("/public/restablecer.php?token=" + token.group(1))
        check("restablecer.php muestra el formulario", codigo == 200 and "formRestablecer" in html, codigo)
        abierta = Cliente()
        abierta.pagina("/public/login.php")
        codigo, r = abierta.api("auth.php", {"usuario": email, "password": password})
        check("segunda sesión abierta antes de restablecer", r.get("status") == "success", r)
        password = "OtraClave456"
        codigo, r = rec.api("restablecer.php", {"token": token.group(1), "password": password})
        check("restablecer contraseña", r.get("status") == "success", r)
        codigo, r = abierta.api("get_citas.php", metodo="GET")
        check("la sesión anterior se cierra al restablecer -> 401", codigo == 401, (codigo, r))
        codigo, r = rec.api("restablecer.php", {"token": token.group(1), "password": "Reuso12345"})
        check("token usado dos veces -> rechazado", r.get("status") == "error", r)
        nuevo = Cliente()
        nuevo.pagina("/public/login.php")
        codigo, r = nuevo.api("auth.php", {"usuario": email, "password": password})
        check("login con la contraseña nueva", r.get("status") == "success", r)
else:
    print("(sin --log: se omite la lectura del correo de recuperación)")

# === ADMINISTRADOR ===
a = Cliente()
a.pagina("/public/login.php")
codigo, r = a.api("auth.php", {"usuario": "demo.admin", "password": PASSWORD_DEMO})
check("login de administrador", r.get("status") == "success" and r.get("redirect") == "admin.php", r)

for ruta in ["/public/admin.php", "/public/admin.php?estado=Pendiente&paciente=a", "/public/admin_dashboard.php",
             "/public/admin_historial.php", "/public/admin_historial.php?page=3&per_page=100",
             "/public/admin_consultorios.php", "/public/admin_equipo.php", "/public/admin_pacientes.php",
             "/public/admin_pacientes.php?q=a&estado_cuenta=activa", "/public/admin_pacientes.php?ver=1",
             "/public/admin_bitacora.php", "/public/admin_bitacora.php?usuario=admin&desde=2026-01-01", "/public/agenda.php"]:
    codigo, html = a.pagina(ruta)
    check(f"admin: {ruta} carga sin errores", codigo == 200 and sin_errores_php(html), codigo)

codigo, r = a.api("get_totales.php?rango=30d", csrf=False)
check("dashboard: get_totales", r.get("status") == "success" and "kpis" in r.get("data", {}), str(r)[:200])
codigo, r = a.api("get_totales.php?rango=xx", csrf=False)
check("dashboard: rango inválido -> 400", codigo == 400, codigo)

id_admin = None
fecha2 = proximo(1, 2)
for hora in ["09:00", "09:30", "15:00", "15:30", "16:00"]:
    codigo, r = a.api("create_cita.php", {"email": email, "id_doctor": medicos[0], "fecha_cita": fecha2, "hora_inicio": hora, "motivo": "Alta por admin"})
    if r.get("status") == "success":
        id_admin = r["id_cita"]
        break
check("admin agenda a nombre de un paciente", id_admin is not None, r)
codigo, r = a.api("update_status.php", {"id_cita": id_admin, "estado": "Confirmada"})
check("admin confirma la cita", r.get("status") == "success", r)
codigo, r = a.api("update_status.php", {"id_cita": id_admin, "estado": "Confirmada"})
check("mismo estado otra vez no da 'no encontrada'", r.get("status") == "success", r)
# Una hora libre depende de las citas sembradas ese día: se prueban varias.
for hora in ["17:00", "17:30", "18:00", "18:30", "19:00", "19:30"]:
    codigo, r = a.api("update_cita_admin.php", {"id_cita": id_admin, "fecha_cita": fecha2, "hora_inicio": hora})
    if r.get("status") == "success":
        break
check("admin reprograma la cita", r.get("status") == "success", r)
codigo, cuerpo = a.pedir(f"/api/generar_pdf.php?id_cita={id_admin}")
check("PDF del panel", codigo == 200 and cuerpo[:4] == b"%PDF", cuerpo[:30])
codigo, r = a.api("delete_cita.php", {"id_cita": id_admin})
check("admin elimina la cita", r.get("status") == "success", r)

codigo, r = a.api("add_personal.php", {"tipo": "enfermero", "nombre": "Enfermero", "apellido_paterno": "Prueba", "turno": "Nocturno", "id_consultorio": ""})
check("alta de enfermero", r.get("status") == "success", r)
codigo, html = a.pagina("/public/admin_equipo.php")
ids = re.findall(r'data-baja-personal\s+data-id="(\d+)" data-tipo="enfermero" data-nombre="Enfermero Prueba"', html)
check("el enfermero aparece en el equipo", len(ids) > 0)
if ids:
    codigo, r = a.api("update_personal.php", {"id": ids[-1], "tipo": "enfermero", "nombre": "Enfermero", "apellido_paterno": "Editado", "turno": "Matutino", "id_consultorio": ""})
    check("edición de enfermero", r.get("status") == "success", r)
    codigo, r = a.api("delete_personal.php", {"id": ids[-1], "tipo": "Enfermero"})
    check("baja de enfermero", r.get("status") == "success", r)
codigo, r = a.api("delete_personal.php", {"id": 0, "tipo": "xyz"})
check("baja con tipo inválido -> 400", codigo == 400, (codigo, r))

# === ARCHIVOS INTERNOS (403 en Apache, 404 con el enrutador de Vercel) ===
anonimo = Cliente()
for ruta in ["/.git/HEAD", "/.env", "/vendor/autoload.php", "/composer.json", "/src/funciones.php",
             "/config/config.php", "/database/schema_mysql.sql", "/tests/prueba_integracion.py", "/api/vercel.php"]:
    codigo, _ = anonimo.pedir(ruta)
    check(f"bloqueado {ruta}", codigo in (403, 404), codigo)
codigo, _ = anonimo.pedir("/public/login")
check("URL sin extensión /public/login", codigo == 200, codigo)
codigo, _ = anonimo.api("get_citas.php", csrf=False)
check("get_citas sin sesión -> 401", codigo == 401, codigo)
codigo, _ = anonimo.pedir("/")
check("la raíz del sitio abre la aplicación", codigo == 200, codigo)

# === MODO DEMO ===
d = Cliente()
codigo, html = d.pagina("/public/login.php")
check("login muestra las cuentas de prueba", "Cuentas de prueba" in html and "demo.admin" in html, codigo)
check("aviso de demo en las páginas", "datos son ficticios" in html)
codigo, html = d.pagina("/public/registro.php")
check("registro pide datos ficticios en modo demo", "Usa datos ficticios" in html, codigo)
codigo, r = d.api("auth.php", {"usuario": "paciente@example.com", "password": PASSWORD_DEMO})
check("login del paciente de prueba", r.get("status") == "success" and r.get("redirect") == "tratamientos.php", r)
codigo, r = d.api("update_perfil.php", {"nombre": "Hackeado", "apellido_paterno": "X", "apellido_materno": "", "telefono": "5500000000", "email": "paciente@example.com"})
check("demo: no se cambian los datos del paciente de prueba (403)", codigo == 403 and r.get("status") == "error", (codigo, r))
codigo, r = d.api("update_perfil.php", {"recibir_notificaciones": 1})
check("demo: sí se cambia la preferencia de notificaciones", r.get("status") == "success", r)
codigo, r = d.api("solicitar_cambio_password.php", {"password_actual": PASSWORD_DEMO, "password_nueva": "OtraClave99", "password_confirmar": "OtraClave99"})
check("demo: no se cambia la contraseña del paciente de prueba (403)", codigo == 403 and r.get("status") == "error", (codigo, r))
codigo, r = d.api("delete_cuenta.php", {"confirmar": True, "password": PASSWORD_DEMO})
check("demo: no se elimina la cuenta de prueba (403)", codigo == 403 and r.get("status") == "error", (codigo, r))
codigo, html = d.pagina("/public/historial.php")
check("historial del paciente de prueba con citas", codigo == 200 and "Reprogramar" in html and "Completada" in html, codigo)
codigo, r = Cliente().api("demo_reset.php", csrf=False)
check("reinicio sin secreto -> 401", codigo == 401, (codigo, r))

# === DEMO: EL PANEL NO EXPONE EL CONTACTO DE QUIEN SE REGISTRA ===
sello = int(time.time())
apellido_oculto = f"Oculto{''.join(chr(ord('a') + int(c)) for c in str(sello))}"
correo_oculto, telefono_oculto = f"visitante{sello}@example.com", "5598765432"
visitante = Cliente()
visitante.pagina("/public/registro.php")
codigo, cuerpo = visitante.pedir("/api/auth_registro.php", cabeceras={"X-CSRF-Token": visitante.csrf}, multipart=dict(
    nombre="Visitante", apellido_paterno=apellido_oculto, apellido_materno="", email=correo_oculto,
    telefono=telefono_oculto, fecha_nacimiento="1990-05-05", genero="Otro", password="ClaveSegura123",
    confirm_password="ClaveSegura123", sitio_web=""))
check("se registra un visitante", codigo == 200 and b'"success"' in cuerpo, cuerpo[:200])

codigo, html = a.pagina("/public/admin_pacientes.php?q=" + apellido_oculto)
ficha = re.search(r'admin_pacientes\.php\?ver=(\d+)', html)
check("demo: el listado encuentra al visitante por nombre", ficha is not None, codigo)
check("demo: el listado oculta su correo y teléfono",
      correo_oculto not in html and telefono_oculto not in html and "v•••@•••" in html, codigo)
codigo, html = a.pagina("/public/admin_pacientes.php?ver=" + (ficha.group(1) if ficha else "0"))
check("demo: la ficha oculta su correo y teléfono",
      apellido_oculto in html and correo_oculto not in html and telefono_oculto not in html, codigo)
codigo, html = a.pagina("/public/admin_pacientes.php?q=" + correo_oculto.split("@")[0])
check("demo: no se le puede buscar por correo", apellido_oculto not in html and "No se encontraron pacientes" in html, codigo)
codigo, html = a.pagina("/public/admin_pacientes.php?q=Demo")
check("demo: el contacto del paciente de prueba sí se ve", "paciente@example.com" in html, codigo)

# === MÉDICO: AGENDA, RECETAS Y PERMISOS ===
doc = Cliente()
doc.pagina("/public/login.php")
codigo, r = doc.api("auth.php", {"usuario": "demo.doctor", "password": PASSWORD_DEMO})
check("login del médico de prueba", r.get("status") == "success" and r.get("redirect") == "doctor.php", r)
for ruta in ["/public/doctor.php", "/public/doctor_recetas.php", "/public/doctor_recetas.php?paciente=a&desde=2026-01-01"]:
    codigo, html = doc.pagina(ruta)
    check(f"médico: {ruta} carga sin errores", codigo == 200 and sin_errores_php(html), codigo)

# Busca una cita sin receta en la semana actual o la anterior.
id_cita_recetar = None
for semana in ["", "?semana=" + (dt.date.today() - dt.timedelta(days=7)).isoformat()]:
    codigo, html = doc.pagina("/public/doctor.php" + semana)
    citas_sin_receta = re.findall(r'data-recetar="(\d+)"', html)
    if citas_sin_receta:
        id_cita_recetar = citas_sin_receta[0]
        break
check("el médico tiene una cita para recetar", id_cita_recetar is not None)

manana = (ahora_app() + dt.timedelta(hours=2)).strftime("%Y-%m-%dT%H:00")
medicamento = {"medicamento": "Amoxicilina", "dosis": "1 cápsula de 500 mg", "frecuencia_horas": 8, "duracion_dias": 7, "fecha_inicio": manana}
codigo, r = doc.api("emitir_receta.php", {"id_cita": id_cita_recetar, "diagnostico": "Prueba", "medicamentos": []})
check("receta sin medicamentos -> rechazada", codigo == 400, (codigo, r))
codigo, r = doc.api("emitir_receta.php", {"id_cita": id_cita_recetar, "diagnostico": "Prueba", "medicamentos": [{**medicamento, "frecuencia_horas": 5}]})
check("frecuencia no permitida -> rechazada", codigo == 400, (codigo, r))
codigo, r = doc.api("emitir_receta.php", {"id_cita": 999999, "diagnostico": "Prueba", "medicamentos": [medicamento]})
check("receta en cita inexistente o ajena -> 404", codigo == 404, (codigo, r))
codigo, r = doc.api("emitir_receta.php", {"id_cita": id_cita_recetar, "diagnostico": "Faringitis aguda", "indicaciones": "Reposo",
                                          "medicamentos": [medicamento, {**medicamento, "medicamento": "Paracetamol", "frecuencia_horas": 6, "duracion_dias": 3}]})
id_receta = r.get("id_receta")
check("el médico emite una receta con dos medicamentos", r.get("status") == "success" and id_receta, r)
codigo, r = doc.api(f"get_receta.php?id_receta={id_receta}", csrf=False)
meds = r.get("receta", {}).get("medicamentos", [])
check("detalle de la receta: 21 y 12 tomas calculadas", [m.get("total_tomas") for m in meds] == [21, 12], [m.get("total_tomas") for m in meds])
codigo, cuerpo = doc.pedir(f"/api/generar_receta_pdf.php?id_receta={id_receta}")
check("receta en PDF", codigo == 200 and cuerpo[:4] == b"%PDF", cuerpo[:20])
codigo, r = doc.api("create_cita.php", {"id_doctor": medicos[0], "fecha_cita": fecha, "hora_inicio": "10:00"})
check("el médico no puede usar endpoints del paciente -> 403", codigo == 403, (codigo, r))

# Un paciente ajeno a la receta no la ve.
# Si se restableció la contraseña, la sesión de "p" se cerró: vuelve a entrar.
p.pagina("/public/login.php")
p.api("auth.php", {"usuario": email, "password": password})
codigo, r = p.api(f"get_receta.php?id_receta={id_receta}", csrf=False)
check("receta ajena -> 404 para otro paciente", codigo == 404, (codigo, r))

# === PACIENTE: MI SEMANA, RECORDATORIOS Y TOMAS ===
codigo, html = d.pagina("/public/tratamientos.php")
check("Mi semana carga con el pastillero", codigo == 200 and sin_errores_php(html) and "compartimento" in html, codigo)
tomas_hoy = re.findall(r'data-marcar-toma="(\d+)"', html)
check("Mi semana muestra tomas de hoy", len(tomas_hoy) > 0, len(tomas_hoy))
codigo, r = d.api("crear_tratamiento.php", {"medicamento": "Vitamina D", "dosis": "1 cápsula", "frecuencia_horas": 24, "duracion_dias": 14,
                                             "fecha_inicio": (ahora_app() - dt.timedelta(minutes=5)).strftime("%Y-%m-%dT%H:%M")})
id_tratamiento = r.get("id_tratamiento")
check("el paciente crea un recordatorio de 14 tomas", r.get("status") == "success" and r.get("total_tomas") == 14, r)
codigo, r = d.api("crear_tratamiento.php", {"medicamento": "X", "dosis": "1", "frecuencia_horas": 24, "duracion_dias": 99, "fecha_inicio": manana})
check("recordatorio inválido -> rechazado", codigo == 400, (codigo, r))

codigo, html = d.pagina("/public/tratamientos.php")
toma_vencida = re.search(r'data-toma="(\d+)"[^>]*>\s*<span class="toma-punto"[^>]*></span>\s*<div class="min-w-0">\s*<div><span class="toma-hora">[^<]*</span> <span class="toma-medicamento fw-bold">Vitamina D', html)
id_toma = toma_vencida.group(1) if toma_vencida else None
codigo, r = d.api("registrar_toma.php", {"id_toma": id_toma, "estado": "Tomada"})
check("marcar una toma como tomada", r.get("status") == "success", r)
codigo, r = d.api("registrar_toma.php", {"id_toma": id_toma, "estado": "Pendiente"})
check("deshacer el registro de una toma", r.get("status") == "success", r)
codigo, r = d.api("registrar_toma.php", {"id_toma": id_toma, "estado": "Robada"})
check("estado de toma inválido -> 400", codigo == 400, (codigo, r))
codigo, r = p.api("registrar_toma.php", {"id_toma": id_toma, "estado": "Tomada"})
check("toma ajena -> 404", codigo == 404, (codigo, r))

for accion in ["pausar", "reanudar", "eliminar"]:
    codigo, r = d.api("actualizar_tratamiento.php", {"id_tratamiento": id_tratamiento, "accion": accion})
    check(f"tratamiento propio: {accion}", r.get("status") == "success", r)
recetados = [i for i, cuerpo in re.findall(r'<article[^>]*data-tratamiento="(\d+)">(.*?)</article>', html, re.S) if "recetado por" in cuerpo]
codigo, r = d.api("actualizar_tratamiento.php", {"id_tratamiento": recetados[0] if recetados else 0, "accion": "eliminar"})
check("no se elimina un medicamento recetado -> 403", codigo in (403, 404) and r.get("status") == "error", (codigo, r))

codigo, r = d.api("push_suscribir.php", {"endpoint": "http://no-es-https", "keys": {"p256dh": "x", "auth": "y"}})
check("suscripción push inválida -> 400", codigo == 400, (codigo, r))
claves = {"p256dh": "AAAA", "auth": "AAAA"}
codigo, r = d.api("push_suscribir.php", {"endpoint": "https://127.0.0.1:9/x", "keys": claves})
check("suscripción push a destino interno -> 400", codigo == 400, (codigo, r))
codigo, r = d.api("push_suscribir.php", {"endpoint": "https://fcm.googleapis.com.atacante.example/x", "keys": claves})
check("suscripción push a dominio que imita al servicio -> 400", codigo == 400, (codigo, r))
codigo, r = d.api("push_suscribir.php", {"endpoint": "https://fcm.googleapis.com/fcm/send/prueba-ci", "keys": claves})
check("suscripción push a un servicio conocido -> 200", codigo == 200, (codigo, r))
d.api("push_desuscribir.php", {"endpoint": "https://fcm.googleapis.com/fcm/send/prueba-ci"})
codigo, r = Cliente().api("enviar_recordatorios.php", csrf=False)
check("envío de recordatorios sin secreto -> 401", codigo == 401, (codigo, r))

# === ADMINISTRACIÓN: ACCESOS DE MÉDICOS Y BITÁCORA ===
codigo, html = a.pagina("/public/admin_equipo.php")
check("el equipo muestra los accesos de los médicos", "data-acceso-doctor" in html and "demo.doctor" in html, codigo)
# El id del médico de prueba se lee de la página: tras varias resiembras ya no es 1.
con_demo = re.search(r'data-acceso-doctor\s+data-id="(\d+)" data-nombre="[^"]*" data-usuario="demo\.doctor"', html)
codigo, r = a.api("gestionar_acceso_doctor.php", {"id_doctor": con_demo.group(1) if con_demo else 1, "accion": "quitar"})
check("demo: no se quita el acceso del médico de prueba (403)", codigo == 403, (codigo, r))
sin_acceso = re.search(r'data-acceso-doctor\s+data-id="(\d+)" data-nombre="[^"]*" data-usuario=""', html)
id_doc = sin_acceso.group(1) if sin_acceso else None
usuario_doc = f"ci.doctor{int(time.time())}"
codigo, r = a.api("gestionar_acceso_doctor.php", {"id_doctor": id_doc, "accion": "crear", "usuario": usuario_doc, "password": "ClaveDoctor1"})
check("crear acceso de un médico", r.get("status") == "success", r)
nuevo_doc = Cliente()
nuevo_doc.pagina("/public/login.php")
codigo, r = nuevo_doc.api("auth.php", {"usuario": usuario_doc, "password": "ClaveDoctor1"})
check("el médico nuevo inicia sesión", r.get("status") == "success" and r.get("redirect") == "doctor.php", r)
codigo, r = a.api("gestionar_acceso_doctor.php", {"id_doctor": id_doc, "accion": "quitar"})
check("quitar acceso de un médico", r.get("status") == "success", r)
codigo, r = Cliente().api("gestionar_acceso_doctor.php", {"id_doctor": id_doc, "accion": "quitar"}, csrf=False)
check("gestionar accesos sin sesión -> rechazado", codigo in (401, 403), (codigo, r))

# Un médico dado de baja pierde la sesión que ya tenía abierta.
codigo, html = a.pagina("/public/admin_equipo.php")
especialidad = re.search(r'name="id_especialidad".*?<option value="(\d+)"', html, re.S)
apellido = f"Baja{int(time.time())}"
a.api("add_personal.php", {"tipo": "doctor", "nombre": "Medico", "apellido_paterno": apellido,
                          "id_especialidad": especialidad.group(1) if especialidad else 1, "id_consultorio": ""})
codigo, html = a.pagina("/public/admin_equipo.php")
alta = re.search(r'data-acceso-doctor\s+data-id="(\d+)" data-nombre="Medico ' + apellido + '"', html)
id_baja = alta.group(1) if alta else None
usuario_baja = f"ci.baja{int(time.time())}"
a.api("gestionar_acceso_doctor.php", {"id_doctor": id_baja, "accion": "crear", "usuario": usuario_baja, "password": "ClaveDoctor1"})
de_baja = Cliente()
de_baja.pagina("/public/login.php")
codigo, r = de_baja.api("auth.php", {"usuario": usuario_baja, "password": "ClaveDoctor1"})
codigo, _ = de_baja.api("get_citas.php", metodo="GET")
check("el médico tiene sesión antes de la baja", codigo == 200, codigo)
codigo, r = a.api("delete_personal.php", {"id": id_baja, "tipo": "doctor"})
check("admin da de baja al médico", r.get("status") == "success", r)
codigo, _ = de_baja.api("get_citas.php", metodo="GET")
check("la sesión del médico dado de baja se cierra -> 401", codigo == 401, codigo)

codigo, cuerpo = a.pedir("/api/exportar_bitacora.php?formato=csv")
check("bitácora en CSV", codigo == 200 and cuerpo.startswith(b"\xef\xbb\xbfID,Fecha"), cuerpo[:40])
codigo, cuerpo = a.pedir("/api/exportar_bitacora.php?formato=pdf&accion=emitir_receta")
check("bitácora en PDF", codigo == 200 and cuerpo[:4] == b"%PDF", cuerpo[:20])
codigo, html = a.pagina("/public/admin_bitacora.php?accion=emitir_receta")
check("la bitácora registra las recetas emitidas", "emitir_receta" in html and "Dra. Laura" in html, codigo)
codigo, cuerpo = d.pedir("/api/exportar_bitacora.php?formato=csv")
check("un paciente no exporta la bitácora -> 403", codigo == 403, codigo)

# === PAGINACIÓN ===
for ruta in ["/public/admin.php?per_page=200", "/public/admin.php?page=2", "/public/admin.php?paciente=a&estado=Completada&page=2",
             "/public/admin_historial.php?page=999", "/public/admin_pacientes.php?ver=1&page=2",
             "/public/admin_bitacora.php?usuario=1", "/public/admin_bitacora.php?usuario=paciente"]:
    codigo, html = a.pagina(ruta)
    check(f"paginación: {ruta}", codigo == 200 and sin_errores_php(html), codigo)
codigo, html = a.pagina("/public/admin.php?per_page=500")
check("500 por página ya no se admite", codigo == 200 and 'value="500"' not in html, codigo)


def ids_de_panel(pagina):
    return re.findall(r'data-eliminar="(\d+)"', a.pagina(f"/public/admin.php?page={pagina}")[1])


primera, segunda = ids_de_panel(1), ids_de_panel(2)
check("el panel no repite citas entre páginas", primera and segunda and not set(primera) & set(segunda), (len(primera), len(segunda)))
for ruta in ["/public/historial.php?page=2", "/public/historial.php"]:
    codigo, html = d.pagina(ruta)
    check(f"paginación: {ruta}", codigo == 200 and sin_errores_php(html), codigo)
codigo, html = doc.pagina("/public/doctor_recetas.php?page=2")
check("paginación: recetas del médico", codigo == 200 and sin_errores_php(html), codigo)

# === LÍMITES Y ENTRADAS MAL FORMADAS ===
x = Cliente()
x.pagina("/public/login.php")
codigo, r = x.api("auth.php", {"usuario": ["a"], "password": "b"})
check("lista donde se espera texto -> 400", codigo == 400, (codigo, r))
codigo, r = x.api("auth.php", {"usuario": "a" * 70000, "password": "b"})
check("cuerpo demasiado grande -> 413", codigo == 413, codigo)
check("cada respuesta lleva identificador", "X-Request-Id" in x.ultimas_cabeceras, list(x.ultimas_cabeceras))

codigos = [d.pedir("/api/exportar_datos_paciente.php")[0] for _ in range(11)]
check("PDF: 10 seguidos y el 11.º -> 429", codigos == [200] * 10 + [429], codigos)
check("el 429 indica cuándo reintentar", int(d.ultimas_cabeceras.get("Retry-After", 0)) > 0, list(d.ultimas_cabeceras))

correo_limite = f"nadie{int(time.time())}@example.com"
rl = Cliente()
rl.pagina("/public/recuperar.php")
respuestas = [rl.api("recuperar.php", {"email": correo_limite})[0] for _ in range(4)]
check("recuperar: el límite por correo no cambia la respuesta", respuestas == [200] * 4, respuestas)

if ARGS.log:
    for n in range(7):
        codigo, r = d.api("push_suscribir.php", {"endpoint": f"https://fcm.googleapis.com/fcm/send/limite-{n}", "keys": {"p256dh": "AAAA", "auth": "AAAA"}})
    check("suscribir varios navegadores sigue funcionando", codigo == 200, (codigo, r))

# === RESUMEN ===
fallas = [nombre for nombre, paso in resultados if not paso]
print(f"\nTOTAL: {len(resultados)} pruebas, {len(fallas)} fallas")
sys.exit(1 if fallas else 0)
