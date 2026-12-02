<?php
// El libro: se lee página por página y se imprime/guarda como PDF (con el estilo que eligió su autor).
require __DIR__ . '/lib.php';
$s = story_by_id((int)($_GET['id'] ?? 0));
if (!$s || !can_view_story($s)) {
    if (!viewer() && !site_public()) { header('Location: login.php'); exit; }
    http_response_code(404);
    page_head('No encontrado');
    echo '<main><div class="empty-state"><div class="logo">📖</div>No encontramos ese cuento.<br><br><a class="btn" href="cuentos.php">Ver los cuentos</a></div></main></body></html>';
    exit;
}
$story = story_payload($s);

page_head($story['title'] . ' · ' . site_title(), ['body' => 'bookpage', 'css' => ['book.css']]);
?>
<style id="pageStyle">@page { size: 148mm 210mm; margin: 0; }</style>

<div class="bk-bar noprint">
    <a class="btn ghost small" href="cuentos.php?u=<?= (int)$story['author']['id'] ?>">← Cuentos</a>
    <h1><?= h($story['title']) ?><?= $story['status'] !== 'published' ? ' <span class="badge">borrador</span>' : '' ?></h1>
    <div class="bk-tools">
        <button class="btn ghost small" id="bIdx">📑 Índice</button>
        <button class="btn ghost small" id="bSay">🔊 Leer</button>
        <?php if ($story['can_edit']): ?>
            <button class="btn ghost small" id="bDesign">🎨 Diseño</button>
            <a class="btn ghost small" href="editor.php?id=<?= (int)$story['id'] ?>">✏️ Editar</a>
        <?php endif; ?>
        <button class="btn ghost small" id="bPdf">🖨 PDF</button>
        <button class="btn small" id="bShare">📤 Compartir</button>
    </div>
</div>

<div class="bk-view" id="view"><div class="bk-scaler" id="scaler"><div id="book"></div></div></div>
<div class="bk-nav noprint">
    <button id="bPrev" aria-label="Página anterior">◀</button>
    <div class="where" id="where"></div>
    <button id="bNext" aria-label="Página siguiente">▶</button>
</div>

<?= site_footer() ?>

<!-- índice para saltar a una página -->
<dialog id="idxDlg">
    <h2 class="padname">📑 Índice</h2>
    <div id="idxList" class="stack"></div>
    <div class="row end"><button class="btn ghost small" id="idxClose">Cerrar</button></div>
</dialog>

<!-- diseño del libro (solo para quien puede editar) -->
<dialog id="designDlg">
    <h2 class="padname">🎨 Diseño del libro</h2>
    <div id="designBody"></div>
    <div class="row end"><button class="btn small" id="designClose">Listo ✔</button></div>
</dialog>

<!-- guardar como PDF -->
<dialog id="printDlg">
    <h2 class="padname">🖨 Guardar el PDF</h2>
    <p>El libro se guarda como PDF <b>a tamaño real</b>: <b id="pdfSize"></b>. Sirve para llevarlo a una imprenta.</p>
    <ol>
        <li>Tocá el botón de abajo para abrir la impresión.</li>
        <li>En «Destino» elegí <b>Guardar como PDF</b>.</li>
        <li>Márgenes: <b>Ninguno</b>. Activá <b>«Gráficos de fondo»</b> (así salen los colores).</li>
        <li>En el celular, tocá el botón de descarga (la flechita) para guardarlo.</li>
    </ol>
    <p class="count" id="pdfNote"></p>
    <div class="row end">
        <button class="btn ghost small" id="printClose">Cancelar</button>
        <button class="btn small" id="printGo">Abrir la impresión</button>
    </div>
</dialog>

<!-- compartir -->
<dialog id="shareDlg">
    <h2 class="padname">📤 Compartir el cuento</h2>
    <div id="shareBody"></div>
    <div class="row end"><button class="btn ghost small" id="shareClose">Cerrar</button></div>
</dialog>

<div class="toast" id="toast" role="status" aria-live="polite"></div>
<script>
window.STORY = <?= json_encode($story, JSON_UNESCAPED_UNICODE) ?>;
window.DESIGN_OPTS = <?= json_encode(DESIGN_OPTS) ?>;
</script>
<script src="common.js"></script>
<script src="book.js"></script>
</body>
</html>
