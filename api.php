<?php
require __DIR__ . '/lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
same_origin_or_die();

function out(array $d, int $code = 200): never {
    http_response_code($code);
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}

function clean_title(?string $t): string {
    return mb_substr(trim((string)$t), 0, 120);
}

const ATTR_OK = [
    'color'   => ['rojo', 'naranja', 'amarillo', 'verde', 'azul', 'violeta', 'rosa', 'marron', 'negro', 'blanco'],
    'pattern' => ['liso', 'rayas', 'puntos'],
    'size'    => ['chico', 'mediano', 'grande'],
];
function clean_attr(string $k): string {
    $v = trim((string)($_POST[$k] ?? ''));
    return in_array($v, ATTR_OK[$k], true) ? $v : '';
}

function need_login(): array {
    $v = viewer();
    if (!$v) out(['error' => 'auth'], 401);
    return $v;
}

/** Una cosa que el que mira puede editar (la suya, o cualquiera si es admin). */
function item_for_edit(int $id): array {
    need_login();
    $st = db()->prepare('SELECT * FROM items WHERE id = ?');
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) out(['error' => 'No existe'], 404);
    if (!can_edit_user((int)$row['user_id'])) out(['error' => 'No tenés permiso para editar esto'], 403);
    return $row;
}

/** Un cuento que el que mira puede editar (el suyo, o cualquiera si es admin). */
function story_for_edit(int $id): array {
    need_login();
    $s = story_by_id($id);
    if (!$s || $s['deleted_at'] !== null) out(['error' => 'No existe ese cuento'], 404);
    if (!can_edit_user((int)$s['user_id'])) out(['error' => 'No tenés permiso para editar esto'], 403);
    return $s;
}

$a  = $_POST['action'] ?? $_GET['action'] ?? 'list';
$db = db();

