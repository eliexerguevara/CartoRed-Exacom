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
    $layout = is_file($archivo) ? json_decode((string)file_get_contents($archivo)) : null;
    salir(200, ['ok' => true, 'layout' => $layout, 'maps' => mapas_publicados(), 'mtime' => is_file($archivo) ? filemtime($archivo) : 0]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') salir(405, ['ok' => false, 'error' => 'Método no permitido']);
if (!hash_equals($csrf, (string)($_SERVER['HTTP_X_CSRF'] ?? ''))) salir(403, ['ok' => false, 'error' => 'La página quedó vieja: recargala.']);
if (!is_dir(PLANOS) || !is_writable(PLANOS)) salir(500, ['ok' => false, 'error' => 'Falta la carpeta ' . PLANOS . ' (volvé a ejecutar el instalador)']);

$cuerpo = (string)file_get_contents('php://input');
$largo = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
if ($cuerpo === '' && $largo > 0)   // PHP descarta el envío si supera post_max_size
    salir(413, ['ok' => false, 'error' => 'El diseño pesa ' . round($largo / 1048576, 1) . ' MB y el servidor acepta ' . ini_get('post_max_size') .
                ' (casi siempre es la imagen de fondo: cargala de nuevo o usá una más liviana). Actualizá CartoRed para subir el límite.']);
if ($cuerpo === '' || strlen($cuerpo) > MAX_PLANO) salir(413, ['ok' => false, 'error' => 'Diseño vacío o demasiado grande (más de 30 MB): usá una imagen de fondo más liviana']);
// sin "true": los objetos quedan como objetos ({} vacío no se convierte en [] al volver a codificar; si no, la
// página pierde lo que se guarda adentro, por ejemplo los puntos y lados de las líneas)
$d = json_decode($cuerpo);
if (!($d instanceof stdClass) || !is_array($d->views ?? null)) salir(400, ['ok' => false, 'error' => 'Diseño inválido']);

// un guardado a la vez por mapa (leer la versión, comparar y escribir sin que otro se meta en el medio)
$lock = fopen(PLANOS . "/.$mapa.lock", 'c');
if ($lock) flock($lock, LOCK_EX);
// versión: si otra pestaña u otro usuario guardó después de que este lo abrió, no se pisa (salvo que lo confirme)
$actual = is_file($archivo) ? json_decode((string)file_get_contents($archivo), true) : null;
$rev_srv = is_array($actual) ? (int)($actual['_rev'] ?? 0) : 0;
$rev_cli = $_SERVER['HTTP_X_PLANO_REV'] ?? null;
if ($rev_cli !== null && (int)$rev_cli !== $rev_srv && ($_SERVER['HTTP_X_PLANO_FORZAR'] ?? '') !== '1')
    salir(409, ['ok' => false, 'error' => 'El plano cambió en el servidor', 'rev' => $rev_srv, 'cuando' => date('d/m H:i', filemtime($archivo))]);
$d->_rev = $rev_srv + 1;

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
$json = json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
if ($json === false) salir(400, ['ok' => false, 'error' => 'No se pudo guardar el diseño (' . json_last_error_msg() . ')']);
$tmp = $archivo . '.' . bin2hex(random_bytes(4)) . '.tmp';
if (@file_put_contents($tmp, $json) !== strlen($json)) { @unlink($tmp); salir(500, ['ok' => false, 'error' => 'No se pudo escribir el diseño en el servidor (¿disco lleno?)']); }
chmod($tmp, 0660);
rename($tmp, $archivo);
clearstatcache();
salir(200, ['ok' => true, 'mtime' => filemtime($archivo), 'rev' => $d->_rev]);
