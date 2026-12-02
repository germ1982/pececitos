<?php
// Juegos con las cosas de un chico (?u=ID) o de todos los que se pueden ver (?u=all).
require __DIR__ . '/lib.php';
$v = viewer();
if (!$v && !site_public()) { header('Location: login.php'); exit; }

$u = (string)($_GET['u'] ?? '');
if ($u === '') $u = ($v && !is_admin($v)) ? (string)$v['id'] : 'all';
if ($u === 'all') {
    $label = 'las cosas de todos';
    $back = 'index.php';
} else {
    $row = user_by_id((int)$u);
    if (!$row || $row['role'] !== 'kid' || !can_view_user($row)) { http_response_code(404); header('Location: index.php'); exit; }
    $u = (string)$row['id'];
    $label = 'las cosas de ' . $row['nick'];
    $back = ($v && (int)$v['id'] === (int)$row['id']) ? 'app.php' : 'kid.php?u=' . $row['id'];
}

page_head('Juegos · ' . site_title(), ['pwa' => true]);
?>
<header class="top">
    <h1 id="gameTitle">🎮 Juegos</h1>
    <div class="row" style="margin:0">
        <button class="btn ghost small" id="back" hidden>← Juegos</button>
        <a class="btn ghost small" href="<?= h($back) ?>">Salir</a>
    </div>
</header>
<main>
    <p class="count" id="gameWith">Jugando con <?= h($label) ?></p>
    <div id="scope" class="colbar" hidden aria-label="Elegí la colección"></div>
    <section id="menu" class="menu"></section>
    <section id="stage" hidden></section>
</main>
<?= site_footer(false) ?>
<div class="toast" id="toast" role="status" aria-live="polite"></div>
<script>window.PV_GAMES = <?= json_encode([
    'u'    => $u,
    'cols' => $u === 'all' ? [] : array_map(fn($c) => ['id' => (int)$c['id'], 'name' => $c['name'], 'icon' => $c['icon'], 'noun' => $c['noun']], collections_of((int)$u)),
], JSON_UNESCAPED_UNICODE) ?>;</script>
<script src="common.js"></script>
<script src="games.js"></script>
</body>
</html>
