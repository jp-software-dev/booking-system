"""
PRUEBAS DE AUTENTICACIÓN: dos pasos, confirmación de correo y contraseñas filtradas

Necesita una instancia SIN modo demo, sobre datos de demostración, con:
    DEMO_MODE=false TWO_FACTOR=true EMAIL_VERIFICATION=true TRUST_PROXY=true
    MAIL_DRIVER=log HIBP_CHECK=true HIBP_URL=http://127.0.0.1:8002/range

Uso:
    python tests/prueba_autenticacion.py --base http://127.0.0.1:8001 --log /ruta/php.log

La propia prueba simula el servicio de contraseñas filtradas en el puerto 8002.
¡Crea y borra registros! Nunca la ejecutes contra una base real.
"""

import argparse
import base64
import hashlib
import hmac
import http.cookiejar
import json
import re
import struct
import sys
import threading
import time
import urllib.error
import urllib.parse
import urllib.request
import uuid
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

parametros = argparse.ArgumentParser()
parametros.add_argument("--base", required=True)
parametros.add_argument("--log", required=True)
ARGS = parametros.parse_args()

PASSWORD_DEMO = "Demo2026!"
FILTRADA = "contrasena-filtrada-123"
resultados = []


def check(nombre, condicion, detalle=""):
    resultados.append(bool(condicion))
    print(("OK    " if condicion else "FALLA ") + nombre + ("" if condicion else f"  -> {detalle}"))


class Filtradas(BaseHTTPRequestHandler):
    """Responde como Have I Been Pwned: solo conoce una contraseña."""

    def do_GET(self):
        sha = hashlib.sha1(FILTRADA.encode()).hexdigest().upper()
        cuerpo = f"{sha[5:]}:42\r\n" if self.path.endswith(sha[:5]) else "0" * 35 + ":0\r\n"
        self.send_response(200)
        self.end_headers()
        self.wfile.write(cuerpo.encode())

    def log_message(self, *args):
        pass


class Cliente:
    """Navegador mínimo con su propia IP, para no compartir límites de intentos."""

    contador = 0

    def __init__(self):
        Cliente.contador += 1
        self.ip = f"198.51.100.{Cliente.contador}"
        self.abridor = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.csrf = ""
        self.pagina("/public/login.php")

    def pedir(self, ruta, cuerpo=None, tipo=None):
        cabeceras = {"X-Real-IP": self.ip, "X-CSRF-Token": self.csrf}
        if tipo:
            cabeceras["Content-Type"] = tipo
        try:
            r = self.abridor.open(urllib.request.Request(ARGS.base + ruta, data=cuerpo, headers=cabeceras))
            return r.status, r.read().decode("utf-8", "replace")
        except urllib.error.HTTPError as e:
            return e.code, e.read().decode("utf-8", "replace")

    def pagina(self, ruta):
        codigo, texto = self.pedir(ruta)
        token = re.search(r'name="csrf-token" content="([^"]+)"', texto)
        if token:
            self.csrf = token.group(1)
        return codigo, texto

    def api(self, ruta, datos):
        codigo, texto = self.pedir(ruta, json.dumps(datos).encode(), "application/json")
        return codigo, json.loads(texto)

    def formulario(self, ruta, datos):
        return self.pedir(ruta, urllib.parse.urlencode(datos).encode(), "application/x-www-form-urlencoded")

    def registrar(self, email, password):
        limite = uuid.uuid4().hex
        campos = {"nombre": "Prueba", "apellido_paterno": "Acceso", "fecha_nacimiento": "1990-01-01", "genero": "Femenino",
                  "telefono": "5500000000", "email": email, "password": password, "confirm_password": password,
                  "acepta_terminos": "1", "terminos": "1", "csrf_token": self.csrf}
        partes = "".join(f'--{limite}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n' for k, v in campos.items())
        codigo, texto = self.pedir("/api/auth_registro.php", (partes + f"--{limite}--\r\n").encode(), f"multipart/form-data; boundary={limite}")
        return codigo, json.loads(texto)

    def entrar(self, usuario, password=PASSWORD_DEMO, **extra):
        return self.api("/api/auth.php", {"usuario": usuario, "password": password, **extra})


