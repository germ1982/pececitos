<?php
declare(strict_types=1);

const DATA_DIR = __DIR__ . '/data';
const IMG_DIR  = __DIR__ . '/data/img';

const AVATAR_EMOJIS = ['🐟', '🐠', '🐙', '🦋', '🐞', '🐢', '🦊', '🐼', '🐯', '🦁', '🐸', '🐵',
                       '🦄', '🐶', '🐱', '🐰', '🚗', '🚀', '⭐', '🌈', '🍎', '⚽', '🎨', '🦖'];
const AVATAR_COLORS = ['#ffb74d', '#4fc3f7', '#81c784', '#f48fb1', '#ba68c8', '#ffd54f', '#e57373', '#90a4ae'];

function cfg(): array {
    static $c = null;
    return $c ??= require __DIR__ . '/config.php';
}

function is_mysql(): bool {
    return !empty(cfg()['db_host']);
}

/* =====================================================================
 *  Base de datos: MySQL si config.php tiene db_host; si no, SQLite (para probar en la PC)
 * ===================================================================== */
function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    if (!is_dir(IMG_DIR)) mkdir(IMG_DIR, 0775, true);
    $c = cfg();
    $opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
    if (is_mysql()) {
        $pdo = new PDO(
            'mysql:host=' . $c['db_host'] . ';dbname=' . $c['db_name'] . ';charset=utf8mb4',
            $c['db_user'], $c['db_pass'] ?? '', $opts
        );
    } else {
        // el nombre lleva un trozo secreto: nadie lo adivina aunque falle el .htaccess
        $name = 'pececitos-' . substr(hash('sha256', (string)($c['secret'] ?? '')), 0, 16) . '.sqlite';
        $pdo = new PDO('sqlite:' . DATA_DIR . '/' . $name, null, null, $opts);
    }
    ensure_schema($pdo);
    return $pdo;
}

