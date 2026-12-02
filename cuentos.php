<?php
// Lista de cuentos de un chico (?u=ID) o de todos (?u=all).
require __DIR__ . '/lib.php';
$v = viewer();
if (!$v && !site_public()) { header('Location: login.php'); exit; }

$u = (string)($_GET['u'] ?? '');
if ($u === '') $u = ($v && !is_admin($v)) ? (string)$v['id'] : 'all';
$owner = null;
if ($u === 'all') {
    $ids = viewable_user_ids();
    $heading = 'Cuentos de todos';
    $back = 'index.php';
} else {
    $owner = user_by_id((int)$u);
    if (!$owner || $owner['role'] !== 'kid' || !can_view_user($owner)) { http_response_code(404); header('Location: index.php'); exit; }
    $ids = [(int)$owner['id']];
    $heading = 'Cuentos de ' . $owner['nick'];
    $back = 'kid.php?u=' . (int)$owner['id'];
}

$stories = [];
if ($ids) {
    $in = implode(',', array_map('intval', $ids));
    $rows = db()->query("SELECT s.id, s.title, s.status, s.user_id, u.nick, u.emoji, u.color,
            (SELECT COUNT(*) FROM panels p WHERE p.story_id = s.id) AS n,
            (SELECT i.file FROM panels p JOIN items i ON i.id = p.item_id AND i.deleted_at IS NULL
              WHERE p.story_id = s.id ORDER BY p.pos, p.id LIMIT 1) AS cover
            FROM stories s JOIN users u ON u.id = s.user_id
            WHERE s.deleted_at IS NULL AND s.user_id IN ($in) ORDER BY s.updated_at DESC")->fetchAll();
    foreach ($rows as $r) {
        if ($r['status'] === 'published' || can_edit_user((int)$r['user_id'])) $stories[] = $r;
    }
}
// ¿Puede crear cuentos acá? El chico en el suyo; el admin en el de cualquiera.
$canCreate = $owner && can_edit_user((int)$owner['id']);

page_head($heading . ' · ' . site_title());
?>
<header class="top">
    <h1>📖 <?= h($heading) ?></h1>
    <div class="row" style="margin:0">
        <a class="btn ghost small" href="<?= h($back) ?>">← Volver</a>
        <?= nav_buttons() ?>
    </div>
</header>
<main>
<?php if ($canCreate): ?>
    <form method="post" action="editor.php" style="margin:0 0 18px">
        <input type="hidden" name="action" value="new">
        <input type="hidden" name="user_id" value="<?= (int)$owner['id'] ?>">
        <button class="btn">➕ Escribir un cuento nuevo</button>
    </form>
<?php endif; ?>

<?php if (!$stories): ?>
    <div class="empty-state"><div class="logo">📖</div>Todavía no hay cuentos<?= $canCreate ? '.<br>¡Empezá el primero!' : '.' ?></div>
<?php else: ?>
    <section class="grid">
    <?php foreach ($stories as $s): ?>
        <a class="card storycard" href="cuento.php?id=<?= (int)$s['id'] ?>">
            <?php if ($s['cover']): ?>
                <img loading="lazy" src="img.php?f=<?= h($s['cover']) ?>&t=1" alt="">
            <?php else: ?>
                <div class="nocover">📖</div>
            <?php endif; ?>
            <div class="t"><?= h($s['title'] ?: 'Sin título') ?>
                <div class="count"><?= avatar($s, 'tiny') ?> <?= h($s['nick']) ?> · <?= (int)$s['n'] ?> viñetas</div>
                <?php if ($s['status'] !== 'published'): ?><span class="badge">borrador</span><?php endif; ?>
            </div>
        </a>
    <?php endforeach; ?>
    </section>
<?php endif; ?>
</main>
<?= site_footer() ?>
</body>
</html>
