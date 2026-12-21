<?php
// Plano del mapa (orden en árbol, zonas/racks, fondo y líneas con quiebres): solo con sesión iniciada
require __DIR__ . '/lib.php';
requiere_login();
$csrf = $_SESSION['csrf'];
session_write_close();
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
echo str_replace('__CSRF__', h($csrf), (string)file_get_contents(__DIR__ . '/plano.html'));
