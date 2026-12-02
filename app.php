<?php
// Espacio de trabajo de un chico: sacar fotos, ponerles nombre, editarlas, armar colecciones y jugar.
// El chico entra al suyo; el admin entra al de cualquiera con ?u=ID.
require __DIR__ . '/lib.php';
if (!has_admin()) { header('Location: instalar.php'); exit; }
$v = viewer();
if (!$v) { header('Location: login.php?next=app.php'); exit; }
$uid = is_admin($v) ? (int)($_GET['u'] ?? 0) : (int)$v['id'];
$u = $uid ? user_by_id($uid) : null;
if (!$u || $u['role'] !== 'kid') { header('Location: ' . (is_admin($v) ? 'admin.php' : 'index.php')); exit; }
first_collection($uid);   // todo chico tiene al menos una colección

page_head('Mi espacio · ' . site_title(), ['pwa' => true]);
?>
<header class="top">
    <div class="who">
        <?= avatar($u, 'mid') ?>
        <h1><?= h($u['nick']) ?></h1>
    </div>
    <div class="row" style="margin:0">
        <a class="btn ghost small" href="kid.php?u=<?= $uid ?>">Mi página</a>
        <a class="btn ghost small" href="index.php">Todos</a>
    </div>
</header>
<?php if (is_admin($v)): ?>
    <div class="adminbar">Estás editando como administrador el espacio de <b><?= h($u['nick']) ?></b> · <a href="admin.php">volver al panel</a></div>
<?php endif; ?>
<main>
    <label class="big" for="file">
        <span class="ico">📷</span>
        Sacar foto
    </label>
    <input type="file" id="file" accept="image/*" capture="environment" hidden>
    <label class="big gallery" for="fileGal">
        <span class="ico">🖼</span>
        Elegir fotos del teléfono
    </label>
    <input type="file" id="fileGal" accept="image/*" multiple hidden>
    <a class="big play" href="games.php?u=<?= $uid ?>"><span class="ico">🎮</span>Jugar</a>
    <a class="big play story" href="cuentos.php?u=<?= $uid ?>"><span class="ico">📖</span>Mis cuentos</a>

    <div id="colbar" class="colbar" aria-label="Mis colecciones"></div>
    <section id="grid" class="grid"></section>
    <div id="empty" class="empty-state" hidden><div class="logo" id="emptyIco">📷</div>Sacá tu primera foto</div>

    <p style="text-align:center;margin-top:28px"><button class="btn ghost" id="profOpen">🙋 Mi presentación</button></p>
</main>
<?= site_footer(false) ?>

<!-- nueva foto -->
<dialog id="newDlg">
    <p class="count" id="newCount" style="text-align:center;margin:0 0 8px" hidden></p>
    <img class="preview" id="newImg" alt="">
    <div class="row">
        <input type="text" id="newTitle" placeholder="¿Cómo se llama?" maxlength="120" autocomplete="off">
        <button class="mic" type="button" data-mic="newTitle" hidden aria-label="Hablar">🎤</button>
    </div>
    <div class="row end">
        <button class="btn ghost" id="newCancel">Cancelar</button>
        <button class="btn" id="newSave">Guardar</button>
    </div>
</dialog>

<!-- editar una foto -->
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

<!-- nueva o editar colección -->
<dialog id="colDlg">
    <h2 class="padname" id="colTitle">Nueva colección</h2>
    <div class="lbl">Ícono</div>
    <div class="opts" id="colIcons"></div>
    <label class="lbl" for="colName">Nombre de la colección</label>
    <input type="text" id="colName" maxlength="80" placeholder="Ej: Pescaditos" autocomplete="off">
    <label class="lbl" for="colNoun">Cada cosa es un…</label>
    <input type="text" id="colNoun" maxlength="40" placeholder="Ej: pez" autocomplete="off">
    <div class="row end">
        <button class="btn danger small" id="colDel" hidden>🗑 Borrar</button>
        <button class="btn ghost small" id="colCancel">Cancelar</button>
        <button class="btn small" id="colSave">Guardar</button>
    </div>
</dialog>

<!-- presentación -->
<dialog id="profDlg">
    <h2 class="padname">🙋 Mi presentación</h2>
    <p class="count" style="text-align:center">Completá lo que quieras. Solo se muestra lo que completes.</p>
    <label class="lbl" for="pLike">Me gusta…</label>
    <div class="row">
        <input type="text" id="pLike" maxlength="200" autocomplete="off">
        <button class="mic" type="button" data-mic="pLike" hidden aria-label="Hablar">🎤</button>
        <button class="mic speak" type="button" data-say="pLike" aria-label="Escuchar">🔊</button>
    </div>
    <div class="lbl">Mi favorito es… (tocá una foto)</div>
    <div class="favgrid" id="pFav"></div>
    <div class="lbl">Mi color favorito es…</div>
    <div class="opts" id="pColor"></div>
    <label class="lbl" for="pMsg">Quiero contarte…</label>
    <div class="row">
        <textarea id="pMsg" maxlength="300" rows="3"></textarea>
        <button class="mic" type="button" data-mic="pMsg" hidden aria-label="Hablar">🎤</button>
        <button class="mic speak" type="button" data-say="pMsg" aria-label="Escuchar">🔊</button>
    </div>
    <div class="row end">
        <button class="btn ghost small" id="profCancel">Cancelar</button>
        <button class="btn small" id="profSave">Guardar</button>
    </div>
</dialog>

<div class="toast" id="toast" role="status" aria-live="polite"></div>
<script>window.PV = <?= json_encode([
    'uid'     => $uid,
    'emojis'  => AVATAR_EMOJIS,
    'profile' => ['like' => $u['bio_like'], 'fav' => (int)$u['bio_fav'], 'color' => $u['bio_color'], 'msg' => $u['bio_msg']],
], JSON_UNESCAPED_UNICODE) ?>;</script>
<script src="common.js"></script>
<script src="app.js"></script>
</body>
</html>
