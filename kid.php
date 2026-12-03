<?php
require __DIR__ . '/lib.php';
$u = user_by_id((int)($_GET['u'] ?? 0));
if (!$u || $u['role'] !== 'kid' || !can_view_user($u)) {
    if (!viewer() && !site_public()) { header('Location: login.php'); exit; }
    http_response_code(404);
    page_head('No encontrado');
    echo '<main><div class="empty-state"><div class="logo">🐟</div>No encontramos esa página.<br><br><a class="btn" href="index.php">Volver al inicio</a></div></main>' . site_footer() . '
</body></html>';
    exit;
}
$db = db();
$st = $db->prepare('SELECT * FROM collections WHERE user_id = ? ORDER BY pos, id');
$st->execute([$u['id']]);
$cols = $st->fetchAll();
$canEdit = can_edit_user((int)$u['id']);
$isAdmin = is_admin(viewer());
$pres = presentation_of($u);   // null si el chico no completó nada: entonces no se muestra

page_head($u['nick'] . ' · ' . site_title());
?>
<header class="top">
    <div class="who">
        <?= avatar($u, 'mid') ?>
        <div>
            <h1><?= h($u['nick']) ?></h1>
            <?php if (!(int)$u['visible']): ?><div class="count">oculto al público</div><?php endif; ?>
        </div>
    </div>
    <div class="row" style="margin:0">
        <a class="btn ghost small" href="index.php">← Todos</a>
        <?= nav_buttons() ?>
    </div>
</header>
<main>
<?php if ($pres):
    $say = [];
    if ($pres['like'] !== '') $say[] = 'Me gusta ' . $pres['like'] . '.';
    if ($pres['fav']) $say[] = 'Mi favorito es ' . ($pres['fav']['title'] ?: 'este') . '.';
    if ($pres['color'] !== '') $say[] = 'Mi color favorito es el ' . $pres['color'] . '.';
    if ($pres['msg'] !== '') $say[] = $pres['msg'];
?>
    <section class="presentacion" aria-label="Presentación de <?= h($u['nick']) ?>">
        <div class="phead">
            <h2>🙋 Hola, soy <?= h($u['nick']) ?></h2>
            <button class="mic speak" type="button" id="pSay" data-say="<?= h(implode(' ', $say)) ?>" aria-label="Escuchar mi presentación">🔊</button>
        </div>
        <?php if ($pres['like'] !== ''): ?>
            <p><span class="plbl">Me gusta</span> <?= h($pres['like']) ?></p>
        <?php endif; ?>
        <?php if ($pres['fav']): ?>
            <p class="pfav"><span class="plbl">Mi favorito es</span>
                <img src="img.php?f=<?= h($pres['fav']['file']) ?>&t=1" alt="<?= h($pres['fav']['title'] ?: 'Mi favorito') ?>">
                <b><?= h($pres['fav']['title']) ?></b></p>
        <?php endif; ?>
        <?php if ($pres['color'] !== ''): ?>
            <p><span class="plbl">Mi color favorito es</span>
                <span class="dot" style="background:<?= h(COLOR_NAMES[$pres['color']]) ?>"></span> <?= h(ucfirst($pres['color'])) ?></p>
        <?php endif; ?>
        <?php if ($pres['msg'] !== ''): ?>
            <p><span class="plbl">Quiero contarte</span> <?= h($pres['msg']) ?></p>
        <?php endif; ?>
    </section>
<?php endif; ?>
    <div class="row" style="margin:0 0 18px">
        <a class="btn sea small" href="games.php?u=<?= (int)$u['id'] ?>">🎮 Jugar con estas cosas</a>
        <a class="btn sea small" href="cuentos.php?u=<?= (int)$u['id'] ?>">📖 Cuentos</a>
        <?php if ($canEdit): ?>
            <a class="btn small" href="app.php<?= $isAdmin ? '?u=' . (int)$u['id'] : '' ?>">✏️ <?= $isAdmin ? 'Editar sus cosas' : 'Agregar y editar' ?></a>
            <a class="btn ghost small" href="app.php<?= $isAdmin ? '?u=' . (int)$u['id'] : '' ?>#presentacion"><?= $pres ? '✏️ Editar la presentación' : '🙋 Completar la presentación' ?></a>
        <?php endif; ?>
    </div>

<?php
$any = false;
foreach ($cols as $c):
    $st = $db->prepare('SELECT id, title, file, color, pattern, size, kind FROM items WHERE user_id = ? AND collection_id = ? AND deleted_at IS NULL ORDER BY id DESC');
    $st->execute([$u['id'], $c['id']]);
    $items = $st->fetchAll();
    if (!$items && count($cols) > 1) continue;
    $any = $any || $items;
