'use strict';
/*
 * El libro del cuento. Todo se arma solo con lo que escribió el chico:
 * la tapa (título y autor), la dedicatoria (si la puso), el índice (una línea por viñeta, con su página),
 * las hojas de viñetas (según el diseño que eligió), los créditos y la contratapa.
 */
const $ = s => document.querySelector(s);
const S = window.STORY;
const OPTS = window.DESIGN_OPTS;
const MM = 96 / 25.4;                                   // píxeles por milímetro
const PAGES_MM = { a5v: [148, 210], a4v: [210, 297], a5h: [210, 148], cuadrado: [200, 200] };
const PAGE_NAME = { a5v: 'A5 vertical (148 × 210 mm)', a4v: 'A4 vertical (210 × 297 mm)', a5h: 'A5 horizontal (210 × 148 mm)', cuadrado: 'Cuadrado (200 × 200 mm)' };
const PER_PAGE = { grande: 1, globo: 1, hist2: 2, zigzag: 2, hist4: 4 };   // viñetas por hoja
const INDEX_PER = { a5v: 11, a4v: 18, a5h: 7, cuadrado: 9 };               // líneas de índice por hoja
const FS = { normal: 13, grande: 18, enorme: 24 };                         // tamaño de letra (pt)
const BLEED = 3;                                                            // sangrado para imprenta (mm)
const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

let plan = [], pages = [], cur = 0;

/* ---------- qué hojas tiene el libro ---------- */
function planPages() {
    const d = S.design, per = PER_PAGE[d.layout], panels = S.panels;
    const p = [{ kind: 'cover' }];
    if (S.dedication.trim()) p.push({ kind: 'dedic' });
    const nIdx = Math.max(1, Math.ceil(panels.length / INDEX_PER[d.page]));
    for (let i = 0; i < nIdx; i++) p.push({ kind: 'index', part: i });
    for (let i = 0; i < panels.length; i += per) p.push({ kind: 'panels', from: i, list: panels.slice(i, i + per) });
    p.push({ kind: 'credits' });
    if (d.pad4) while ((p.length + 1) % 4) p.push({ kind: 'blank' });   // la imprenta pide hojas en múltiplos de 4
    p.push({ kind: 'back' });
    p.forEach((x, i) => { x.n = i + 1; });
    return p;
}

const title = () => S.title.trim() || 'Mi cuento';
const snippet = (p, i) => {
    const t = (p.text || p.item_title || '').trim();
    return t ? (t.length > 46 ? t.slice(0, 45) + '…' : t) : 'Viñeta ' + (i + 1);
};

function pageHtml(pg, pageOfPanel) {
    const num = '<div class="pgnum">' + pg.n + '</div>';
    switch (pg.kind) {
        case 'cover': {
            const c = S.panels.find(p => p.file);
            return '<section class="page cover"><div class="pg-in">'
                + '<div class="cv-top">' + esc(S.site) + '</div>'
                + '<h1 class="cv-title fit">' + esc(title()) + '</h1>'
                + (c ? '<div class="cv-fig shaped"><img src="img.php?f=' + esc(c.file) + '" alt=""></div>' : '<div class="cv-fig noimg">📖</div>')
                + '<div class="cv-author"><span class="av" style="background:' + esc(S.author.color) + '">' + esc(S.author.emoji) + '</span> Un cuento de <b>' + esc(S.author.nick) + '</b></div>'
                + '</div></section>';
        }
        case 'dedic':
            return '<section class="page dedic"><div class="pg-in"><p class="dd-lead">Este cuento es para</p><p class="dd-text fit">' + esc(S.dedication) + '</p></div>' + num + '</section>';
        case 'index': {
            const per = INDEX_PER[S.design.page];
            const rows = S.panels.slice(pg.part * per, pg.part * per + per).map((p, k) => {
                const i = pg.part * per + k;
                return '<li><span class="n">' + (i + 1) + '</span><span class="t">' + esc(snippet(p, i)) + '</span><span class="p">' + pageOfPanel[i] + '</span></li>';
            }).join('');
            return '<section class="page index"><div class="pg-in"><h2>Índice</h2>'
                + (rows ? '<ol class="idx">' + rows + '</ol>' : '<p>Todavía no hay viñetas.</p>') + '</div>' + num + '</section>';
        }
        case 'panels': {
            const items = pg.list.map((p, k) => {
                const i = pg.from + k;
                return '<div class="panel' + (p.file ? '' : ' noimg') + (p.text ? '' : ' notext') + '">'
                    + (p.file ? '<figure class="pfig shaped"><span class="pn">' + (i + 1) + '</span><img src="img.php?f=' + esc(p.file) + '" alt="' + esc(p.item_title) + '"></figure>' : '')
                    + (p.text ? '<div class="pbub">' + (p.file ? '' : '<span class="pn inline">' + (i + 1) + '</span>') + '<p class="ptxt fit">' + esc(p.text) + '</p></div>' : '')
                    + '</div>';
            }).join('');
            return '<section class="page panels"><div class="pg-in">' + items + '</div>' + num + '</section>';
        }
        case 'credits': {
            const date = new Date(S.created_at || Date.now()).toLocaleDateString('es-AR', { year: 'numeric', month: 'long', day: 'numeric' });
            return '<section class="page credits"><div class="pg-in"><h2>Créditos</h2><p class="cr-title">«' + esc(title()) + '»</p><dl>'
                + '<dt>Texto e ideas</dt><dd>' + esc(S.author.nick) + '</dd>'
                + '<dt>Ilustraciones</dt><dd>Dibujos de ' + esc(S.author.nick) + '</dd>'
                + '<dt>Fecha</dt><dd>' + esc(date) + '</dd>'
                + '<dt>Hecho en</dt><dd>' + esc(S.site) + '</dd></dl></div>' + num + '</section>';
        }
        case 'blank':
            return '<section class="page blank"><div class="pg-in"></div></section>';
        default:
            return '<section class="page back"><div class="pg-in"><div class="bk-title">' + esc(title()) + '</div>'
                + '<p>Un cuento de <b>' + esc(S.author.nick) + '</b></p>'
                + (S.about.trim() ? '<p class="about">' + esc(S.about) + '</p>' : '')
                + '<p class="made">' + esc(S.site) + '</p></div></section>';
    }
}

