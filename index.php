<?php
require __DIR__ . '/lib.php';
$v = viewer();
if (!$v && !site_public()) { header('Location: login.php'); exit; }

$sql = "SELECT u.id, u.nick, u.emoji, u.color, u.visible,
        (SELECT COUNT(*) FROM items i WHERE i.user_id = u.id AND i.deleted_at IS NULL) AS n,
        (SELECT c.name FROM collections c WHERE c.user_id = u.id ORDER BY c.pos, c.id LIMIT 1) AS cname,
        (SELECT c.icon FROM collections c WHERE c.user_id = u.id ORDER BY c.pos, c.id LIMIT 1) AS cicon
        FROM users u WHERE u.role = 'kid' AND u.active = 1";
$params = [];
if (!is_admin($v)) {
    $sql .= ' AND (u.visible = 1' . ($v ? ' OR u.id = ?' : '') . ')';
    if ($v) $params[] = $v['id'];
}
$st = db()->prepare($sql . ' ORDER BY u.nick');
$st->execute($params);
$kids = $st->fetchAll();

page_head(site_title());
?>
<header class="top">
    <h1>🐟 <?= h(site_title()) ?></h1>
    <div class="row" style="margin:0"><?= nav_buttons() ?></div>
</header>
<main>
<?php if (!has_admin()): ?>
    <p class="flash">Este sitio todavía no está configurado. ¿Sos quien lo administra? <a href="instalar.php">Configurarlo ahora</a></p>
<?php endif; ?>
<?php if (!$kids): ?>
    <div class="empty-state"><div class="logo">🐟</div>Todavía no hay nadie.<br>¡Pronto van a llegar!</div>
<?php else: ?>
    <p class="count"><?= count($kids) ?> <?= count($kids) === 1 ? 'chico' : 'chicos' ?> · tocá una tarjeta para ver su colección</p>
    <section class="grid kids">
    <?php foreach ($kids as $k): ?>
        <a class="kidcard" href="kid.php?u=<?= (int)$k['id'] ?>">
            <?= avatar($k, 'lg') ?>
            <span class="nick"><?= h($k['nick']) ?></span>
            <span class="cnt"><?= h(($k['cicon'] ?? '') . ' ' . ($k['cname'] ?? '')) ?> · <?= (int)$k['n'] ?></span>
            <?php if (!(int)$k['visible']): ?><span class="badge">oculto al público</span><?php endif; ?>
        </a>
    <?php endforeach; ?>
    </section>
    <p style="text-align:center;margin-top:28px" class="row">
        <a class="btn sea" href="games.php?u=all">🎮 Jugar con las cosas de todos</a>
        <a class="btn sea" href="cuentos.php?u=all">📖 Cuentos de todos</a>
    </p>
<?php endif; ?>
</main>
<?= site_footer() ?>
</body>
</html>
