<?php
// Tablas de MAC (FDB) de cada router/switch, leidas por SNMP en la ultima actualizacion de cada mapa.
// Las guarda seccart2-anexar en /var/lib/seccart-web/puertos/<mapa>.json ("tablas_mac"); aqui solo se leen.
require __DIR__ . '/lib.php';
requiere_login();
const DIR_PUERTOS = '/var/lib/seccart-web/puertos';
const RE_MAPA = '/^[A-Za-z0-9_-]{1,40}$/';

$mapas = [];
foreach (glob(DIR_PUERTOS . '/*.json') ?: [] as $f) {
    $id = basename($f, '.json');
    if (preg_match(RE_MAPA, $id)) $mapas[] = $id;
}
sort($mapas);
$mapa = isset($_GET['mapa']) && in_array($_GET['mapa'], $mapas, true) ? $_GET['mapa'] : ($mapas[0] ?? '');
$datos = $mapa !== '' ? json_decode((string)@file_get_contents(DIR_PUERTOS . "/$mapa.json"), true) : null;
$tablas = is_array($datos['tablas_mac'] ?? null) ? $datos['tablas_mac'] : [];
$fecha = (string)($datos['fecha'] ?? '');
$filas = [];
foreach ($tablas as $ip => $t) {
    foreach ($t['macs'] ?? [] as $m) {
        $filas[] = [(string)($t['nodo'] ?? $ip), (string)$ip, (string)($m['puerto'] ?? ''), (string)($m['vlan'] ?? ''),
                    (string)($m['mac'] ?? ''), (string)($m['ip'] ?? ''), (string)($m['equipo'] ?? '')];
    }
}
$J = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
?><!DOCTYPE html>
<html lang="es">
<head><?php cabeza('Tablas MAC'); ?>
<style>
  .filtros { display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end; padding: 16px; }
  .filtros label.campo { min-width: 180px; }
  .filtros .buscar { flex: 1; min-width: 240px; }
  td.mono, .mono { font-family: 'IBM Plex Mono', monospace; font-size: 13px; }
  .directo { color: var(--ok, #2e9d5b); font-weight: 600; }
  .pie { padding: 10px 16px; font-size: 13px; color: var(--sub, #888); }
  th button { all: unset; cursor: pointer; }
  th button:focus-visible { outline: 2px solid var(--acento-borde); }
</style>
</head>
<body>
<?php menu('macs'); ?>
<main class="pagina">
  <div class="titulo"><div><h1>Tablas MAC</h1>
    <p class="sub" style="margin:4px 0 0;font-size:15px">MAC aprendidas en cada puerto de los routers y switches (SNMP, tabla puente).
    <b>Conectado aquí</b> marca el puerto donde está enchufado cada equipo: el puerto que lo ve con menos MAC
    (los puertos hacia otros switches aprenden muchas).</p></div></div>
  <?php if (!$mapas): ?>
    <div class="msg err" role="status">Todavía no hay tablas guardadas. Se guardan al tocar <b>Actualizar mapa</b> en un mapa que tenga routers o switches.</div>
  <?php else: ?>
  <section class="tarjeta">
    <form class="filtros" method="get" onsubmit="return false">
      <label class="campo">Mapa
        <select id="f-mapa" onchange="location.href='macs.php?mapa='+encodeURIComponent(this.value)">
          <?php foreach ($mapas as $m): ?><option value="<?= h($m) ?>" <?= $m === $mapa ? 'selected' : '' ?>><?= h($m) ?></option><?php endforeach; ?>
        </select></label>
      <label class="campo">Equipo (switch / router)
        <select id="f-sw"><option value="">Todos</option></select></label>
      <label class="campo">Puerto
        <select id="f-pto"><option value="">Todos</option></select></label>
      <label class="campo buscar">Buscar MAC, IP, equipo o VLAN
        <input id="f-txt" type="search" placeholder="ej. 3c:84:6a, 10.8.100.12, Pediatría, 20" autocomplete="off"></label>
      <label class="casilla" style="display:flex;gap:8px;align-items:center;min-height:40px">
        <input type="checkbox" id="f-dir"> Solo donde está conectado</label>
    </form>
    <div class="tabla-wrap"><table>
      <thead><tr>
        <th><button data-o="0">Switch / router</button></th><th><button data-o="2">Puerto</button></th>
        <th><button data-o="7">MAC en el puerto</button></th><th><button data-o="3">VLAN</button></th>
        <th><button data-o="4">MAC</button></th><th><button data-o="5">IP</button></th><th><button data-o="6">Equipo del mapa</button></th>
        <th>Conexión</th></tr></thead>
      <tbody id="t-cuerpo"></tbody></table></div>
    <div class="pie" id="t-pie"></div>
  </section>
  <?php endif; ?>
</main>
<script>
const FILAS = <?= json_encode($filas, $J) ?>, FECHA = <?= json_encode($fecha, $J) ?>;
const $ = id => document.getElementById(id);
const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const cmp = (a, b) => String(a).localeCompare(String(b), 'es', { numeric: true });
const LIMITE = 2000;
if ($('t-cuerpo')) {
  // MAC aprendidas por puerto y puerto "directo" de cada MAC (el que la ve con menos MAC)
  const porPuerto = {};
  for (const f of FILAS) { const k = f[1] + '|' + f[2]; porPuerto[k] = (porPuerto[k] || 0) + 1; }
  FILAS.forEach(f => f[7] = porPuerto[f[1] + '|' + f[2]]);
  const mejor = {};
  for (const f of FILAS) { const m = mejor[f[4]]; if (!m || f[7] < m[7]) mejor[f[4]] = f; }
  const switches = [...new Map(FILAS.map(f => [f[1], f[0]])).entries()].sort((a, b) => cmp(a[1], b[1]));
  $('f-sw').innerHTML += switches.map(([ip, n]) => `<option value="${esc(ip)}">${esc(n)} (${esc(ip)})</option>`).join('');
  let orden = [0, 1];
  const soloHex = s => s.toLowerCase().replace(/[^0-9a-f]/g, '');
  function puertos() {
    const sw = $('f-sw').value, prev = $('f-pto').value;
    const ps = [...new Set(FILAS.filter(f => f[1] === sw).map(f => f[2]))].sort(cmp);
    $('f-pto').innerHTML = '<option value="">Todos</option>' + ps.map(p => `<option ${p === prev ? 'selected' : ''}>${esc(p)}</option>`).join('');
    $('f-pto').disabled = !sw;
  }
  function pintar() {
    const sw = $('f-sw').value, pto = $('f-pto').value, dir = $('f-dir').checked;
    const q = $('f-txt').value.trim().toLowerCase(), qh = soloHex(q);
    let r = FILAS.filter(f => (!sw || f[1] === sw) && (!pto || f[2] === pto) && (!dir || mejor[f[4]] === f) &&
      (!q || f[0].toLowerCase().includes(q) || f[5].includes(q) || f[6].toLowerCase().includes(q) || f[2].toLowerCase().includes(q) ||
             f[3] === q || (qh.length >= 4 && soloHex(f[4]).includes(qh))));
    r.sort((a, b) => cmp(a[orden[0]], b[orden[0]]) * orden[1] || cmp(a[0], b[0]) || cmp(a[2], b[2]) || cmp(a[4], b[4]));
    const total = r.length; r = r.slice(0, LIMITE);
    $('t-cuerpo').innerHTML = r.map(f => `<tr><td>${esc(f[0])} <span class="sub mono">${esc(f[1])}</span></td>
      <td class="mono">${esc(f[2])}</td><td>${f[7]}</td><td>${esc(f[3])}</td><td class="mono">${esc(f[4])}</td>
      <td class="mono">${esc(f[5])}</td><td>${esc(f[6])}</td>
      <td>${mejor[f[4]] === f ? '<span class="directo">Conectado aquí</span>' : '<span class="sub">visto de paso</span>'}</td></tr>`).join('')
      || '<tr><td colspan="8" class="sub">Ninguna MAC coincide con el filtro.</td></tr>';
    $('t-pie').textContent = `${total} de ${FILAS.length} filas` + (total > LIMITE ? ` (se muestran las primeras ${LIMITE}: filtrá para ver el resto)` : '') +
      (FECHA ? ` · leídas el ${FECHA}` : '');
  }
  document.querySelectorAll('th button').forEach(b => b.onclick = () => {
    const c = +b.dataset.o; orden = [c, orden[0] === c ? -orden[1] : 1]; pintar();
  });
  $('f-sw').onchange = () => { puertos(); pintar(); };
  $('f-pto').onchange = pintar; $('f-dir').onchange = pintar; $('f-txt').oninput = pintar;
  const q = new URLSearchParams(location.search).get('q'); if (q) $('f-txt').value = q;
  puertos(); pintar();
}
</script>
</body>
</html>
