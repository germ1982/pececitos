'use strict';
const $ = s => document.querySelector(s);
const SID = window.ED.id, OWNER = window.ED.uid;

async function post(fields) {
    const fd = new FormData();
    for (const k in fields) fd.append(k, fields[k]);
    const r = await fetch('api.php', { method: 'POST', body: fd, credentials: 'same-origin' });
    if (r.status === 401) { location.href = 'login.php?next=cuentos.php'; throw new Error('auth'); }
    const j = await r.json();
    if (!r.ok || j.error) throw new Error(j.error || 'error');
    return j;
}
const get = async url => {
    const r = await fetch(url, { credentials: 'same-origin' });
    if (r.status === 401) { location.href = 'login.php?next=cuentos.php'; throw new Error('auth'); }
    return r.json();
};

let story = null, items = [], cols = [], editing = null, pickItem = 0, pickCol = 0;

/* ---------- cargar y mostrar ---------- */
async function load() {
    const [s, i, c] = await Promise.all([
        get('api.php?action=story_get&id=' + SID),
        get('api.php?action=list&u=' + OWNER),
        get('api.php?action=collections&u=' + OWNER),
    ]);
    if (s.error) { toast(s.error); return; }
    story = s.story;
    items = (i.items || []).map(f => ({ ...f, id: +f.id, collection_id: +f.collection_id }));
    cols = (c.collections || []).map(x => ({ ...x, id: +x.id }));
    if (!$('#tplBody').children.length) buildTemplates();
    render();
}

function render() {
    if (document.activeElement !== $('#sTitle')) $('#sTitle').value = story.title;
    if (document.activeElement !== $('#sDedic')) $('#sDedic').value = story.dedication;
    if (document.activeElement !== $('#sAbout')) $('#sAbout').value = story.about;
    const box = $('#panels');
    box.replaceChildren();
    if (!story.panels.length) {
        const e = document.createElement('p');
        e.className = 'count';
        e.textContent = 'Todavía no hay viñetas. Tocá «Nueva viñeta» para empezar.';
        box.append(e);
    }
    story.panels.forEach((p, i) => {
        const card = document.createElement('div');
        card.className = 'pcard';
        const num = document.createElement('div');
        num.className = 'pnum'; num.textContent = i + 1;
        const fig = document.createElement('div');
        fig.className = 'pfig';
        if (p.file) { const im = document.createElement('img'); im.src = 'img.php?f=' + p.file + '&t=1'; im.alt = p.item_title || 'Foto'; fig.append(im); }
        else fig.textContent = '💬';
        const txt = document.createElement('div');
        txt.className = 'ptxt' + (p.text ? '' : ' empty');
        txt.textContent = p.text || '(sin texto)';
        const tools = document.createElement('div');
        tools.className = 'ptools';
        const mk = (label, aria, fn, disabled) => {
            const b = document.createElement('button');
            b.type = 'button'; b.textContent = label; b.setAttribute('aria-label', aria); b.disabled = !!disabled;
            b.addEventListener('click', fn);
            return b;
        };
        tools.append(
            mk('▲', 'Subir', () => move(p.id, -1), i === 0),
            mk('▼', 'Bajar', () => move(p.id, 1), i === story.panels.length - 1),
            mk('✏️', 'Editar', () => openPanel(p)),
            mk('🗑', 'Borrar', () => delPanel(p)),
        );
        card.append(num, fig, txt, tools);
        box.append(card);
    });
    const pub = story.status === 'published';
    $('#statusMsg').textContent = pub ? '🌍 El cuento está publicado: lo pueden leer todos.' : '📝 Es un borrador: solo lo ves vos. Cuando esté listo, publicalo.';
    $('#pubBtn').textContent = pub ? '📝 Volver a borrador' : '🌍 Publicar';
}

/* ---------- plantilla: estilo, cómo se acomodan las viñetas y forma de las fotos ---------- */
let tplTimer = null;
function buildTemplates() {
    const body = $('#tplBody');
    body.replaceChildren();
    for (const key of ['theme', 'layout', 'shape']) {
        const h = document.createElement('div');
        h.className = 'lbl'; h.textContent = DESIGN_TITLES[key];
        const grid = document.createElement('div');
        grid.className = 'optgrid';
        for (const v of window.DESIGN_OPTS[key]) {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'chip' + (story.design[key] === v ? ' sel' : '');
            b.textContent = DESIGN_LABELS[key][v];
            b.addEventListener('click', () => {
                story.design[key] = v;
                grid.querySelectorAll('.chip').forEach((c, i) => c.classList.toggle('sel', window.DESIGN_OPTS[key][i] === v));
                clearTimeout(tplTimer);
                tplTimer = setTimeout(saveTemplate, 400);
            });
            grid.append(b);
        }
        body.append(h, grid);
    }
    const a = document.createElement('a');
    a.className = 'btn ghost small';
    a.href = 'cuento.php?id=' + SID + '&diseno=1';
    a.textContent = '👁 Ver cómo queda y elegir la hoja';
    body.append(a);
}
async function saveTemplate() {
    const f = { action: 'story_design', id: SID };
    for (const [k, v] of Object.entries(story.design)) f[k] = typeof v === 'boolean' ? (v ? '1' : '0') : v;
    try { await post(f); toast('<span class="swim">🐟</span> Guardado', 1200); } catch (e) { toast('No se pudo guardar'); }
}

