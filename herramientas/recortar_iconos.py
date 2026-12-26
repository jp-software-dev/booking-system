"""Recorta Bootstrap Icons a los iconos que usa la aplicación.

Uso:  python herramientas/recortar_iconos.py <carpeta "font" de Bootstrap Icons 1.11.1>

La carpeta es la del paquete original (npm "bootstrap-icons"), con
bootstrap-icons.css y fonts/bootstrap-icons.woff2 completos.
Requiere:  pip install fonttools brotli

Hay que volver a ejecutarlo al usar un icono nuevo; si se olvida,
tests/prueba_unidades.php falla. Los nombres de icono deben escribirse enteros
en el código ('bi-key-fill'), no armados por partes.
"""

import hashlib
import re
import sys
from pathlib import Path

from fontTools import subset
from fontTools.ttLib import TTFont

RAIZ = Path(__file__).resolve().parent.parent
DESTINO = RAIZ / "public" / "assets" / "lib" / "bootstrap-icons"


def iconos_usados():
    usados = set()
    for carpeta in ("api", "config", "database", "public", "src"):
        for archivo in (RAIZ / carpeta).rglob("*"):
            if archivo.suffix in (".php", ".js") and "lib" not in archivo.relative_to(RAIZ).parts:
                usados.update(re.findall(r"\bbi-([a-z0-9-]+)", archivo.read_text(encoding="utf-8")))
    return sorted(usados)


def main(origen):
    css = (origen / "bootstrap-icons.css").read_text(encoding="utf-8").replace("\r\n", "\n")
    codigos = dict(re.findall(r'^\.bi-([a-z0-9-]+)::before \{ content: "\\([0-9a-f]+)"; \}', css, re.M))

    usados = iconos_usados()
    desconocidos = [n for n in usados if n not in codigos]
    if desconocidos:
        sys.exit("Iconos que no existen en Bootstrap Icons: " + ", ".join(desconocidos))

    fuente = TTFont(origen / "fonts" / "bootstrap-icons.woff2", recalcTimestamp=False)
    recorte = subset.Subsetter()
    recorte.populate(unicodes=[int(codigos[n], 16) for n in usados])
    recorte.subset(fuente)
    fuente.flavor = "woff2"
    salida = DESTINO / "fonts" / "bootstrap-icons.woff2"
    fuente.save(salida)

    # La versión en la URL hace que se pueda guardar un año sin quedar obsoleta.
    version = hashlib.sha256(salida.read_bytes()).hexdigest()[:12]
    cabecera = css[: css.index(".bi-")] if ".bi-123" not in css else css[: css.index(".bi-123")]
    cabecera = re.sub(r'bootstrap-icons\.woff2\?[^"]*', f"bootstrap-icons.woff2?v={version}", cabecera)
    cabecera = re.sub(r',\s*url\("\./fonts/bootstrap-icons\.woff\?[^"]*"\) format\("woff"\)', "", cabecera)
    cabecera = cabecera.replace(
        "@font-face {",
        "/* Recortado a los iconos en uso con herramientas/recortar_iconos.py. */\n\n@font-face {",
        1,
    )
    reglas = "".join(f'.bi-{n}::before {{ content: "\\{codigos[n]}"; }}\n' for n in usados)
    (DESTINO / "bootstrap-icons.css").write_text(cabecera + reglas, encoding="utf-8", newline="\n")

    print(f"{len(usados)} iconos, fuente de {salida.stat().st_size} bytes")


if __name__ == "__main__":
    if len(sys.argv) != 2:
        sys.exit(__doc__)
    main(Path(sys.argv[1]).resolve())
