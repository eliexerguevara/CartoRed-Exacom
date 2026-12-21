#!/bin/bash
# Instalador de CartoRed-Exacom (servidor completo) para Ubuntu 22.04 / 24.04 y Debian 12 / 13.
#
#   sudo bash cartored-instalar.sh
#
# Solo pide el usuario y la contraseña para entrar a la web. Todo lo demas es automatico: paquetes,
# SecureCartography2, almacen cifrado de credenciales, web, servicios y Apache.
# Sirve tambien para actualizar: vuelve a copiar el programa y no toca mapas, hosts, comunidades ni historial.
# Sin preguntas:  sudo CARTORED_USUARIO=admin CARTORED_CLAVE='...' bash cartored-instalar.sh
# Otro puerto (por ejemplo en una PC donde el 80 está ocupado):  sudo CARTORED_PUERTO=3000 bash cartored-instalar.sh
#   Se recuerda: al volver a ejecutar el instalador sin CARTORED_PUERTO queda el puerto que ya tenía.
# Para actualizar una instalación existente sin preguntas: cartored-actualizar.sh (lo arma el mismo generar.sh).
set -euo pipefail
# generar.sh cambia esta línea a MODO=actualizar en cartored-actualizar.sh
MODO=instalar
PAQUETES="apache2 libapache2-mod-php php-cli php-mbstring snmp fping curl ca-certificates openssl ieee-data python3 python3-venv python3-pip"

VERSION_SC2=1.2.1
WEB=/var/www/html/mapa
BASE=/var/lib/seccart-web
export HOME=/root DEBIAN_FRONTEND=noninteractive LC_ALL=C.UTF-8

paso() { printf '\n\033[1;36m==> %s\033[0m\n' "$*"; }
aviso() { printf '\033[1;33m[aviso]\033[0m %s\n' "$*"; }
falla() { printf '\033[1;31m[error]\033[0m %s\n' "$*" >&2; exit 1; }
hay_systemd() { [ -d /run/systemd/system ]; }