def totp(secreto, desfase=0):
    clave = base64.b32decode(secreto + "=" * (-len(secreto) % 8))
    mac = hmac.new(clave, struct.pack(">Q", int(time.time()) // 30 + desfase), hashlib.sha1).digest()
    inicio = mac[19] & 0x0F
    return f"{(struct.unpack('>I', mac[inicio:inicio + 4])[0] & 0x7FFFFFFF) % 1000000:06d}"


servidor = ThreadingHTTPServer(("127.0.0.1", 8002), Filtradas)
threading.Thread(target=servidor.serve_forever, daemon=True).start()

# === VERIFICACIÓN EN DOS PASOS ===
admin = Cliente()
codigo, r = admin.entrar("demo.admin")
check("sin dos pasos activados el administrador entra normal", r["status"] == "success", r)
codigo, texto = admin.pagina("/public/seguridad.php")
secreto = re.search(r'<code class="fs-5 text-break">([A-Z2-7 ]+)</code>', texto)
check("la página de seguridad muestra la clave", secreto is not None, codigo)
secreto = secreto.group(1).replace(" ", "")
codigo, r = admin.api("/api/dos_pasos.php", {"accion": "activar", "codigo": "000000" if totp(secreto) != "000000" else "111111"})
check("un código equivocado no activa los dos pasos", r["status"] == "error", r)
codigo, r = admin.api("/api/dos_pasos.php", {"accion": "activar", "codigo": totp(secreto)})
respaldo = r.get("codigos", [])
check("con el código correcto se activan y entrega 8 de respaldo", r["status"] == "success" and len(respaldo) == 8, r)

otro = Cliente()
codigo, r = otro.entrar("demo.admin")
check("la contraseña sola ya no basta", codigo == 401 and r.get("requiere_codigo"), r)
codigo, r = otro.entrar("demo.admin", "incorrecta-123")
check("con contraseña mala no se revela que hay dos pasos", "requiere_codigo" not in r, r)
codigo, r = otro.entrar("demo.admin", codigo=totp(secreto, 1))
check("con el código de la aplicación se entra", r["status"] == "success", r)
codigo, r = Cliente().entrar("demo.admin", codigo=totp(secreto, 1))
check("el mismo código no sirve dos veces", codigo == 401, r)
codigo, r = Cliente().entrar("demo.admin", codigo=respaldo[0])
check("un código de respaldo permite entrar", r["status"] == "success", r)
codigo, r = Cliente().entrar("demo.admin", codigo=respaldo[0])
check("un código de respaldo se gasta", codigo == 401, r)
codigo, r = admin.api("/api/dos_pasos.php", {"accion": "desactivar", "password": PASSWORD_DEMO})
check("se desactiva con la contraseña", r["status"] == "success", r)

# === CONTRASEÑAS FILTRADAS Y CONFIRMACIÓN DE CORREO ===
paciente = Cliente()
email = f"acceso.{uuid.uuid4().hex[:8]}@example.com"
codigo, r = paciente.registrar(email, FILTRADA)
check("se rechaza una contraseña filtrada", r["status"] == "error" and "filtraciones" in r["message"], r)
codigo, r = paciente.registrar(email, "Una-clave-nueva-8471")
check("el registro queda pendiente de confirmar", r["status"] == "success" and r.get("pendiente"), r)
codigo, texto = paciente.pedir("/public/cuenta.php")
check("registrarse no abre sesión", "Exportar mis datos" not in texto, codigo)
codigo, r = paciente.entrar(email, "Una-clave-nueva-8471")
check("sin confirmar no se puede entrar", codigo == 403, r)

time.sleep(0.5)
with open(ARGS.log, encoding="utf-8", errors="replace") as archivo:
    enlaces = re.findall(r"verificar_correo\.php\?token=([0-9a-f]{64})", archivo.read())
check("se envía el enlace de confirmación", bool(enlaces))
token = enlaces[-1]
paciente.pagina(f"/public/verificar_correo.php?token={token}")
codigo, r = paciente.entrar(email, "Una-clave-nueva-8471")
check("abrir el enlace (GET) no confirma por sí solo", codigo == 403, r)
with open(ARGS.log, encoding="utf-8", errors="replace") as archivo:
    token = re.findall(r"verificar_correo\.php\?token=([0-9a-f]{64})", archivo.read())[-1]
codigo, texto = paciente.formulario("/public/verificar_correo.php", {"token": token, "csrf_token": paciente.csrf})
check("el botón confirma el correo", "Correo confirmado" in texto, codigo)
codigo, r = paciente.entrar(email, "Una-clave-nueva-8471")
check("ya confirmado, se entra", r["status"] == "success", r)

servidor.shutdown()
fallas = resultados.count(False)
print(f"\nTOTAL: {len(resultados)} pruebas, {fallas} fallas")
sys.exit(1 if fallas else 0)
