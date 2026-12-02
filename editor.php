<?php
// Editor del cuento: título, viñetas (foto + texto), orden y publicación.
// El diseño del libro (estilo, formas, página) se elige en el visor: cuento.php?id=N&diseno=1
require __DIR__ . '/lib.php';
if (!has_admin()) { header('Location: instalar.php'); exit; }
same_origin_or_die();
$v = viewer();
if (!$v) { header('Location: login.php?next=cuentos.php'); exit; }

// Crear un cuento nuevo y entrar a editarlo
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'new') {
    $target = is_admin($v) ? (int)($_POST['user_id'] ?? 0) : (int)$v['id'];
    $tu = user_by_id($target);
    if (!$tu || $tu['role'] !== 'kid') { header('Location: cuentos.php'); exit; }
    $now = gmdate('c');
    $db = db();
    $db->prepare("INSERT INTO stories (user_id, title, status, design, created_at, updated_at) VALUES (?, 'Mi cuento', 'draft', ?, ?, ?)")
       ->execute([$target, json_encode(DESIGN_DEFAULT), $now, $now]);
    header('Location: editor.php?id=' . (int)$db->lastInsertId());
    exit;
}

$s = story_by_id((int)($_GET['id'] ?? 0));
if (!$s || $s['deleted_at'] !== null || !can_edit_user((int)$s['user_id'])) { header('Location: cuentos.php'); exit; }
$owner = user_by_id((int)$s['user_id']);

page_head('Escribir un cuento · ' . site_title());
?>
<header class="top">
    <div class="who">
        <?= avatar($owner, 'mid') ?>
        <h1>Mi cuento</h1>
    </div>
    <div class="row" style="margin:0">
        <a class="btn ghost small" href="cuentos.php?u=<?= (int)$owner['id'] ?>">← Cuentos</a>
        <a class="btn sea small" href="cuento.php?id=<?= (int)$s['id'] ?>">👁 Ver el libro</a>
    </div>
</header>
<?php if (is_admin($v)): ?>
    <div class="adminbar">Editando como administrador un cuento de <b><?= h($owner['nick']) ?></b></div>
<?php endif; ?>
<main class="narrow">
    <label class="lbl" for="sTitle">Título del cuento</label>
    <div class="row" style="margin-top:4px">
        <input type="text" id="sTitle" maxlength="80" autocomplete="off" placeholder="¿Cómo se llama tu cuento?">
        <button class="mic" type="button" data-mic="sTitle" hidden aria-label="Hablar">🎤</button>
        <button class="mic speak" type="button" data-say="sTitle" aria-label="Escuchar">🔊</button>
    </div>

    <details class="box" id="tplBox" open>
        <summary>🎨 Elegí cómo va a ser tu libro</summary>
        <div id="tplBody"></div>
        <p class="count">El índice, la tapa, los créditos y la contratapa se arman solos con lo que escribas.</p>
    </details>

    <h2 class="sec">Viñetas</h2>
    <div id="panels"></div>
    <button class="btn" id="addPanel">➕ Nueva viñeta</button>

    <details class="box" id="extras">
        <summary>📝 Dedicatoria y «sobre el autor» (opcional)</summary>
        <label class="lbl" for="sDedic">Este cuento es para…</label>
        <input type="text" id="sDedic" maxlength="200" autocomplete="off">
        <label class="lbl" for="sAbout">Sobre mí (sale en la contratapa)</label>
        <textarea id="sAbout" maxlength="300" rows="3"></textarea>
    </details>

    <div class="box" id="publish">
        <p class="count" id="statusMsg"></p>
        <div class="row">
            <button class="btn sea" id="pubBtn">🌍 Publicar</button>
            <a class="btn ghost" id="designBtn" href="cuento.php?id=<?= (int)$s['id'] ?>&diseno=1">🎨 Elegir el diseño del libro</a>
        </div>
        <div class="row"><button class="btn danger small" id="delStory">🗑 Borrar el cuento</button></div>
    </div>
</main>
<?= site_footer(false) ?>

<!-- una viñeta: foto + lo que pasa -->
<dialog id="pDlg">
    <h2 class="padname" id="pTitle">Nueva viñeta</h2>
    <div class="lbl">1. Elegí una foto</div>
    <div id="pCols" class="colbar"></div>
    <div class="favgrid big" id="pPick"></div>
    <div class="lbl">2. Escribí qué pasa</div>
    <div class="row">
        <textarea id="pText" maxlength="300" rows="3" placeholder="Y entonces…"></textarea>
        <button class="mic" type="button" data-mic="pText" hidden aria-label="Hablar">🎤</button>
        <button class="mic speak" type="button" data-say="pText" aria-label="Escuchar">🔊</button>
    </div>
    <div class="row end">
        <button class="btn ghost small" id="pCancel">Cancelar</button>
        <button class="btn small" id="pSave">Listo ✔</button>
    </div>
</dialog>

<div class="toast" id="toast" role="status" aria-live="polite"></div>
<script>window.ED = <?= json_encode(['id' => (int)$s['id'], 'uid' => (int)$owner['id']]) ?>; window.DESIGN_OPTS = <?= json_encode(DESIGN_OPTS) ?>;</script>
<script src="common.js"></script>
<script src="editor.js"></script>
</body>
</html>