?>
    <h2 class="sec"><?= h($c['icon']) ?> <?= h($c['name']) ?> <span class="count">(<?= count($items) ?>)</span></h2>
    <?php if (!$items): ?>
        <div class="empty-state"><div class="logo"><?= h($c['icon']) ?></div>Todavía no hay nada acá.</div>
    <?php else: ?>
        <section class="grid">
        <?php foreach ($items as $r): ?>
            <div class="cardwrap">
            <button class="card" data-full="img.php?f=<?= h($r['file']) ?>" data-title="<?= h($r['title']) ?>">
                <img loading="lazy" src="img.php?f=<?= h($r['file']) ?>&t=1" alt="<?= h($r['title'] ?: 'Sin nombre') ?>">
                <div class="t <?= $r['title'] === '' ? 'empty' : '' ?>"><?= $r['title'] === '' ? 'sin nombre' : h($r['title']) ?></div>
            </button>
            <?php if ($canEdit): ?>
                <button type="button" class="editbtn" aria-label="Editar" title="Editar" data-id="<?= (int)$r['id'] ?>" data-file="<?= h($r['file']) ?>" data-title="<?= h($r['title']) ?>" data-color="<?= h($r['color']) ?>" data-pattern="<?= h($r['pattern']) ?>" data-size="<?= h($r['size']) ?>" data-kind="<?= h($r['kind']) ?>">✏️</button>
            <?php endif; ?>
            </div>
        <?php endforeach; ?>
        </section>
    <?php endif; ?>
<?php endforeach; ?>
</main>
<?= site_footer() ?>

<dialog id="viewer" class="viewer">
    <figure><img id="vimg" alt=""><figcaption><span id="vcap"></span> <button class="mic speak" id="vspeak" type="button" aria-label="Escuchar">🔊</button></figcaption></figure>
</dialog>

<?php if ($canEdit): ?>
<dialog id="quickEdit">
    <img class="preview" id="qImg" alt="">
    <div class="row">
        <input type="text" id="qTitle" placeholder="¿Cómo se llama?" maxlength="120" autocomplete="off">
        <button class="mic" type="button" data-mic="qTitle" hidden aria-label="Hablar">🎤</button>
        <button class="mic speak" type="button" id="qSpeak" aria-label="Escuchar el nombre">🔊</button>
    </div>
    <div class="row" style="margin-top:12px">
        <button class="btn sea small" id="qSave" type="button">Guardar</button>
        <button class="btn danger small" id="qTrash" type="button">🗑 Borrar</button>
        <button class="btn ghost small" id="qClose" type="button">Cerrar</button>
    </div>
</dialog>
<?php endif; ?>

<script src="common.js"></script>
<script>
const dlg = document.getElementById('viewer');
document.querySelectorAll('.card').forEach(c => c.addEventListener('click', () => {
    document.getElementById('vimg').src = c.dataset.full;
    document.getElementById('vcap').textContent = c.dataset.title;
    dlg.showModal();
    speak(c.dataset.title);                       // al tocar, dice el nombre en voz alta
}));
const pSay = document.getElementById('pSay');
if (pSay) pSay.addEventListener('click', () => speak(pSay.dataset.say));
document.getElementById('vspeak').addEventListener('click', e => {
    e.stopPropagation();
    speak(document.getElementById('vcap').textContent);
});
dlg.addEventListener('click', () => { stopSpeaking(); dlg.close(); });
<?php if ($canEdit): ?>
(() => {                                           // editar el nombre sin salir de esta página
    const qd = document.getElementById('quickEdit');
    let cur = null;
    document.querySelectorAll('.editbtn').forEach(b => b.addEventListener('click', () => {
        cur = b;
        document.getElementById('qImg').src = 'img.php?f=' + b.dataset.file;
        document.getElementById('qTitle').value = b.dataset.title;
        qd.showModal();
    }));
    attachDictation(qd);
    const send = async fields => {
        const fd = new FormData();
        for (const k in fields) fd.append(k, fields[k]);
        const r = await fetch('api.php', { method: 'POST', body: fd, credentials: 'same-origin' });
        const j = await r.json().catch(() => ({}));
        if (!r.ok || j.error) throw new Error(j.error || 'error');
    };
    document.getElementById('qSpeak').addEventListener('click', () => speak(document.getElementById('qTitle').value));
    document.getElementById('qClose').addEventListener('click', () => { stopSpeaking(); qd.close(); });
    document.getElementById('qSave').addEventListener('click', async () => {
        const d = cur.dataset, title = document.getElementById('qTitle').value.trim();
        try {
            await send({ action: 'update', id: d.id, title, color: d.color, pattern: d.pattern, size: d.size, kind: d.kind });
            const card = cur.parentElement.querySelector('.card'), t = card.querySelector('.t');
            d.title = title; card.dataset.title = title;
            t.textContent = title || 'sin nombre'; t.classList.toggle('empty', !title);
            qd.close();
            toast('¡Guardado!');
        } catch (e) { toast('No se pudo guardar'); }
    });
    document.getElementById('qTrash').addEventListener('click', async () => {
        if (!confirm('¿Borrar esta cosa? Va a la papelera.')) return;
        try { await send({ action: 'trash', id: cur.dataset.id }); location.reload(); }
        catch (e) { toast('No se pudo borrar'); }
    });
})();
<?php endif; ?>
</script>
</body>
</html>
