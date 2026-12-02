<?php
// Datos de la app instalable. El nombre sigue al «Título del sitio» del panel de administración.
require __DIR__ . '/lib.php';
header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: no-cache');

$name = site_title();
$short = $name;
if (mb_strlen($short) > 12) {            // el nombre corto (debajo del ícono del celular) tiene que ser cortito
    $words = preg_split('/\s+/u', $name);
    usort($words, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
    $short = mb_substr($words[0], 0, 12);
}

echo json_encode([
    'name' => $name,
    'short_name' => $short,
    'start_url' => 'app.php',
    'scope' => './',
    'display' => 'standalone',
    'orientation' => 'portrait',
    'background_color' => '#eaf6fb',
    'theme_color' => '#eaf6fb',
    'lang' => 'es',
    'icons' => [
        ['src' => 'icon.php?s=192', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any maskable'],
        ['src' => 'icon.php?s=512', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