/* ---------- dibujar el libro ---------- */
function renderBook() {
    const d = S.design, b = d.bleed ? BLEED : 0, [w, h] = PAGES_MM[d.page];
    const book = $('#book');
    Object.assign(book.dataset, { theme: d.theme, layout: d.layout, shape: d.shape, page: d.page });
    book.style.setProperty('--pw', (w + 2 * b) + 'mm');
    book.style.setProperty('--ph', (h + 2 * b) + 'mm');
    book.style.setProperty('--bleed', b + 'mm');
    book.style.setProperty('--fs', FS[d.size] + 'pt');

    plan = planPages();
    const pageOfPanel = [];
    plan.forEach(pg => { if (pg.kind === 'panels') pg.list.forEach((_, k) => { pageOfPanel[pg.from + k] = pg.n; }); });
    book.innerHTML = plan.map(pg => pageHtml(pg, pageOfPanel)).join('');
    pages = [...book.querySelectorAll('.page')];
    fitAll();
    $('#pageStyle').textContent = '@page { size: ' + (w + 2 * b) + 'mm ' + (h + 2 * b) + 'mm; margin: 0; }';
    $('#pdfSize').textContent = PAGE_NAME[d.page] + (d.bleed ? ' + 3 mm de sangrado' : '');
    $('#pdfNote').textContent = plan.length + ' páginas' + (d.pad4 ? ' (múltiplo de 4)' : '') + '.';
    cur = Math.min(cur, plan.length - 1);
    showPage(cur);
}

/** Achica la letra de lo que no entra en su lugar (títulos y textos de las viñetas). */
function fitAll() {
    const book = $('#book');
    book.classList.add('measuring');
    const minPx = 8 * 96 / 72;
    const L = book.dataset.layout;
    const grows = ['grande', 'hist2', 'hist4'].includes(L) && !(book.dataset.page === 'a5h' && L === 'grande') ? 'height' : (L === 'globo' ? 'maxHeight' : null);
    const overflows = (box, el) => box.scrollHeight > box.clientHeight + 1 || el.scrollWidth > el.clientWidth + 1;
    const shrink = (box, el) => {
        el.style.fontSize = '';
        let px = parseFloat(getComputedStyle(el).fontSize), guard = 0;
        while (guard++ < 90 && px > minPx && overflows(box, el)) { px -= 0.8; el.style.fontSize = px + 'px'; }
        return !overflows(box, el);
    };
    book.querySelectorAll('.fit').forEach(el => {
        const box = el.closest('.pbub') || el;
        box.style.height = box.style.flexBasis = box.style.maxHeight = '';
        if (shrink(box, el) || !el.closest('.pbub') || !grows) return;
        // ni con letra chica entra: la burbuja de texto crece (la foto se achica) hasta que entre
        for (const pct of [40, 48, 56, 64, 72]) {
            if (grows === 'height') { box.style.height = pct + '%'; box.style.flexBasis = pct + '%'; } else box.style.maxHeight = pct + '%';
            if (shrink(box, el)) return;
        }
    });
    book.classList.remove('measuring');
}