pedir_credenciales() {
    USUARIO=${CARTORED_USUARIO:-}
    CLAVE=${CARTORED_CLAVE:-}
    if [ -z "$USUARIO" ]; then
        while :; do
            read -rp "Usuario para entrar a la web: " USUARIO </dev/tty
            [[ $USUARIO =~ ^[A-Za-z0-9._-]{2,32}$ ]] && break
            echo "  De 2 a 32 caracteres: letras, números, punto, - o _."
        done
    fi
    [[ $USUARIO =~ ^[A-Za-z0-9._-]{2,32}$ ]] || falla "Usuario inválido: de 2 a 32 letras, números, punto, - o _."
    if [ -z "$CLAVE" ]; then
        while :; do
            read -rsp "Contraseña (mínimo 8 caracteres): " CLAVE </dev/tty; echo
            if [ ${#CLAVE} -lt 8 ]; then echo "  Muy corta."; continue; fi
            read -rsp "Repite la contraseña: " C2 </dev/tty; echo
            [ "$CLAVE" = "$C2" ] && break
            echo "  No coinciden, de nuevo."
        done
    fi
    [ ${#CLAVE} -ge 8 ] || falla "La contraseña debe tener al menos 8 caracteres."
}

main() {
    [ "$(id -u)" = 0 ] || falla "Ejecútalo como root:  sudo bash $0"
    . /etc/os-release
    case "${ID:-}" in
        ubuntu|debian) ;;
        *) aviso "Probado en Ubuntu y Debian; este sistema es ${PRETTY_NAME:-desconocido}. Sigo igual." ;;
    esac
    if [ "$MODO" = actualizar ]; then
        [ -x /opt/seccart2/bin/python ] && [ -d "$WEB" ] && [ -s "$BASE"/cuentas/usuarios.json ] && [ -s /root/.seccart2/vault.pass ] \
            || falla "CartoRed no está instalado en este equipo. Para instalarlo usa:  sudo bash cartored-instalar.sh"
        echo "CartoRed-Exacom: actualización del programa en ${PRETTY_NAME:-este equipo}"
        echo "No cambia usuarios, contraseñas, puerto, mapas, hosts, comunidades ni historial."
    else
        echo "CartoRed-Exacom: instalación del servidor en ${PRETTY_NAME:-este equipo}"
    fi
    PUERTO=${CARTORED_PUERTO:-}
    if [ -n "$PUERTO" ] && ! { [[ $PUERTO =~ ^[0-9]{2,5}$ ]] && [ "$PUERTO" -ge 1 ] && [ "$PUERTO" -le 65535 ]; }; then
        falla "CARTORED_PUERTO inválido: $PUERTO"
    fi
    [ "$MODO" = actualizar ] || pedir_credenciales

    paso "Paquetes del sistema"
    local faltan=$PAQUETES
    if [ "$MODO" = actualizar ]; then
        # solo los que falten (por si una versión nueva necesita alguno más)
        faltan=$(for p in $PAQUETES; do dpkg-query -W -f='${Status}' "$p" 2>/dev/null | grep -q "ok installed" || echo "$p"; done | xargs)
    fi
    if [ -n "$faltan" ]; then
        apt-get update -q
        # shellcheck disable=SC2086
        apt-get install -y -q --no-install-recommends $faltan
    else
        echo "  ya están todos instalados"
    fi
    python3 -c 'import sys; sys.exit(sys.version_info < (3, 10))' || falla "Hace falta Python 3.10 o más nuevo (Ubuntu 22.04+ / Debian 12+)."

    paso "SecureCartography2 $VERSION_SC2 en /opt/seccart2"
    local actual
    actual=$(/opt/seccart2/bin/python -c 'import importlib.metadata as m; print(m.version("seccart2"))' 2>/dev/null || true)
    if [ "$MODO" = actualizar ] && [ "$actual" = "$VERSION_SC2" ]; then
        echo "  ya está en la versión $VERSION_SC2"
    else
    [ -x /opt/seccart2/bin/python ] || python3 -m venv /opt/seccart2
    /opt/seccart2/bin/pip install -q --upgrade pip
    # sin la interfaz grafica (PyQt6, ~600 MB): el servidor solo usa el recorrido SNMP, el almacen y los iconos
    /opt/seccart2/bin/pip install -q --no-deps "seccart2==$VERSION_SC2"
    # pip avisa que falta PyQt6: es a proposito, se oculta ese aviso
    if ! /opt/seccart2/bin/pip install -q pysnmp==7.1.30 pyasn1==0.6.5 cryptography paramiko==3.5.1 textfsm==2.1.0 \
            PyYAML==6.0.3 aiofiles==25.1.0 requests 2>/tmp/cartored-pip.err; then
        cat /tmp/cartored-pip.err; falla "No se pudieron instalar las librerías de Python."
    fi
    grep -v "PyQt6\|dependency resolver\|which is not installed" /tmp/cartored-pip.err || true
    rm -f /tmp/cartored-pip.err
    fi
    if [ -e /opt/seccart2/bin/seccart2-creds ]; then ln -sf /opt/seccart2/bin/seccart2-creds /usr/local/bin/seccart2-creds; fi
    /opt/seccart2/bin/python -c 'import sc2.scng.discovery.cli, sc2.scng.creds.vault' \
        || falla "SecureCartography2 quedó instalado pero no carga (ver el error de arriba)."

    paso "Programa CartoRed"
    TMP_INST=$(mktemp -d)
    trap 'rm -rf "${TMP_INST:-}"' EXIT
    local tmp=$TMP_INST
    extraer "$tmp"
    install -m 755 "$tmp"/bin/seccart2-anexar "$tmp"/bin/seccart2-publicar /usr/local/bin/
    install -m 700 "$tmp"/bin/seccart2-crawl /usr/local/bin/
    install -m 700 "$tmp"/sbin/seccart-web-run "$tmp"/sbin/seccart-web-auto /usr/local/sbin/
    install -m 755 "$tmp"/sbin/seccart-oui-update /usr/local/sbin/
    mkdir -p "$WEB"/data "$WEB"/icons
    cp -r "$tmp"/web/. "$WEB"/
    # iconos de los equipos: los trae SecureCartography2
    local iconos
    iconos=$(/opt/seccart2/bin/python -c 'import sc2, pathlib; print(pathlib.Path(sc2.__file__).parent / "ui/assets/icons_lib")')
    if [ -d "$iconos" ]; then find "$iconos" -maxdepth 1 -type f -exec cp {} "$WEB"/icons/ \; ; fi
    chown -R root:root "$WEB"
    find "$WEB" -type d -exec chmod 755 {} + ; find "$WEB" -type f -exec chmod 644 {} +
    # el publicador carga los iconos de SecureCartography2 (solo sus importaciones, sin publicar nada)
    /opt/seccart2/bin/python -c "exec(open('/usr/local/bin/seccart2-publicar').read().split('DESTINO =')[0])" \
        || falla "seccart2-publicar no carga (ver el error de arriba)."
    install -m 644 "$tmp"/systemd/* /etc/systemd/system/
    install -m 644 "$tmp"/apache/seccart-mapa.conf /etc/apache2/conf-available/

    paso "Carpetas de datos"
    install -d -o root -g www-data -m 750 "$BASE" "$BASE"/historial "$BASE"/puertos "$BASE"/proxy
    for d in cola cuentas inventario mapas planos posiciones sesiones; do install -d -o root -g www-data -m 2770 "$BASE/$d"; done
    install -d -m 755 "$BASE"/estado "$BASE"/vlanmem "$BASE"/olt /var/lib/seccart-oui
    install -d -m 700 /root/mapas /root/seccart-proxy /root/.seccart2

    paso "Almacén cifrado de credenciales"
    if [ ! -s /root/.seccart2/vault.pass ]; then
        (umask 077; openssl rand -base64 30 | tr -d '\n' > /root/.seccart2/vault.pass)
    fi
    chmod 600 /root/.seccart2/vault.pass
    /opt/seccart2/bin/python - <<'PY'
from pathlib import Path
from sc2.scng.creds.vault import CredentialVault
v = CredentialVault()
pw = Path('/root/.seccart2/vault.pass').read_text().strip()
if not v.is_initialized:
    v.initialize(pw)
    print('almacén creado')
elif not v.unlock(pw):
    raise SystemExit('El almacén ya existe y /root/.seccart2/vault.pass no lo abre')
else:
    print('almacén existente: se conserva')
PY

    if [ "$MODO" != actualizar ]; then
    paso "Usuario de la web: $USUARIO"
    CARTORED_USUARIO="$USUARIO" CARTORED_CLAVE="$CLAVE" php -r '
        $f = "/var/lib/seccart-web/cuentas/usuarios.json";
        $d = is_file($f) ? json_decode(file_get_contents($f), true) : [];
        $u = is_array($d["usuarios"] ?? null) ? $d["usuarios"] : [];
        $n = getenv("CARTORED_USUARIO");
        $nuevo = !isset($u[$n]);
        $u[$n] = ["hash" => password_hash(getenv("CARTORED_CLAVE"), PASSWORD_DEFAULT),
                  "creado" => $u[$n]["creado"] ?? date("Y-m-d H:i"), "cambio" => date("Y-m-d H:i")];
        ksort($u);
        file_put_contents($f, json_encode(["usuarios" => $u], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        echo $nuevo ? "usuario creado\n" : "contraseña actualizada\n";'
    chown www-data:www-data "$BASE"/cuentas/usuarios.json
    chmod 660 "$BASE"/cuentas/usuarios.json
    unset CLAVE C2
    fi

    paso "Apache"
    a2enconf -q seccart-mapa
    a2query -m mpm_prefork >/dev/null 2>&1 || { a2dismod -q mpm_event mpm_worker 2>/dev/null || true; a2enmod -q mpm_prefork; }
    if ! ls /etc/apache2/mods-enabled/php*.load >/dev/null 2>&1; then
        a2enmod -q "$(basename "$(ls /etc/apache2/mods-available/php*.load | head -1)" .load)"
    fi
    if [ "$MODO" = actualizar ] && [ -n "$PUERTO" ]; then
        aviso "El actualizador no cambia el puerto. Para cambiarlo: sudo CARTORED_PUERTO=$PUERTO bash cartored-instalar.sh"
    elif [ -n "$PUERTO" ]; then
        # Apache escucha solo en ese puerto (el sitio por defecto también): la web queda en http://<ip>:$PUERTO/mapa
        sed -i -E "s/^Listen [0-9]+$/Listen $PUERTO/" /etc/apache2/ports.conf
        sed -i -E "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:$PUERTO>/" /etc/apache2/sites-available/000-default.conf
        ocupado=$(ss -ltnpH "sport = :$PUERTO" 2>/dev/null | grep -v apache2 || true)
        [ -z "$ocupado" ] || aviso "El puerto $PUERTO ya lo usa otro programa ($ocupado): Apache no va a poder arrancar."
    fi
    apache2ctl configtest 2>&1 | grep -v "Syntax OK" | grep -v AH00558 || true

    paso "Servicios"
    if hay_systemd; then
        systemctl daemon-reload
        systemctl enable -q --now apache2
        systemctl restart apache2
        systemctl enable -q --now seccart-web.path seccart-web-auto.timer seccart-oui.timer
        # --no-block: los dos son de una sola pasada y "start" espera a que terminen. seccart-web procesa la
        # cola (puede estar actualizando un mapa, hasta 2 h) y seccart-oui baja la lista de fabricantes.
        # Quedan corriendo en segundo plano; el instalador no los espera.
        systemctl start --no-block seccart-oui.service || aviso "No se pudo iniciar la actualización de fabricantes por MAC (se reintenta cada mes)."
        systemctl start --no-block seccart-web.service || aviso "No se pudo iniciar el servicio de mapas: journalctl -u seccart-web"
        systemctl is-active -q apache2 || aviso "Apache no quedó corriendo: journalctl -u apache2"
    else
        aviso "Sin systemd: servicios no activados (instalación de prueba)."
    fi

    local ip puerto
    ip=$(hostname -I 2>/dev/null | awk '{print $1}')
    puerto=$(awk '/^Listen [0-9]+$/{print $2; exit}' /etc/apache2/ports.conf 2>/dev/null)
    [ "${puerto:-80}" = 80 ] && puerto='' || puerto=":$puerto"
    paso "Listo"
    if [ "$MODO" = actualizar ]; then
        cat <<FIN
  CartoRed quedó actualizado. Entra como siempre a:  http://${ip:-<ip-del-servidor>}${puerto}/mapa
  (en este mismo equipo también: http://localhost${puerto}/mapa)
  Para que un mapa tome los cambios del descubrimiento, toca Actualizar en ese mapa.
FIN
        return
    fi
    cat <<FIN
  Entra a:  http://${ip:-<ip-del-servidor>}${puerto}/mapa   con el usuario "$USUARIO".
  (en este mismo equipo también: http://localhost${puerto}/mapa)

  Primeros pasos:
    1. Comunidades SNMP: carga al menos una comunidad.
    2. Mapas > Nuevo mapa, y en Hosts agrégale sus routers y switches.
    3. Para redes que este servidor no alcanza: Proxys.

  Para actualizar el programa más adelante:  sudo bash cartored-actualizar.sh
  conserva mapas, hosts, comunidades, usuarios, contraseñas, puerto e historial.
FIN
}

# --- programa (bin, sbin, web, systemd, apache) en tar.gz + base64 ---
extraer() {
base64 -d <<'__CARGA__' | tar xz -C "$1"
