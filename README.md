# CartoRed-Exacom

Mapa web de la red: descubre routers y switches por SNMP, ubica los equipos de acceso, las OLT y los
equipos sin SNMP, y muestra todo en un visor con VLANs, RSTP, fondo geográfico e historial de 7 días.

Está construido sobre [Secure Cartography 2](https://github.com/scottpeterman/securecartography2)
(SecureCartography2, de Scott Peterman, GPL-3.0). El visor parte de su `topology_viewer.html`.

## Qué hace

- **Mapas por sitio**: cada mapa tiene sus routers/switches (se recorren por SNMP), sus equipos de acceso y
  sus OLT. Se crean y administran desde la web (página **Hosts**), con importación y exportación en `.csv`.
- **Actualización automática** cada 5 a 60 minutos (por mapa) y botón **Actualizar**. Cada actualización
  queda en el **historial** (7 días), con una barra para ver cómo estaba la red en cada momento.
- **Ubicación de equipos**: ARP de los routers + tabla de MAC (Q-BRIDGE) de los switches + LLDP/CDP +
  IP neighbor de MikroTik. Vecinos nuevos se agregan solos. Puertos bloqueados, equipos ocultos y bloqueo
  de enlaces PPP/VPN desde la página Hosts.
- **Enlaces manuales** entre dos equipos (principal / respaldo), con sugerencia de puertos.
- **Tipos de equipo**: router, switch, switch de acceso, otro y **OLT**. Antenas (Ubiquiti / Mimosa) y
  servidores (SUPERMICRO / HP / VMware) se reconocen por la marca.
  - **Solo dibujar (no escanear)**: el equipo se dibuja sin enviarle SNMP ni ping (p. ej. VMware).
  - **OLT**: no entra al recorrido completo; si tiene SNMP solo se leen sus **uplinks** (la lista de
    interfaces una vez al día y el estado de los uplinks en cada actualización). Sus conexiones son
    siempre manuales.
- **VLANs**: por enlace, juntando lo que ve el puerto de los dos extremos (tabla Bridge > Hosts y PVID),
  las interfaces VLAN (`vlan100-ether9` = VLAN 100 en ether9) y una memoria de 2 horas para VLANs sin
  tráfico. Opción **API RouterOS** (apagada por defecto, por equipo) para leer las VLANs tagged/untagged
  configuradas en el bridge, con o sin tráfico. En el visor: selector de VLAN, recorrido puerto por puerto,
  camino entre dos equipos (principal y alternativo) y opción de ocultar lo que no tiene la VLAN.
- **RSTP**: root marcado en el mapa, prioridad (`RSTP 3000 hex`), bridge ID, puerto y costo hacia el root.
- **Plano** (botón **Plano** en el visor y en la lista de mapas): el mismo mapa ordenado como diagrama de red,
  en árbol de izquierda a derecha (router → núcleo → distribución → acceso), líneas en ángulo recto con
  `puerto ↔ puerto` en cada enlace, tarjetas con nombre, IP, modelo y RSTP, color por marca e ícono por tipo.
  Se edita (botón **Editar**): **zonas** con nombre (Rack Pediatría, Rack Ecografía…) que se mueven con sus equipos,
  **plano de fondo** (imagen o PDF del edificio), **líneas con quiebres**, vistas propias (Lógico, Plano físico, un
  piso por vista) y exportar PNG / SVG / PDF. Se guarda en el servidor para todos los usuarios.
  Varios equipos a la vez: recuadro con el mouse, Ctrl+clic o Ctrl+A; se mueven juntos, se alinean o se reparten.
  Líneas: las que llegan al mismo lado de un equipo se reparten y las de distinto tipo no comparten tramo. Editando,
  el **rombo naranja** de cada punta se arrastra por el borde del equipo (o se elige en el panel: arriba, abajo,
  izquierda, derecha) y los **círculos punteados** de cada tramo agregan puntos para llevar la línea por donde se
  quiera (por ejemplo, rodear un equipo). Siempre en tramos rectos, esquivando equipos cuando se puede.
  Cada tramo tiene un cuadradito que lo corre de costado o arriba y abajo sin agregar puntos.
  Botón **Guardar** (Ctrl+S): guarda y comprueba en el servidor que quedó igual. Si otra pestaña u otro usuario
  guardó el mismo plano mientras tanto, pregunta antes de pisarlo.
  Menú **Ocultar**: ocultar por tipo (ej. todos los teléfonos) o uno por uno (buscando por nombre o IP), y volver
  a mostrarlos. Es por vista y se guarda para todos.
- **Tablas MAC**: en cada actualización se guarda la tabla de MAC (FDB) de cada router/switch: MAC, VLAN, puerto,
  IP (por ARP) y equipo del mapa. La página **Tablas MAC** busca por MAC, IP, equipo o VLAN y marca en qué puerto
  está conectado cada equipo (el que lo ve con menos MAC). Un equipo que quedó sin ningún enlace se conecta a ese
  puerto con una línea punteada azul ("deducido por tabla MAC").
- **Teléfonos IP (anexos)**: ícono propio (verde). Se reconocen por la capacidad "teléfono" que anuncian por LLDP o
  por marca / modelo (Yealink, Grandstream, Fanvil, Snom, Polycom, Avaya, Htek, Cisco IP Phone, Panasonic).
  Como su LLDP atraviesa switches que lo reenvían, se ubican con las **tablas MAC de todos los switches**: quedan
  conectados solo al puerto de acceso donde se ve su MAC (pocas MAC y que no va a otro switch), y se quitan los
  enlaces falsos. Si ese switch no tiene SNMP, queda el puerto con menos MAC / vecinos de los que lo ven por LLDP.
- **Submapas** (como en Zabbix): un mapa puede estar dentro de otro (ej. "SDLM Fisherton" dentro de "SDLM"). Cada
  submapa tiene sus propios hosts y se escanea por separado (solo ese sitio físico, con su propio proxy si hace
  falta). El mapa de arriba lo muestra como un ícono con su estado (equipos y cuántos no responden, en rojo si hay
  problemas) que lleva a ese mapa, y opcionalmente unido por una línea (VPN, fibra o radio) al equipo donde se
  conecta esa sucursal. Se elige al crear el mapa ("Dentro del mapa") o en **Opciones → Ubicación**. Un mapa de
  arriba puede no tener hosts y solo agrupar submapas. Visor y Plano tienen el botón **↑** para volver.
  Cada mapa muestra solo lo suyo: al actualizarlo se quitan los equipos de sus submapas y de sus mapas hermanos
  (sus hosts y lo que esos mapas descubrieron desde sus hosts, por IP, MAC o nombre), junto con lo que solo se veía
  a través de ellos. Los hosts del propio mapa nunca se quitan.
- **Sin equipos repetidos**: los vecinos LLDP / MNDP / CDP con el mismo nombre y la misma versión son un solo
  equipo (las otras IPs quedan en "Otras IPs"), aunque sus interfaces tengan MAC distintas.
- **Visor**: menú **Tipos** (ocultar routers, switches, antenas, OLT…), menú **Datos** (IP, RSTP, marca),
  fondo blanco, mapa de calles/satelital de fondo, orden guardado, etiquetas de VLAN ordenadas en bloque,
  exportar PNG.
- **Proxys** (como los proxys activos de Zabbix): para redes que el servidor no alcanza. Un contenedor dentro
  de esa red (por ejemplo en un MikroTik) le pregunta al servidor cada 30 s si hay mapas para recorrer, los
  recorre con el mismo motor y le entrega el resultado. Pedidos firmados (HMAC) y datos cifrados (AES-GCM)
  con un token por proxy, aunque el servidor use HTTP. Se crean en la página **Proxys** y cada mapa elige
  quién lo recorre en **Hosts → Opciones**.
- **Acceso**: usuarios propios con contraseña (bcrypt), bloqueo tras 5 intentos, sesión de 8 horas.
  Las comunidades SNMP se guardan cifradas en el almacén de SecureCartography2 y el usuario API en un archivo
  que solo lee root (fuera del almacén, para que el recorrido no lo pruebe como login SSH): la web nunca ve
  sus valores.

## Cómo funciona

```
navegador ──> Apache + PHP (web/)           escribe pedidos en /var/lib/seccart-web/cola/*.json
                                               │
            seccart-web.path ──> seccart-web.service ──> sbin/seccart-web-run   (root)
            seccart-web-auto.timer (cada minuto) ──> sbin/seccart-web-auto (encola los mapas que tocan)
                                               │
              1. seccart2-crawl     recorrido SNMP de routers/switches (SecureCartography2)
              2. seccart2-anexar    ARP, tabla de MAC, LLDP, equipos de acceso, OLT, VLANs, RSTP,
                                    puertos bloqueados, ocultos, PPP, enlaces manuales
              3. seccart2-publicar  íconos, marca por MAC (lista OUI) y publicación
                                               │
                                     /var/www/html/mapa/data/<mapa>.json  (solo con sesión, datos.php)
```

La web (usuario `www-data`) solo escribe configuración y pedidos; todo lo que consulta la red lo hace
`seccart-web-run` como root, que valida lo que escribe la web.

## Contenido del repositorio

| Carpeta | Va en el servidor | Qué es |
|---|---|---|
| `web/` | `/var/www/html/mapa/` | Páginas PHP, visor (`viewer.html`), estilos y librerías (`vendor/`, MIT) |
| `bin/` | `/usr/local/bin/` | `seccart2-anexar`, `seccart2-publicar`, `seccart2-crawl` |
| `sbin/` | `/usr/local/sbin/` | `seccart-web-run`, `seccart-web-auto`, `seccart-oui-update` |
| `systemd/` | `/etc/systemd/system/` | Cola (`.path` + `.service`), actualización automática y lista OUI mensual |
| `apache/` | `/etc/apache2/conf-available/` | `seccart-mapa.conf` |
| `proxy/` | contenedor en la red remota | Proxy: `Dockerfile`, agente `cartored-proxy` y `seccart2-crawl` del proxy |
| `servidor/` | contenedor del servidor | `Dockerfile`, `entrypoint` (Apache + worker + timers) y configuración de Apache para contenedor |

No se incluyen datos de la red: mapas publicados, hosts, comunidades, usuarios, historial ni el almacén.

## Instalación en un contenedor (MikroTik CHR / RouterOS 7, o Docker)

El servidor completo también se puede correr como **un solo contenedor** (`servidor/`), con los datos en un
volumen `/data`. Guía paso a paso para el CHR: [instalacion-CartoRed-Servidor-CHR.md](instalacion-CartoRed-Servidor-CHR.md).

```bash
docker build -f servidor/Dockerfile -t cartored-server .
docker run -d -p 80:80 -v cartored-datos:/data -e CARTORED_USUARIO=admin -e CARTORED_CLAVE='...' cartored-server
```

## Instalación automática (Ubuntu 22.04 / 24.04, Debian 12 / 13)

```bash
bash instalador/generar.sh          # arma cartored-instalar.sh y cartored-actualizar.sh (programa del último commit)
sudo bash cartored-instalar.sh      # en el servidor: solo pide el usuario y la contraseña de la web
```

Para otro puerto en lugar del 80 (por ejemplo en una PC): `sudo CARTORED_PUERTO=3000 bash cartored-instalar.sh`
→ `http://<ip>:3000/mapa`. El puerto se conserva al volver a ejecutar el instalador.

`cartored-instalar.sh` es un solo archivo, con el programa adentro, que se copia al servidor. Instala paquetes,
SecureCartography2 (sin la interfaz gráfica), crea el almacén cifrado, la web, los servicios y el primer
usuario. Sin preguntas:
`sudo CARTORED_USUARIO=admin CARTORED_CLAVE='...' bash cartored-instalar.sh`.

### Actualizar

`generar.sh` arma también `cartored-actualizar.sh`, que se usa en un equipo donde CartoRed ya está instalado:

```bash
sudo bash cartored-actualizar.sh
```

No pregunta nada: copia el programa nuevo (web, scripts, servicios) y reinicia Apache y los servicios. No
cambia usuarios, contraseñas, puerto, mapas, hosts, comunidades, planos ni historial. Solo instala paquetes
o cambia SecureCartography2 si a la versión nueva le hace falta. Si CartoRed no está instalado, avisa y no
hace nada.

## Instalación manual (Ubuntu 24.04)

1. Paquetes:
   ```bash
   sudo apt install apache2 libapache2-mod-php php8.3-cli snmp fping curl python3-venv apache2-utils
   ```
2. SecureCartography2 1.2.1 en `/opt/seccart2` y sus comandos en `/usr/local/bin`:
   ```bash
   sudo python3 -m venv /opt/seccart2
   sudo /opt/seccart2/bin/pip install "seccart2==1.2.1"
   for c in seccart2 seccart2-creds seccart2-discover seccart2-audit; do sudo ln -sf /opt/seccart2/bin/$c /usr/local/bin/$c; done
   ```
   Crear su almacén de credenciales cifrado (`seccart2-creds`) y guardar la clave del almacén en
   `/root/.seccart2/vault.pass` (permisos `600`): la leen `seccart2-crawl` y `seccart-web-run`.
3. Copiar los archivos de este repositorio:
   ```bash
   sudo install -m 755 bin/* /usr/local/bin/
   sudo chmod 700 /usr/local/bin/seccart2-crawl
   sudo install -m 700 sbin/seccart-web-run sbin/seccart-web-auto /usr/local/sbin/
   sudo install -m 755 sbin/seccart-oui-update /usr/local/sbin/
   sudo mkdir -p /var/www/html/mapa/data && sudo cp -r web/* /var/www/html/mapa/
   sudo cp systemd/* /etc/systemd/system/
   sudo cp apache/seccart-mapa.conf /etc/apache2/conf-available/ && sudo a2enconf seccart-mapa
   ```
4. Carpetas de datos:
   ```bash
   sudo install -d -o root -g www-data -m 750 /var/lib/seccart-web /var/lib/seccart-web/historial /var/lib/seccart-web/puertos
   for d in cola cuentas inventario mapas planos posiciones sesiones; do sudo install -d -o root -g www-data -m 2770 /var/lib/seccart-web/$d; done
   sudo install -d -m 755 /var/lib/seccart-web/estado /var/lib/seccart-web/vlanmem /var/lib/seccart-web/olt /root/mapas
   ```
5. Primer usuario de la web (después se administran en la página **Usuarios**):
   ```bash
   sudo htpasswd -cB /etc/apache2/.htpasswd-mapa admin
   ```
   La primera vez que se entra, `lib.php` lo copia a `/var/lib/seccart-web/cuentas/usuarios.json`.
6. Servicios:
   ```bash
   sudo systemctl daemon-reload
   sudo systemctl enable --now seccart-web.path seccart-web-auto.timer seccart-oui.timer
   sudo systemctl start seccart-oui.service
   sudo systemctl reload apache2
   ```
7. Entrar a `http://<servidor>/mapa`, cargar al menos una comunidad SNMP (**Comunidades SNMP**), crear un
   mapa y agregarle sus routers y switches en **Hosts**.

## Opcional: VLANs por API de RouterOS

En los MikroTik, crear un usuario del grupo `read` (el mismo en todos) con el servicio `api` (8728) o
`api-ssl` (8729). Cargarlo en **Comunidades SNMP → Usuario API RouterOS** y activar
**Leer VLANs del bridge por API** en cada router/switch en **Hosts**. Si la API no responde, ese equipo
sigue con SNMP.

## Opcional: proxys para redes remotas

Guía paso a paso para MikroTik (servidor con IP pública y proxy detrás de NAT): [instalacion-Cartored-RouterOS.md](instalacion-Cartored-RouterOS.md).

```
proxy (red remota) ── POST proxy.php?accion=trabajo  (cada 30 s, firmado) ──> servidor
                   <── trabajo.bin: mapas a recorrer + comunidades (cifrado con el token)
   recorre su red (seccart2-crawl + seccart2-anexar)
                   ── POST proxy.php?accion=resultado (cifrado) ──> cola ──> seccart-web-run publica
```

1. Imagen: la arma el workflow **Imagen del proxy** (pestaña Actions de GitHub) en `.tar` para `arm64`,
   `amd64` y `arm`. También se puede construir a mano: `docker build -f proxy/Dockerfile -t cartored-proxy .`
2. En la web, **Proxys → Crear proxy**: muestra el token una sola vez y los comandos de RouterOS.
3. En el MikroTik (RouterOS 7 con el paquete `container`): modo contenedor, `veth`, variables
   `CARTORED_SERVIDOR`, `CARTORED_PROXY`, `CARTORED_TOKEN` y una carpeta montada en `/data` (los pasos están
   en la página Proxys). En Docker: `docker run -d --network host -v cartored:/data -e CARTORED_...=... cartored-proxy`.
4. En **Hosts → Opciones del mapa**, elegir el proxy en **Quién recorre este mapa**.

Si el proxy no entrega el resultado en 30 minutos, el mapa queda con error y la actualización automática lo
vuelve a pedir. La web solo guarda la clave de firma; el token queda en `/root/seccart-proxy/<proxy>/token`.

## Licencia

GPL-3.0 (ver `LICENSE`), como SecureCartography2, del que deriva el visor. Las librerías de `web/vendor/`
mantienen su licencia MIT (`web/vendor/THIRD_PARTY_LICENSES.txt`).
