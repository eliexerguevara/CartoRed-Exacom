<?php
// Datos publicados de un mapa (data/<mapa>.json), solo con sesion iniciada.
// Si el mapa tiene submapas, se agrega un nodo por cada uno (metadata.tipo = "submapa") con su estado, unido al
// equipo de este mapa donde se conecta esa sucursal (si se eligio en las opciones del submapa).
require __DIR__ . '/lib.php';
requiere_login();
session_write_close();
$m = $_GET['map'] ?? '';
$f = __DIR__ . '/data/' . $m . '.json';
$ok = preg_match('/^[A-Za-z0-9_-]{1,40}$/', $m);
$info = $ok ? mapas_info() : [];
$hijos = $ok ? hijos_de($m, $info) : [];
if (!$ok || (!is_file($f) && !$hijos)) {
    http_response_code(404); header('Content-Type: application/json'); echo '{"error":"Mapa no publicado"}'; exit;
}
header('Content-Type: application/json');
header('Cache-Control: no-store');
// mapa padre (para el enlace "volver" del visor y del Plano)
$ruta = ruta_mapa($m, $info);
if ($ruta) {
    $p = end($ruta);
    header('X-Mapa-Padre: ' . $p);
    header('X-Mapa-Padre-Titulo: ' . rawurlencode($info[$p]['titulo']));
}
if (!$hijos) {
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', filemtime($f)) . ' GMT');
    readfile($f);
    exit;
}

$d = is_file($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : [];
$mod = is_file($f) ? filemtime($f) : 0;

// Equipos y equipos sin respuesta de un mapa y de todos sus submapas (como los "problemas" de un submapa en Zabbix)
function estado_submapa($id, $info, &$mod, $prof = 0) {
    $r = ['equipos' => 0, 'caidos' => 0, 'publicado' => false, 'error' => false, 'fecha' => ''];
    $f = __DIR__ . "/data/$id.json";
    if (is_file($f)) {
        $r['publicado'] = true;
        $mod = max($mod, filemtime($f));
        $r['fecha'] = date('Y-m-d H:i', filemtime($f));
        foreach (json_decode((string)file_get_contents($f), true) ?: [] as $n => $v) {
            $nd = $v['node_details'] ?? null;
            if (!is_array($nd)) continue;
            $r['equipos']++;
            $est = strtolower((string)($nd['metadata']['estado'] ?? ''));
            if (str_contains($est, 'sin arp') || str_contains($est, 'lldp sin') || str_starts_with((string)($nd['platform'] ?? ''), 'Sin respuesta')) $r['caidos']++;
        }
    }
    $e = json_decode((string)@file_get_contents("/var/lib/seccart-web/estado/$id.json"), true) ?: [];
    $r['error'] = ($e['estado'] ?? '') === 'error';
    if ($prof < 8) {
        foreach (hijos_de($id, $info) as $h) {
            $s = estado_submapa($h, $info, $mod, $prof + 1);
            $r['equipos'] += $s['equipos']; $r['caidos'] += $s['caidos']; $r['error'] = $r['error'] || $s['error'];
        }
    }
    return $r;
}

$por_ip = [];
foreach ($d as $n => $v) { $ip = $v['node_details']['ip'] ?? ''; if ($ip !== '') $por_ip[$ip] ??= (string)$n; }
foreach ($hijos as $h) {
    $s = estado_submapa($h, $info, $mod);
    $clave = "submapa:$h";
    $tipo = $info[$h]['tipo_enlace'];
    $d[$clave] = ['node_details' => ['ip' => '', 'platform' => 'Submapa', 'model' => 'Submapa', 'vendor' => '',
        'metadata' => ['tipo' => 'submapa', 'submapa' => $h, 'titulo' => $info[$h]['titulo'], 'fijo' => true,
                       'estado' => $s['error'] ? 'submapa: error al actualizar' : ($s['publicado'] || hijos_de($h, $info) ? 'submapa' : 'submapa: sin publicar'),
                       'equipos' => $s['equipos'], 'caidos' => $s['caidos'], 'actualizado' => $s['fecha'],
                       'hijos' => count(hijos_de($h, $info))]],
        'peers' => []];
    $en = $info[$h]['conecta_en'];
    if ($en !== '' && isset($por_ip[$en]) && isset($d[$por_ip[$en]])) {
        $eq = $por_ip[$en];
        $et = $info[$h]['etiqueta'] !== '' ? $info[$h]['etiqueta'] : (TIPOS_ENLACE_SUBMAPA[$tipo] ?? '');
        $enlace = ['submapa' => true, 'tipo_enlace' => $tipo];
        $d[$clave]['peers'][$eq] = $enlace + ['connections' => [['', $et]]];
        $d[$eq]['peers'][$clave] = $enlace + ['connections' => [[$et, '']]];
    }
}
if ($mod) header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mod) . ' GMT');
echo json_encode((object)$d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