function ensure_schema(PDO $pdo): void {
    try {
        if ((int)$pdo->query("SELECT v FROM settings WHERE k = 'schema'")->fetchColumn() >= 5) return;
    } catch (Throwable $e) { /* todavía no existe: se crea abajo */ }

    $my   = is_mysql();
    $pk   = $my ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $nick = $my ? 'VARCHAR(40) NOT NULL UNIQUE' : 'VARCHAR(40) NOT NULL UNIQUE COLLATE NOCASE';
    $tail = $my ? ' DEFAULT CHARSET=utf8mb4' : '';

    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (k VARCHAR(40) PRIMARY KEY, v TEXT)$tail");
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id $pk,
        role VARCHAR(10) NOT NULL DEFAULT 'kid',
        username VARCHAR(40) NULL UNIQUE,
        nick $nick,
        emoji VARCHAR(16) NOT NULL DEFAULT '🐟',
        color VARCHAR(9) NOT NULL DEFAULT '#4fc3f7',
        pass_hash VARCHAR(255) NULL,
        visible TINYINT NOT NULL DEFAULT 1,
        active TINYINT NOT NULL DEFAULT 1,
        sv INT NOT NULL DEFAULT 1,
        fails INT NOT NULL DEFAULT 0,
        locked_until INT NOT NULL DEFAULT 0,
        bio_like VARCHAR(200) NOT NULL DEFAULT '',
        bio_fav INT NOT NULL DEFAULT 0,
        bio_color VARCHAR(20) NOT NULL DEFAULT '',
        bio_msg VARCHAR(300) NOT NULL DEFAULT '',
        created_at VARCHAR(40) NOT NULL
    )$tail");
    $pdo->exec("CREATE TABLE IF NOT EXISTS collections (
        id $pk,
        user_id INT NOT NULL,
        name VARCHAR(80) NOT NULL,
        icon VARCHAR(16) NOT NULL DEFAULT '⭐',
        noun VARCHAR(40) NOT NULL DEFAULT 'cosa',
        pos INT NOT NULL DEFAULT 0,
        created_at VARCHAR(40) NOT NULL
    )$tail");
    $pdo->exec("CREATE TABLE IF NOT EXISTS items (
        id $pk,
        user_id INT NOT NULL,
        collection_id INT NOT NULL,
        uid VARCHAR(64) NULL UNIQUE,
        title VARCHAR(255) NOT NULL DEFAULT '',
        file VARCHAR(64) NOT NULL,
        created_at VARCHAR(40) NOT NULL,
        deleted_at VARCHAR(40) NULL,
        color VARCHAR(20) NOT NULL DEFAULT '',
        pattern VARCHAR(20) NOT NULL DEFAULT '',
        size VARCHAR(20) NOT NULL DEFAULT '',
        kind VARCHAR(100) NOT NULL DEFAULT ''
    )$tail");
    // versión 4: los cuentos (historietas): un cuento tiene viñetas, cada una con una foto y un texto
    $pdo->exec("CREATE TABLE IF NOT EXISTS stories (
        id $pk,
        user_id INT NOT NULL,
        title VARCHAR(120) NOT NULL DEFAULT '',
        status VARCHAR(12) NOT NULL DEFAULT 'draft',
        design VARCHAR(400) NOT NULL DEFAULT '',
        dedication VARCHAR(200) NOT NULL DEFAULT '',
        about VARCHAR(300) NOT NULL DEFAULT '',
        created_at VARCHAR(40) NOT NULL,
        updated_at VARCHAR(40) NOT NULL,
        deleted_at VARCHAR(40) NULL
    )$tail");
    foreach (['design' => "VARCHAR(400) NOT NULL DEFAULT ''", 'dedication' => "VARCHAR(200) NOT NULL DEFAULT ''", 'about' => "VARCHAR(300) NOT NULL DEFAULT ''"] as $col => $def) {
        if (!column_exists($pdo, 'stories', $col)) $pdo->exec("ALTER TABLE stories ADD COLUMN $col $def");
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS panels (
        id $pk,
        story_id INT NOT NULL,
        pos INT NOT NULL DEFAULT 0,
        item_id INT NOT NULL DEFAULT 0,
        body VARCHAR(600) NOT NULL DEFAULT ''
    )$tail");

    // versión 3: la presentación de cada chico. Si la base ya existía sin estas columnas, se agregan.
    foreach ([
        'bio_like'  => "VARCHAR(200) NOT NULL DEFAULT ''",
        'bio_fav'   => 'INT NOT NULL DEFAULT 0',
        'bio_color' => "VARCHAR(20) NOT NULL DEFAULT ''",
        'bio_msg'   => "VARCHAR(300) NOT NULL DEFAULT ''",
    ] as $col => $def) {
        if (!column_exists($pdo, 'users', $col)) $pdo->exec("ALTER TABLE users ADD COLUMN $col $def");
    }
    $pdo->exec("REPLACE INTO settings (k, v) VALUES ('schema', '5')");
}

function column_exists(PDO $pdo, string $table, string $col): bool {
    if (is_mysql()) {
        $st = $pdo->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
        $st->execute([$col]);
        return (bool)$st->fetch();
    }
    foreach ($pdo->query("PRAGMA table_info($table)")->fetchAll() as $r) {
        if ($r['name'] === $col) return true;
    }
    return false;
}

/* =====================================================================
 *  Ajustes del sitio
 * ===================================================================== */
function setting(string $k, string $default = ''): string {
    $st = db()->prepare('SELECT v FROM settings WHERE k = ?');
    $st->execute([$k]);
    $v = $st->fetchColumn();
    return $v === false ? $default : (string)$v;
}

function set_setting(string $k, string $v): void {
    db()->prepare('REPLACE INTO settings (k, v) VALUES (?, ?)')->execute([$k, $v]);
}

function site_title(): string {
    return setting('title') ?: (cfg()['title'] ?? 'El Rincón de los Tesoros');
}

