<?php
// Sirve las fotos solo a quien tiene permiso de ver el espacio de su dueño.
require __DIR__ . '/lib.php';
$f = preg_replace('/[^a-f0-9]/', '', $_GET['f'] ?? '');
if ($f === '') { http_response_code(404); exit; }

$st = db()->prepare('SELECT user_id, deleted_at FROM items WHERE file = ?');
$st->execute([$f]);
$it = $st->fetch();
$owner = $it ? user_by_id((int)$it['user_id']) : null;
if (!$it || !$owner) { http_response_code(404); exit; }
if ($it['deleted_at'] !== null ? !can_edit_user((int)$owner['id']) : !can_view_user($owner)) {
    http_response_code(viewer() ? 403 : 401);
    exit;
}

$p = IMG_DIR . '/' . (isset($_GET['t']) ? 't_' : '') . $f . '.jpg';
if (!is_file($p)) { http_response_code(404); exit; }
header('Content-Type: image/jpeg');
header('Cache-Control: private, max-age=31536000, immutable'); // el nombre cambia si se reemplaza la foto
header('Content-Length: ' . filesize($p));
readfile($p);