/* ---------- ver una página (achicada para que entre en la pantalla) ---------- */
function fitScale() {
    const d = S.design, b = d.bleed ? BLEED : 0, [w, h] = PAGES_MM[d.page];
    const pw = (w + 2 * b) * MM, ph = (h + 2 * b) * MM;
    const view = $('#view');
    const top = view.getBoundingClientRect().top + window.scrollY;
    const availW = Math.max(160, view.clientWidth - 16);
    const availH = Math.max(200, window.innerHeight - top - 92);
    const s = Math.max(0.2, Math.min(availW / pw, availH / ph, 1.6));
    $('#book').style.transform = 'scale(' + s + ')';
    const sc = $('#scaler');
    sc.style.width = pw * s + 'px';
    sc.style.height = ph * s + 'px';
}

const KIND = { cover: 'Tapa', dedic: 'Dedicatoria', index: 'Índice', panels: 'Viñetas', credits: 'Créditos', blank: 'Hoja en blanco', back: 'Contratapa' };
function label(pg) {
    if (pg.kind === 'panels') return pg.list.length > 1 ? 'Viñetas ' + (pg.from + 1) + '–' + (pg.from + pg.list.length) : 'Viñeta ' + (pg.from + 1);
    return KIND[pg.kind];
}

function showPage(i) {
    stopSpeaking();
    cur = Math.max(0, Math.min(plan.length - 1, i));
    pages.forEach((p, k) => p.classList.toggle('current', k === cur));
    $('#where').textContent = label(plan[cur]) + ' · ' + (cur + 1) + ' de ' + plan.length;
    $('#bPrev').disabled = cur === 0;
    $('#bNext').disabled = cur === plan.length - 1;
    fitScale();
}
$('#bPrev').addEventListener('click', () => showPage(cur - 1));
$('#bNext').addEventListener('click', () => showPage(cur + 1));
document.addEventListener('keydown', e => {
    if (document.querySelector('dialog[open]:not(#designDlg)')) return;
    if (e.key === 'ArrowLeft') showPage(cur - 1);
    if (e.key === 'ArrowRight') showPage(cur + 1);
});
let sx = null;
$('#view').addEventListener('touchstart', e => { sx = e.touches[0].clientX; }, { passive: true });
$('#view').addEventListener('touchend', e => {
    if (sx === null) return;
    const dx = e.changedTouches[0].clientX - sx;
    sx = null;
    if (Math.abs(dx) > 50) showPage(cur + (dx < 0 ? 1 : -1));
}, { passive: true });
window.addEventListener('resize', fitScale);

/* ---------- leer en voz alta ---------- */
function pageText() {
    const pg = plan[cur];
    if (pg.kind === 'cover') return title() + '. Un cuento de ' + S.author.nick + '.';
    if (pg.kind === 'dedic') return 'Este cuento es para ' + S.dedication;
    if (pg.kind === 'panels') return pg.list.map(p => p.text).filter(Boolean).join('. ');
    if (pg.kind === 'index') return 'Índice. ' + S.panels.map((p, i) => (i + 1) + '. ' + snippet(p, i)).join('. ');
    if (pg.kind === 'back') return S.about.trim() || ('Un cuento de ' + S.author.nick);
    return '';
}
$('#bSay').addEventListener('click', () => {
    const t = pageText();
    if (!t) { toast('Esta página no tiene nada para leer'); return; }
    if (!speak(t)) toast('Este teléfono no tiene voz');
});

/* ---------- índice (para saltar) ---------- */
$('#bIdx').addEventListener('click', () => {
    const list = $('#idxList');
    list.replaceChildren();
    plan.forEach((pg, i) => {
        const b = document.createElement('button');
        b.className = 'btn ghost small';
        b.style.textAlign = 'left';
        b.textContent = (i + 1) + '. ' + label(pg) + (pg.kind === 'panels' ? ' — ' + snippet(S.panels[pg.from], pg.from) : '');
        b.addEventListener('click', () => { $('#idxDlg').close(); showPage(i); });
        list.append(b);
    });
    $('#idxDlg').showModal();
});
$('#idxClose').addEventListener('click', () => $('#idxDlg').close());

/* ---------- PDF para imprenta ---------- */
$('#bPdf').addEventListener('click', () => $('#printDlg').showModal());
$('#printClose').addEventListener('click', () => $('#printDlg').close());
$('#printGo').addEventListener('click', () => {
    $('#printDlg').close();
    setTimeout(() => window.print(), 150);       // deja que se cierre el cuadro antes de abrir la impresión
});

