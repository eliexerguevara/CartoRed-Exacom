#!/bin/bash
# Arma cartored-instalar.sh y cartored-actualizar.sh: instalador/cabecera.sh + el programa
# (bin, sbin, web, systemd, apache) embebido. El actualizador es el mismo archivo con MODO=actualizar.
# Uso (desde la raiz del repositorio):  bash instalador/generar.sh
set -euo pipefail
cd "$(dirname "$0")/.."
salida=cartored-instalar.sh
{
    cat instalador/cabecera.sh
    # git archive: solo lo versionado (sin datos de la red ni secretos), con fin de linea LF
    git archive --format=tar HEAD bin sbin web systemd apache | gzip -9 | base64 -w 76
    printf '__CARGA__\n}\n\nmain "$@"\n'
} > "$salida"
chmod 755 "$salida"
bash -n "$salida"
echo "$salida: $(du -h "$salida" | cut -f1) (programa del commit $(git rev-parse --short HEAD))"

act=cartored-actualizar.sh
grep -qx 'MODO=instalar' "$salida" || { echo "falta la línea MODO=instalar en cabecera.sh" >&2; exit 1; }
sed -e '0,/^MODO=instalar$/s//MODO=actualizar/' \
    -e '2s/.*/# Actualizador de CartoRed-Exacom: copia el programa nuevo sobre una instalación existente./' \
    -e '4s/.*/#   sudo bash cartored-actualizar.sh/' "$salida" > "$act"
chmod 755 "$act"
bash -n "$act"
echo "$act: $(du -h "$act" | cut -f1)"