/**
 * Datos de la app instalable. El nombre sigue al «Título del sitio».
 * Se guarda como ARCHIVO (manifest.css) y no se arma en cada pedido: el navegador pide el manifiesto sin cookies y
 * algunos hostings gratuitos (InfinityFree) solo dejan pasar así los archivos estáticos .css y .png (el nombre es un truco).
 */
function manifest_data(): array {
    $name = site_title();
    $short = $name;
    if (mb_strlen($short) > 12) {            // el nombre corto (debajo del ícono del celular) tiene que ser cortito
        $words = preg_split('/\s+/u', $name);
        usort($words, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        $short = mb_substr($words[0], 0, 12);
    }
    return [
        'name' => $name, 'short_name' => $short, 'start_url' => 'app.php', 'scope' => './',
        'display' => 'standalone', 'orientation' => 'portrait', 'lang' => 'es',
        'background_color' => '#eaf6fb', 'theme_color' => '#eaf6fb',
        'icons' => [
            ['src' => 'icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any maskable'],
            ['src' => 'icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'],
        ],
    ];
}

/** Escribe manifest.css con el título actual. Devuelve false si no se pudo escribir. */
function write_manifest(): bool {
    $json = json_encode(manifest_data(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    return @file_put_contents(__DIR__ . '/manifest.css', $json . "\n") !== false;
}

function site_public(): bool {
    return setting('public', '1') === '1';
}

/* =====================================================================
 *  Usuarios y sesión
 * ===================================================================== */
function user_by_id(int $id): ?array {
    $st = db()->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function has_admin(): bool {
    return (bool)db()->query("SELECT 1 FROM users WHERE role = 'admin' LIMIT 1")->fetchColumn();
}

function is_admin(?array $u): bool {
    return $u !== null && $u['role'] === 'admin';
}

function make_token(array $u): string {
    $p = $u['id'] . ':' . $u['sv'] . ':' . (time() + 365 * 86400);
    return $p . ':' . hash_hmac('sha256', $p, (string)cfg()['secret']);
}

function login_cookie(string $value, int $expires): void {
    setcookie('pv', $value, [
        'expires' => $expires, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']),
    ]);
}

function start_session_for(array $u): void {
    login_cookie(make_token($u), time() + 365 * 86400);
}

function end_session(): void {
    login_cookie('', time() - 3600);
}

/** El usuario que entró (o null). Vale por un año, hasta que el admin lo cierre. */
function viewer(): ?array {
    static $done = false, $v = null;
    if ($done) return $v;
    $done = true;
    $a = explode(':', (string)($_COOKIE['pv'] ?? ''));
    if (count($a) !== 4) return null;
    [$id, $sv, $exp, $sig] = $a;
    if (!hash_equals(hash_hmac('sha256', "$id:$sv:$exp", (string)cfg()['secret']), $sig) || (int)$exp < time()) return null;
    $u = user_by_id((int)$id);
    if ($u && (int)$u['active'] === 1 && (int)$u['sv'] === (int)$sv) $v = $u;
    return $v;
}

/** Comprueba la clave/PIN con límite de intentos: 5 errores bloquean 10 minutos. */
function check_secret(array $u, string $secret): bool {
    if ((int)$u['locked_until'] > time()) throw new RuntimeException('locked');
    if (!empty($u['pass_hash']) && password_verify($secret, $u['pass_hash'])) {
        db()->prepare('UPDATE users SET fails = 0 WHERE id = ?')->execute([$u['id']]);
        return true;
    }
    $f = (int)$u['fails'] + 1;
    if ($f >= 5) {
        db()->prepare('UPDATE users SET fails = 0, locked_until = ? WHERE id = ?')->execute([time() + 600, $u['id']]);
    } else {
        db()->prepare('UPDATE users SET fails = ? WHERE id = ?')->execute([$f, $u['id']]);
    }
    return false;
}

/* =====================================================================
 *  Permisos
 * ===================================================================== */
/** ¿Puede el que está mirando ver el espacio de este chico? */
function can_view_user(array $u): bool {
    $v = viewer();
    if ($v && (is_admin($v) || (int)$v['id'] === (int)$u['id'])) return true;
    if (!$v && !site_public()) return false;
    return $u['role'] === 'kid' && (int)$u['active'] === 1 && (int)$u['visible'] === 1;
}

/** ¿Puede editar lo de este chico? Solo él mismo y el admin. */
function can_edit_user(int $uid): bool {
    $v = viewer();
    return $v !== null && (is_admin($v) || (int)$v['id'] === $uid);
}

/** IDs de los chicos que el que mira puede ver. */
function viewable_user_ids(): array {
    $v = viewer();
    if (!$v && !site_public()) return [];
    $ids = [];
    foreach (db()->query("SELECT id, visible, active FROM users WHERE role = 'kid'")->fetchAll() as $r) {
        if ((int)$r['active'] !== 1) continue;
        if ((int)$r['visible'] === 1 || ($v && (is_admin($v) || (int)$v['id'] === (int)$r['id']))) $ids[] = (int)$r['id'];
    }
    return $ids;
}

/** Corta los pedidos POST que vienen de otro sitio. */
function same_origin_or_die(): void {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') return;
    $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
    $bad = false;
    if ($site !== '') {
        $bad = !in_array($site, ['same-origin', 'none'], true);
    } elseif (!empty($_SERVER['HTTP_ORIGIN'])) {
        $o = (string)parse_url($_SERVER['HTTP_ORIGIN'], PHP_URL_HOST);
        $h = preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? ''));
        $bad = strcasecmp($o, $h) !== 0;
    }
    if ($bad) { http_response_code(403); exit('Pedido no permitido'); }
}

/* =====================================================================
 *  Colecciones
 * ===================================================================== */
function first_collection(int $uid): array {
    $st = db()->prepare('SELECT * FROM collections WHERE user_id = ? ORDER BY pos, id LIMIT 1');
    $st->execute([$uid]);
    if ($c = $st->fetch()) return $c;
    return new_collection($uid, 'Mis cosas', '⭐', 'cosa');
}

function new_collection(int $uid, string $name, string $icon, string $noun): array {
    $db = db();
    $st = $db->prepare('SELECT COALESCE(MAX(pos), 0) + 1 FROM collections WHERE user_id = ?');
    $st->execute([$uid]);
    $pos = (int)$st->fetchColumn();
    $db->prepare('INSERT INTO collections (user_id, name, icon, noun, pos, created_at) VALUES (?,?,?,?,?,?)')
       ->execute([$uid, $name, $icon, $noun, $pos, gmdate('c')]);
    return ['id' => (int)$db->lastInsertId(), 'user_id' => $uid, 'name' => $name, 'icon' => $icon, 'noun' => $noun, 'pos' => $pos];
}

function collections_of(int $uid): array {
    $st = db()->prepare('SELECT id, user_id, name, icon, noun FROM collections WHERE user_id = ? ORDER BY pos, id');
    $st->execute([$uid]);
    return $st->fetchAll();
}

/** La colección, solo si es de ese chico. */
function collection_owned(int $cid, int $uid): ?array {
    $st = db()->prepare('SELECT * FROM collections WHERE id = ? AND user_id = ?');
    $st->execute([$cid, $uid]);
    return $st->fetch() ?: null;
}

/* =====================================================================
 *  Cuentos
 * ===================================================================== */
/** Opciones de diseño del libro (las plantillas CSS/HTML están en book.css y book.js con estos mismos nombres). */
const DESIGN_OPTS = [
    'theme'  => ['oceano', 'clasico', 'historieta', 'arcoiris', 'sencillo'],
    'layout' => ['grande', 'hist2', 'hist4', 'zigzag', 'globo'],
    'shape'  => ['redondeada', 'cuadrada', 'circulo', 'ovalo', 'hexagono', 'polaroid'],
    'page'   => ['a5v', 'a4v', 'a5h', 'cuadrado'],
    'size'   => ['normal', 'grande', 'enorme'],
];
const DESIGN_DEFAULT = ['theme' => 'oceano', 'layout' => 'grande', 'shape' => 'redondeada', 'page' => 'a5v', 'size' => 'normal', 'pad4' => false, 'bleed' => false];

/** El diseño guardado de un cuento, completando con lo que falte. */
function story_design(string $json): array {
    $in = json_decode($json, true);
    return story_design_clean(is_array($in) ? $in : []);
}

/** Deja solo valores válidos; lo que falte o esté mal toma el valor por defecto. */
function story_design_clean(array $in): array {
    $out = DESIGN_DEFAULT;
    foreach (DESIGN_OPTS as $k => $allowed) {
        if (isset($in[$k]) && in_array($in[$k], $allowed, true)) $out[$k] = $in[$k];
    }
    foreach (['pad4', 'bleed'] as $k) {
        if (isset($in[$k])) $out[$k] = in_array($in[$k], [true, 1, '1', 'true', 'on'], true);
    }
    return $out;
}

function story_by_id(int $id): ?array {
    $st = db()->prepare('SELECT * FROM stories WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/**
 * ¿Puede ver este cuento? Los borradores solo los ve su autor y el admin;
 * los publicados, cualquiera que pueda ver el espacio de su autor. Los borrados, nadie.
 */
function can_view_story(array $s): bool {
    if ($s['deleted_at'] !== null) return false;
    $owner = user_by_id((int)$s['user_id']);
    if (!$owner) return false;
    if (can_edit_user((int)$owner['id'])) return true;
    return $s['status'] === 'published' && can_view_user($owner);
}

/** El cuento completo, listo para mostrar o armar el PDF. */
function story_payload(array $s): array {
    $owner = user_by_id((int)$s['user_id']);
    $st = db()->prepare('SELECT p.id, p.pos, p.body, p.item_id, i.file, i.title AS item_title
                         FROM panels p LEFT JOIN items i ON i.id = p.item_id AND i.deleted_at IS NULL
                         WHERE p.story_id = ? ORDER BY p.pos, p.id');
    $st->execute([$s['id']]);
    $panels = [];
    foreach ($st->fetchAll() as $p) {
        $panels[] = ['id' => (int)$p['id'], 'text' => (string)$p['body'], 'item_id' => (int)$p['item_id'],
                     'file' => $p['file'] ?: null, 'item_title' => (string)($p['item_title'] ?? '')];
    }
    return [
        'id' => (int)$s['id'], 'title' => (string)$s['title'], 'status' => (string)$s['status'], 'updated_at' => (string)$s['updated_at'],
        'created_at' => (string)$s['created_at'], 'dedication' => (string)$s['dedication'], 'about' => (string)$s['about'],
        'design' => story_design((string)$s['design']),
        'author' => ['id' => (int)$owner['id'], 'nick' => $owner['nick'], 'emoji' => $owner['emoji'], 'color' => $owner['color']],
        'site' => site_title(), 'can_edit' => can_edit_user((int)$owner['id']), 'panels' => $panels,
    ];
}

/* =====================================================================
 *  Presentación del chico: se muestra solo si completó algo
 * ===================================================================== */
const COLOR_NAMES = [
    'rojo' => '#e53935', 'naranja' => '#fb8c00', 'amarillo' => '#fdd835', 'verde' => '#43a047', 'azul' => '#1e88e5',
    'violeta' => '#8e24aa', 'rosa' => '#f06292', 'marron' => '#8d6e63', 'negro' => '#263238', 'blanco' => '#ffffff',
];

/** Lo que el chico completó, o null si no hay nada que mostrar. */
function presentation_of(array $u): ?array {
    $p = ['like' => trim((string)$u['bio_like']), 'msg' => trim((string)$u['bio_msg']), 'color' => '', 'fav' => null];
    if (isset(COLOR_NAMES[$u['bio_color']])) $p['color'] = $u['bio_color'];
    if ((int)$u['bio_fav'] > 0) {
        $st = db()->prepare('SELECT id, title, file FROM items WHERE id = ? AND user_id = ? AND deleted_at IS NULL');
        $st->execute([$u['bio_fav'], $u['id']]);
        $p['fav'] = $st->fetch() ?: null;
    }
    return ($p['like'] !== '' || $p['msg'] !== '' || $p['color'] !== '' || $p['fav']) ? $p : null;
}

/* =====================================================================
 *  Avisos de una sola vez (por ejemplo, el PIN recién creado)
 * ===================================================================== */
function set_flash(string $msg): void {
    setcookie('flash', rawurlencode($msg), ['expires' => time() + 120, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
}

function get_flash(): string {
    if (!isset($_COOKIE['flash'])) return '';
    $m = rawurldecode((string)$_COOKIE['flash']);
    setcookie('flash', '', ['expires' => time() - 3600, 'path' => '/']);
    return $m;
}

/* =====================================================================
 *  HTML común
 * ===================================================================== */
function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function page_head(string $title, array $o = []): void {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="es"><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
       . '<meta name="robots" content="noindex, nofollow"><meta name="theme-color" content="#eaf6fb">'
       . '<title>' . h($title) . '</title><link rel="icon" href="icon-192.png"><link rel="stylesheet" href="style.css">';
    foreach (($o['css'] ?? []) as $css) {
        echo '<link rel="stylesheet" href="' . h($css) . '">';
    }
    // todas las pantallas son parte de la app: se puede instalar desde cualquiera
    echo '<link rel="manifest" href="manifest.css" crossorigin="use-credentials"><link rel="apple-touch-icon" href="icon-192.png">';
    echo '</head><body class="' . h($o['body'] ?? '') . '">';
}

/** El diálogo para editar una foto (lo maneja itemedit.js). Lo usan app.php y kid.php. */
function edit_dialog(): string {
    return <<<'HTML'
<dialog id="editDlg">
    <img class="preview" id="editImg" alt="">
    <div class="row">
        <input type="text" id="editTitle" placeholder="¿Cómo se llama?" maxlength="120" autocomplete="off">
        <button class="mic" type="button" data-mic="editTitle" hidden aria-label="Hablar">🎤</button>
        <button class="mic speak" type="button" id="editSpeak" aria-label="Escuchar el nombre">🔊</button>
    </div>
    <div class="attrs">
        <div class="lbl">Color</div>
        <div class="opts" id="optColor"></div>
        <div class="lbl">Dibujo</div>
        <div class="opts" id="optPattern"></div>
        <div class="lbl">Tamaño</div>
        <div class="opts" id="optSize"></div>
        <div class="lbl">Tipo</div>
        <input type="text" id="editKind" placeholder="Inventá el tipo (ej: payaso)" maxlength="40" autocomplete="off">
        <div class="lbl" id="editColLbl">Colección</div>
        <select id="editCol" class="selbox"></select>
    </div>
    <div class="row">
        <button class="btn sea small" id="editSave">Guardar</button>
        <label class="btn ghost small" for="editFile">📷 Sacar otra</label>
        <input type="file" id="editFile" accept="image/*" capture="environment" hidden>
        <label class="btn ghost small" for="editFileGal">🖼 Del teléfono</label>
        <input type="file" id="editFileGal" accept="image/*" hidden>
    </div>
    <div class="row end">
        <button class="btn danger small" id="editTrash">🗑 Borrar</button>
        <button class="btn ghost small" id="editClose">Cerrar</button>
    </div>
</dialog>
<div class="toast" id="toast" role="status" aria-live="polite"></div>
HTML;
}

/** Pie de página con el crédito de G.E.R.M. (mismo enlace que el sitio del catering). $nav = accesos rápidos. */
function site_footer(bool $nav = true): string {
    $links = '';
    if ($nav) {
        $links = '<nav class="pie-nav" aria-label="Accesos">'
            . '<a href="index.php">🏠 Inicio</a><a href="cuentos.php?u=all">📖 Cuentos</a><a href="games.php?u=all">🎮 Juegos</a>'
            . (viewer() ? '' : '<a href="login.php" rel="nofollow">🔑 Entrar</a>') . '</nav>';
    }
    return '<footer class="pie noprint"><div class="pie-in">' . $links
        . '<p class="pie-credit"><span aria-hidden="true">🐟</span> '
        . '<a href="https://germ1982.github.io/germweb/" target="_blank" rel="noopener">&copy; G.E.R.M. Servicios En Informática ' . date('Y') . '</a></p>'
        . '<p class="pie-sub">' . h(site_title()) . ' · para jugar, leer y contar historias</p>'
        . '<p><button type="button" class="btn small ghost" id="pwaInstall" hidden>📲 Instalar la app</button></p>'
        . '</div></footer><script src="pwa.js"></script>';
}

function avatar(array $u, string $cls = ''): string {
    return '<span class="avatar ' . h($cls) . '" style="background:' . h($u['color']) . '">' . h($u['emoji']) . '</span>';
}

/** Botones de la derecha de la barra de arriba, según quién entró. */
function nav_buttons(): string {
    $v = viewer();
    if (!$v) return '<a class="btn ghost small" href="login.php">Entrar</a>';
    $mine = is_admin($v) ? '<a class="btn ghost small" href="admin.php">⚙️ Administrar</a>'
                         : '<a class="btn ghost small" href="app.php">📷 Mi espacio</a>';
    return $mine . ' <a class="btn ghost small" href="logout.php">Salir</a>';
}

/* =====================================================================
 *  Fotos
 * ===================================================================== */
function fit(GdImage $im, int $max): GdImage {
    $w = imagesx($im); $h = imagesy($im);
    if (max($w, $h) <= $max) return $im;
    $r = $max / max($w, $h);
    return imagescale($im, (int)round($w * $r), (int)round($h * $r));
}

/** Valida y vuelve a guardar la foto (borra datos EXIF/ubicación). Devuelve el nombre base. */
function save_photo(array $f): string {
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new RuntimeException('La foto no llegó');
    $info = @getimagesize($f['tmp_name']);
    if (!$info) throw new RuntimeException('Eso no es una imagen');
    $src = match ($info[2]) {
        IMAGETYPE_JPEG => imagecreatefromjpeg($f['tmp_name']),
        IMAGETYPE_PNG  => imagecreatefrompng($f['tmp_name']),
        IMAGETYPE_WEBP => imagecreatefromwebp($f['tmp_name']),
        default        => throw new RuntimeException('Formato no permitido'),
    };
    // Si el celular dejó la foto "acostada" con una marca EXIF, se endereza antes de borrarla
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $ori   = (int)(@exif_read_data($f['tmp_name'])['Orientation'] ?? 1);
        $angle = [3 => 180, 6 => -90, 8 => 90][$ori] ?? 0;
        if ($angle !== 0 && ($rot = imagerotate($src, $angle, 0)) !== false) $src = $rot;
    }
    $src  = fit($src, 1280);
    $name = bin2hex(random_bytes(8));
    imagejpeg($src, IMG_DIR . "/$name.jpg", 80);
    imagejpeg(fit($src, 400), IMG_DIR . "/t_$name.jpg", 75);
    return $name;
}

function drop_photo(string $name): void {
    foreach ([IMG_DIR . "/$name.jpg", IMG_DIR . "/t_$name.jpg"] as $p) {
        if (is_file($p)) @unlink($p);
    }
}