/* ---------- compartir (el enlace; el PDF se adjunta desde el PDF guardado) ---------- */
$('#bShare').addEventListener('click', () => {
    const body = $('#shareBody');
    body.replaceChildren();
    const link = new URL('cuento.php?id=' + S.id, location.href).href;
    const text = '📖 «' + title() + '», un cuento de ' + S.author.nick;
    if (S.status !== 'published') {
        const p = document.createElement('p');
        p.textContent = 'Este cuento todavía es un borrador: solo lo ve su autor. Publicalo para poder compartirlo.';
        body.append(p);
        if (S.can_edit) { const a = document.createElement('a'); a.className = 'btn'; a.href = 'editor.php?id=' + S.id; a.textContent = '✏️ Ir a publicarlo'; body.append(a); }
        $('#shareDlg').showModal();
        return;
    }
    const grid = document.createElement('div');
    grid.className = 'sharegrid';
    if (navigator.share) {
        const b = document.createElement('button');
        b.className = 'btn'; b.textContent = '📤 Compartir…';
        b.addEventListener('click', () => navigator.share({ title: title(), text, url: link }).catch(() => { }));
        grid.append(b);
    }
    const wa = document.createElement('a');
    wa.className = 'btn sea'; wa.textContent = '💬 WhatsApp'; wa.target = '_blank'; wa.rel = 'noopener';
    wa.href = 'https://wa.me/?text=' + encodeURIComponent(text + '\n' + link);
    const mail = document.createElement('a');
    mail.className = 'btn sea'; mail.textContent = '✉️ Mail';
    mail.href = 'mailto:?subject=' + encodeURIComponent(title()) + '&body=' + encodeURIComponent(text + '\n\n' + link);
    const copy = document.createElement('button');
    copy.className = 'btn ghost'; copy.textContent = '🔗 Copiar el enlace';
    copy.addEventListener('click', async () => {
        try { await navigator.clipboard.writeText(link); toast('Enlace copiado'); } catch (e) { prompt('Copiá este enlace:', link); }
    });
    grid.append(wa, mail, copy);
    const note = document.createElement('p');
    note.className = 'count';
    note.textContent = 'Para mandar el PDF: guardalo con «🖨 PDF» y adjuntalo en el mail o en WhatsApp.';
    body.append(grid, note);
    $('#shareDlg').showModal();
});
$('#shareClose').addEventListener('click', () => $('#shareDlg').close());

/* ---------- diseño (solo para el autor y el admin) ---------- */
let saveTimer = null;
function saveDesign() {
    clearTimeout(saveTimer);
    saveTimer = setTimeout(async () => {
        const fd = new FormData();
        fd.append('action', 'story_design'); fd.append('id', S.id);
        for (const [k, v] of Object.entries(S.design)) fd.append(k, typeof v === 'boolean' ? (v ? '1' : '0') : v);
        try {
            const r = await fetch('api.php', { method: 'POST', body: fd, credentials: 'same-origin' });
            if (!r.ok) throw new Error();
            toast('<span class="swim">🐟</span> Guardado', 1200);
        } catch (e) { toast('No se pudo guardar el diseño'); }
    }, 450);
}

function buildDesign() {
    const body = $('#designBody');
    body.replaceChildren();
    for (const key of ['theme', 'layout', 'shape', 'page', 'size']) {
        const h = document.createElement('div');
        h.className = 'lbl'; h.textContent = DESIGN_TITLES[key];
        const grid = document.createElement('div');
        grid.className = 'optgrid';
        for (const v of OPTS[key]) {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'chip' + (S.design[key] === v ? ' sel' : '');
            b.textContent = DESIGN_LABELS[key][v];
            b.addEventListener('click', () => {
                S.design[key] = v;
                grid.querySelectorAll('.chip').forEach((c, i) => c.classList.toggle('sel', OPTS[key][i] === v));
                renderBook(); saveDesign();
            });
            grid.append(b);
        }
        body.append(h, grid);
    }
    const h = document.createElement('div');
    h.className = 'lbl'; h.textContent = 'Para la imprenta';
    body.append(h);
    for (const [key, text] of [['bleed', 'Con sangrado de 3 mm'], ['pad4', 'Completar a páginas múltiplo de 4']]) {
        const l = document.createElement('label');
        l.className = 'chk';
        const c = document.createElement('input');
        c.type = 'checkbox'; c.checked = !!S.design[key];
        c.addEventListener('change', () => { S.design[key] = c.checked; renderBook(); saveDesign(); });
        l.append(c, document.createTextNode(' ' + text));
        body.append(l);
    }
}
if (S.can_edit) {
    $('#bDesign').addEventListener('click', () => { buildDesign(); $('#designDlg').show(); setTimeout(fitScale, 50); });
    $('#designClose').addEventListener('click', () => { $('#designDlg').close(); fitScale(); });
}

/* ---------- arranque ---------- */
renderBook();
if (document.fonts && document.fonts.ready) document.fonts.ready.then(() => { fitAll(); fitScale(); });
if (S.can_edit && new URLSearchParams(location.search).get('diseno') === '1') { buildDesign(); $('#designDlg').show(); }