/* ---------- título y detalles ---------- */
async function saveDetails() {
    try {
        await post({ action: 'story_save', id: SID, title: $('#sTitle').value, dedication: $('#sDedic').value, about: $('#sAbout').value });
        story.title = $('#sTitle').value.trim() || 'Mi cuento';
        toast('<span class="swim">🐟</span> Guardado', 1400);
    } catch (e) { toast('No se pudo guardar'); }
}
['#sTitle', '#sDedic', '#sAbout'].forEach(s => $(s).addEventListener('change', saveDetails));

/* ---------- viñetas ---------- */
function buildPicker() {
    const colBar = $('#pCols');
    colBar.replaceChildren();
    colBar.hidden = cols.length < 2;
    for (const c of cols) {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'chip colchip' + (c.id === pickCol ? ' sel' : '');
        b.textContent = c.icon + ' ' + c.name;
        b.addEventListener('click', () => { pickCol = c.id; buildPicker(); });
        colBar.append(b);
    }
    const grid = $('#pPick');
    grid.replaceChildren();
    const none = document.createElement('button');
    none.type = 'button';
    none.className = 'favopt nofoto' + (pickItem === 0 ? ' sel' : '');
    none.textContent = 'Sin foto';
    none.addEventListener('click', () => { pickItem = 0; buildPicker(); });
    grid.append(none);
    const list = items.filter(f => !cols.length || cols.length < 2 || f.collection_id === pickCol);
    for (const f of list) {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'favopt' + (f.id === pickItem ? ' sel' : '');
        const im = document.createElement('img');
        im.src = 'img.php?f=' + f.file + '&t=1'; im.alt = f.title || 'Foto';
        b.append(im);
        b.addEventListener('click', () => { pickItem = f.id; buildPicker(); if (f.title) speak(f.title); });
        grid.append(b);
    }
    if (!list.length) { const m = document.createElement('p'); m.className = 'count'; m.textContent = 'No hay fotos en esta colección.'; grid.append(m); }
}

function openPanel(p) {
    editing = p || null;
    pickItem = p ? p.item_id : 0;
    const it = items.find(f => f.id === pickItem);
    pickCol = it ? it.collection_id : (cols[0] ? cols[0].id : 0);
    $('#pTitle').textContent = p ? 'Editar la viñeta' : 'Nueva viñeta';
    $('#pText').value = p ? p.text : '';
    buildPicker();
    $('#pDlg').showModal();
}
$('#addPanel').addEventListener('click', () => openPanel(null));
$('#pCancel').addEventListener('click', () => { stopSpeaking(); $('#pDlg').close(); });

$('#pSave').addEventListener('click', async () => {
    const f = { item_id: pickItem, text: $('#pText').value.trim() };
    if (!f.item_id && !f.text) { toast('Elegí una foto o escribí algo'); return; }
    try {
        if (editing) await post({ action: 'panel_save', id: editing.id, ...f });
        else await post({ action: 'panel_add', story_id: SID, ...f });
        stopSpeaking();
        $('#pDlg').close();
        toast('<span class="swim">🐟</span> ¡Listo!');
        await load();
    } catch (e) { toast(e.message || 'No se pudo guardar', 3500); }
});

async function move(id, dir) {
    try { await post({ action: 'panel_move', id, dir }); await load(); } catch (e) { toast('No se pudo mover'); }
}
async function delPanel(p) {
    if (!confirm('¿Borrar esta viñeta?')) return;
    try { await post({ action: 'panel_del', id: p.id }); toast('Viñeta borrada'); await load(); } catch (e) { toast('No se pudo borrar'); }
}

/* ---------- publicar y borrar ---------- */
$('#pubBtn').addEventListener('click', async () => {
    try {
        await post({ action: 'story_status', id: SID, status: story.status === 'published' ? 'draft' : 'published' });
        toast(story.status === 'published' ? 'Volvió a borrador' : '<span class="swim">🐟</span> ¡Publicado!');
        await load();
    } catch (e) { toast(e.message || 'No se pudo cambiar', 3500); }
});
$('#delStory').addEventListener('click', async () => {
    if (!confirm('¿Borrar todo el cuento? El administrador lo puede recuperar.')) return;
    try { await post({ action: 'story_del', id: SID }); location.href = 'cuentos.php?u=' + OWNER; } catch (e) { toast('No se pudo borrar'); }
});

document.querySelectorAll('[data-say]').forEach(b => b.addEventListener('click', () => {
    const t = document.getElementById(b.dataset.say).value.trim();
    if (!t) { toast('Todavía no escribiste nada'); return; }
    if (!speak(t)) toast('Este teléfono no tiene voz');
}));
attachDictation();
load();