try {
    switch ($a) {
        case 'list':   // ?u=ID de un chico, o u=all para las cosas de todos los que puede ver
            $u = (string)($_GET['u'] ?? '');
            if ($u === 'all') {
                $ids = viewable_user_ids();
            } else {
                $row = user_by_id((int)$u);
                if (!$row || !can_view_user($row)) out(['error' => viewer() ? 'No permitido' : 'auth'], viewer() ? 403 : 401);
                $ids = [(int)$row['id']];
            }
            if (!$ids) out(['items' => []]);
            $in = implode(',', array_map('intval', $ids));
            $rows = $db->query("SELECT id, user_id, collection_id, title, file, created_at, color, pattern, size, kind
                                FROM items WHERE deleted_at IS NULL AND user_id IN ($in) ORDER BY id DESC")->fetchAll();
            out(['items' => $rows]);

        case 'add':
            $v = need_login();
            $target = is_admin($v) ? (int)($_POST['user_id'] ?? 0) : (int)$v['id'];
            $tu = user_by_id($target);
            if (!$tu || $tu['role'] !== 'kid') out(['error' => 'Falta elegir de quién es'], 400);
            $uid = preg_replace('/[^a-zA-Z0-9-]/', '', $_POST['uid'] ?? '') ?: bin2hex(random_bytes(6));
            $st = $db->prepare('SELECT id FROM items WHERE uid = ?');
            $st->execute([$uid]);
            if ($row = $st->fetch()) out(['ok' => true, 'id' => (int)$row['id'], 'dup' => true]); // reintento de la cola offline
            $file = save_photo($_FILES['photo'] ?? []);
            $cid = (int)($_POST['collection_id'] ?? 0);
            $col = ($cid && ($c = collection_owned($cid, $target))) ? $c : first_collection($target);
            $st = $db->prepare('INSERT INTO items (user_id, collection_id, uid, title, file, created_at) VALUES (?,?,?,?,?,?)');
            $st->execute([$target, $col['id'], $uid, clean_title($_POST['title'] ?? ''), $file, gmdate('c')]);
            out(['ok' => true, 'id' => (int)$db->lastInsertId()]);

        case 'update':  // nombre + cómo es
            $it = item_for_edit((int)($_POST['id'] ?? 0));
            $cid = (int)($_POST['collection_id'] ?? 0);   // mover a otra colección (solo entre las del mismo chico)
            $newCol = ($cid && collection_owned($cid, (int)$it['user_id'])) ? $cid : (int)$it['collection_id'];
            $st = $db->prepare('UPDATE items SET title = ?, color = ?, pattern = ?, size = ?, kind = ?, collection_id = ? WHERE id = ?');
            $st->execute([
                clean_title($_POST['title'] ?? ''), clean_attr('color'), clean_attr('pattern'), clean_attr('size'),
                mb_substr(mb_strtolower(clean_title($_POST['kind'] ?? '')), 0, 40), $newCol, $it['id'],
            ]);
            out(['ok' => true]);

        case 'collections':   // ?u=ID de un chico, o u=all
            $u = (string)($_GET['u'] ?? '');
            if ($u === 'all') {
                $ids = viewable_user_ids();
            } else {
                $row = user_by_id((int)$u);
                if (!$row || !can_view_user($row)) out(['error' => viewer() ? 'No permitido' : 'auth'], viewer() ? 403 : 401);
                $ids = [(int)$row['id']];
            }
            if (!$ids) out(['collections' => []]);
            $in = implode(',', array_map('intval', $ids));
            out(['collections' => $db->query("SELECT id, user_id, name, icon, noun FROM collections WHERE user_id IN ($in) ORDER BY user_id, pos, id")->fetchAll()]);

        case 'col_add':
            $v = need_login();
            $target = is_admin($v) ? (int)($_POST['user_id'] ?? 0) : (int)$v['id'];
            $tu = user_by_id($target);
            if (!$tu || $tu['role'] !== 'kid') out(['error' => 'Falta elegir de quién es'], 400);
            $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 80);
            if ($name === '') out(['error' => 'Falta el nombre de la colección'], 400);
            $c = new_collection($target, $name, mb_substr(trim((string)($_POST['icon'] ?? '')), 0, 8) ?: '⭐',
                                mb_substr(trim((string)($_POST['noun'] ?? '')), 0, 40) ?: 'cosa');
            out(['ok' => true, 'id' => $c['id']]);

        case 'col_save':
        case 'col_del':
            need_login();
            $st = $db->prepare('SELECT * FROM collections WHERE id = ?');
            $st->execute([(int)($_POST['id'] ?? 0)]);
            $c = $st->fetch();
            if (!$c) out(['error' => 'No existe esa colección'], 404);
            if (!can_edit_user((int)$c['user_id'])) out(['error' => 'No tenés permiso para editar esto'], 403);
            if ($a === 'col_del') {
                $n = $db->prepare('SELECT COUNT(*) FROM items WHERE collection_id = ?');
                $n->execute([$c['id']]);
                if ((int)$n->fetchColumn() > 0) out(['error' => 'Todavía tiene fotos adentro. Movelas a otra colección y después la borrás.'], 400);
                $db->prepare('DELETE FROM collections WHERE id = ?')->execute([$c['id']]);
                out(['ok' => true]);
            }
            $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 80);
            if ($name === '') out(['error' => 'Falta el nombre de la colección'], 400);
            $db->prepare('UPDATE collections SET name = ?, icon = ?, noun = ? WHERE id = ?')->execute([
                $name, mb_substr(trim((string)($_POST['icon'] ?? '')), 0, 8) ?: '⭐',
                mb_substr(trim((string)($_POST['noun'] ?? '')), 0, 40) ?: 'cosa', $c['id'],
            ]);
            out(['ok' => true]);

        case 'profile':   // la presentación: todo opcional
            $v = need_login();
            $target = is_admin($v) ? (int)($_POST['user_id'] ?? 0) : (int)$v['id'];
            $tu = user_by_id($target);
            if (!$tu || $tu['role'] !== 'kid') out(['error' => 'Falta elegir de quién es'], 400);
            $fav = (int)($_POST['fav'] ?? 0);
            if ($fav) {
                $st = $db->prepare('SELECT id FROM items WHERE id = ? AND user_id = ? AND deleted_at IS NULL');
                $st->execute([$fav, $target]);
                if (!$st->fetch()) $fav = 0;
            }
            $color = (string)($_POST['color'] ?? '');
            $db->prepare('UPDATE users SET bio_like = ?, bio_fav = ?, bio_color = ?, bio_msg = ? WHERE id = ?')->execute([
                mb_substr(trim((string)($_POST['like'] ?? '')), 0, 200), $fav, isset(COLOR_NAMES[$color]) ? $color : '',
                mb_substr(trim((string)($_POST['msg'] ?? '')), 0, 300), $target,
            ]);
            out(['ok' => true]);

        case 'photo':
            $it = item_for_edit((int)($_POST['id'] ?? 0));
            $new = save_photo($_FILES['photo'] ?? []);
            $db->prepare('UPDATE items SET file = ? WHERE id = ?')->execute([$new, $it['id']]);
            drop_photo($it['file']);
            out(['ok' => true]);

        case 'trash':   // va a la papelera; solo el administrador la vacía o devuelve
            $it = item_for_edit((int)($_POST['id'] ?? 0));
            $db->prepare('UPDATE items SET deleted_at = ? WHERE id = ?')->execute([gmdate('c'), $it['id']]);
            out(['ok' => true]);

        /* ----------------------- cuentos ----------------------- */
        case 'story_get':   // el cuento completo: borradores solo para su autor y el admin
            $s = story_by_id((int)($_GET['id'] ?? 0));
            if (!$s || !can_view_story($s)) out(['error' => viewer() ? 'No se encuentra' : 'auth'], viewer() ? 404 : 401);
            out(['story' => story_payload($s)]);

        case 'story_new':
            $v = need_login();
            $target = is_admin($v) ? (int)($_POST['user_id'] ?? 0) : (int)$v['id'];
            $tu = user_by_id($target);
            if (!$tu || $tu['role'] !== 'kid') out(['error' => 'Falta elegir de quién es'], 400);
            $now = gmdate('c');
            $db->prepare("INSERT INTO stories (user_id, title, status, design, created_at, updated_at) VALUES (?,?, 'draft', ?, ?, ?)")
               ->execute([$target, mb_substr(trim((string)($_POST['title'] ?? '')), 0, 80) ?: 'Mi cuento', json_encode(DESIGN_DEFAULT), $now, $now]);
            out(['ok' => true, 'id' => (int)$db->lastInsertId()]);

        case 'story_save':       // título, dedicatoria y "sobre el autor"
            $s = story_for_edit((int)($_POST['id'] ?? 0));
            $title = mb_substr(trim((string)($_POST['title'] ?? $s['title'])), 0, 80);
            $db->prepare('UPDATE stories SET title = ?, dedication = ?, about = ?, updated_at = ? WHERE id = ?')->execute([
                $title !== '' ? $title : 'Mi cuento',
                mb_substr(trim((string)($_POST['dedication'] ?? $s['dedication'])), 0, 200),
                mb_substr(trim((string)($_POST['about'] ?? $s['about'])), 0, 300), gmdate('c'), $s['id'],
            ]);
            out(['ok' => true]);

        case 'story_design':     // estilo, diseño de las viñetas, forma de las fotos, tamaño de página, letra
            $s = story_for_edit((int)($_POST['id'] ?? 0));
            $d = story_design_clean($_POST);
            $db->prepare('UPDATE stories SET design = ?, updated_at = ? WHERE id = ?')->execute([json_encode($d), gmdate('c'), $s['id']]);
            out(['ok' => true, 'design' => $d]);

        case 'story_status':
            $s = story_for_edit((int)($_POST['id'] ?? 0));
            $status = ($_POST['status'] ?? '') === 'published' ? 'published' : 'draft';
            if ($status === 'published') {
                $n = $db->prepare('SELECT COUNT(*) FROM panels WHERE story_id = ?');
                $n->execute([$s['id']]);
                if ((int)$n->fetchColumn() < 1) out(['error' => 'Agregá al menos una viñeta antes de publicar'], 400);
            }
            $db->prepare('UPDATE stories SET status = ?, updated_at = ? WHERE id = ?')->execute([$status, gmdate('c'), $s['id']]);
            out(['ok' => true, 'status' => $status]);

        case 'story_del':        // va a la papelera; solo el administrador la devuelve o borra para siempre
            $s = story_for_edit((int)($_POST['id'] ?? 0));
            $db->prepare('UPDATE stories SET deleted_at = ? WHERE id = ?')->execute([gmdate('c'), $s['id']]);
            out(['ok' => true]);

        case 'panel_add':
        case 'panel_save':
            if ($a === 'panel_add') {
                $s = story_for_edit((int)($_POST['story_id'] ?? 0));
            } else {
                $st = $db->prepare('SELECT * FROM panels WHERE id = ?');
                $st->execute([(int)($_POST['id'] ?? 0)]);
                $p = $st->fetch();
                if (!$p) out(['error' => 'No existe esa viñeta'], 404);
                $s = story_for_edit((int)$p['story_id']);
            }
            $body = mb_substr(trim((string)($_POST['text'] ?? '')), 0, 300);
            $itemId = (int)($_POST['item_id'] ?? 0);
            if ($itemId) {   // la foto tiene que ser del mismo autor y no estar en la papelera
                $st = $db->prepare('SELECT id FROM items WHERE id = ? AND user_id = ? AND deleted_at IS NULL');
                $st->execute([$itemId, $s['user_id']]);
                if (!$st->fetch()) $itemId = 0;
            }
            if ($itemId === 0 && $body === '') out(['error' => 'Elegí una foto o escribí algo'], 400);
            if ($a === 'panel_add') {
                $m = $db->prepare('SELECT COALESCE(MAX(pos), 0) + 1 FROM panels WHERE story_id = ?');
                $m->execute([$s['id']]);
                $db->prepare('INSERT INTO panels (story_id, pos, item_id, body) VALUES (?,?,?,?)')->execute([$s['id'], (int)$m->fetchColumn(), $itemId, $body]);
                $pid = (int)$db->lastInsertId();
            } else {
                $db->prepare('UPDATE panels SET item_id = ?, body = ? WHERE id = ?')->execute([$itemId, $body, $p['id']]);
                $pid = (int)$p['id'];
            }
            $db->prepare('UPDATE stories SET updated_at = ? WHERE id = ?')->execute([gmdate('c'), $s['id']]);
            out(['ok' => true, 'id' => $pid]);

        case 'panel_del':
        case 'panel_move':
            $st = $db->prepare('SELECT * FROM panels WHERE id = ?');
            $st->execute([(int)($_POST['id'] ?? 0)]);
            $p = $st->fetch();
            if (!$p) out(['error' => 'No existe esa viñeta'], 404);
            $s = story_for_edit((int)$p['story_id']);
            if ($a === 'panel_del') {
                $db->prepare('DELETE FROM panels WHERE id = ?')->execute([$p['id']]);
            } else {
                $ids = array_column($db->query('SELECT id FROM panels WHERE story_id = ' . (int)$s['id'] . ' ORDER BY pos, id')->fetchAll(), 'id');
                $i = array_search($p['id'], $ids);
                $j = $i + ((int)($_POST['dir'] ?? 0) < 0 ? -1 : 1);
                if ($i !== false && $j >= 0 && $j < count($ids)) { [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]]; }
                $upd = $db->prepare('UPDATE panels SET pos = ? WHERE id = ?');
                foreach ($ids as $n => $id) $upd->execute([$n + 1, $id]);
            }
            $db->prepare('UPDATE stories SET updated_at = ? WHERE id = ?')->execute([gmdate('c'), $s['id']]);
            out(['ok' => true]);

        default:
            out(['error' => 'Acción desconocida'], 400);
    }
} catch (Throwable $e) {
    out(['error' => $e->getMessage()], 400);
}
