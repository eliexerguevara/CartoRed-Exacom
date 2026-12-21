<?php
// Diseño de la página Plano de cada mapa: posiciones, zonas (racks), fondo, quiebres de líneas y vistas.
//   GET  planos.php?map=<mapa>   -> {layout, maps}
//   POST planos.php?map=<mapa>   -> guarda el diseño (JSON en el cuerpo, encabezado X-CSRF)
// Se guarda en /var/lib/seccart-web/planos/<mapa>.json (+ copias en planos/historial).
require __DIR__ . '/lib.php';
requiere_login();
$csrf = $_SESSION['csrf'];
session_write_close();

const PLANOS = '/var/lib/seccart-web/planos';
const MAX_PLANO = 30 * 1024 * 1024;      // con fondo (imagen) incluido
const COPIAS = 20;

function salir($code, $d) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function mapas_publicados() {
    $m = [];
    foreach (glob(__DIR__ . '/data/*.json') ?: [] as $f) {
        $n = basename($f, '.json');
        if (preg_match('/^[A-Za-z0-9_-]{1,40}$/', $n)) $m[] = $n;
    }
    natcasesort($m);
    return array_values($m);
}

$mapa = (string)($_GET['map'] ?? '');
if (!preg_match('/^[A-Za-z0-9_-]{1,40}$/', $mapa)) salir(400, ['ok' => false, 'error' => 'Mapa inválido']);
$archivo = PLANOS . "/$mapa.json";

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $layout = is_file($archivo) ? json_decode((string)file_get_contents($archivo), true) : null;
    salir(200, ['ok' => true, 'layout' => $layout, 'maps' => mapas_publicados()]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') salir(405, ['ok' => false, 'error' => 'Método no permitido']);
if (!hash_equals($csrf, (string)($_SERVER['HTTP_X_CSRF'] ?? ''))) salir(403, ['ok' => false, 'error' => 'La página quedó vieja: recargala.']);
if (!is_dir(PLANOS) || !is_writable(PLANOS)) salir(500, ['ok' => false, 'error' => 'Falta la carpeta ' . PLANOS . ' (volvé a ejecutar el instalador)']);

$cuerpo = (string)file_get_contents('php://input');
if ($cuerpo === '' || strlen($cuerpo) > MAX_PLANO) salir(413, ['ok' => false, 'error' => 'Diseño vacío o demasiado grande (¿fondo muy pesado?)']);
$d = json_decode($cuerpo, true);
if (!is_array($d) || !is_array($d['views'] ?? null)) salir(400, ['ok' => false, 'error' => 'Diseño inválido']);

// copia de la versión anterior, como mucho una cada 10 minutos
if (is_file($archivo)) {
    $hist = PLANOS . '/historial';
    if (!is_dir($hist)) @mkdir($hist, 02770);
    $prev = glob("$hist/$mapa.*.json") ?: [];
    sort($prev);
    $ultima = end($prev);
    if (is_dir($hist) && (!$ultima || filemtime($ultima) < time() - 600)) {
        @copy($archivo, "$hist/$mapa." . date('Ymd-His') . '.json');
        $prev = glob("$hist/$mapa.*.json") ?: [];
        sort($prev);
        while (count($prev) > COPIAS) @unlink(array_shift($prev));
    }
}
guardar_json_seguro($archivo, $d);
salir(200, ['ok' => true]);
