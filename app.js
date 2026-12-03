'use strict';
const $ = s => document.querySelector(s);
const UID = window.PV.uid;                       // de quién es este espacio

/* ---------- cola offline (IndexedDB) ---------- */
const ST = 'queue';
const idb = () => new Promise((res, rej) => {
    const r = indexedDB.open('pececitos', 1);
    r.onupgradeneeded = () => r.result.createObjectStore(ST, { keyPath: 'uid' });
    r.onsuccess = () => res(r.result);
    r.onerror = () => rej(r.error);
});
async function q(mode, fn) {
    const db = await idb();
    return new Promise((res, rej) => {
        const tx = db.transaction(ST, mode);
        const r = fn(tx.objectStore(ST));
        tx.oncomplete = () => res(r.result);
        tx.onerror = () => rej(tx.error);
    });
}
const qAll = async () => (await q('readonly', s => s.getAll())).filter(p => p.user_id === UID);
const qPut = o => q('readwrite', s => s.put(o));
const qDel = k => q('readwrite', s => s.delete(k));

/* ---------- utilidades (toast y voz están en common.js) ---------- */
async function shrink(file, max = 1280) {
    const bmp = await createImageBitmap(file, { imageOrientation: 'from-image' });
    const r = Math.min(1, max / Math.max(bmp.width, bmp.height));
    const c = document.createElement('canvas');
    c.width = Math.round(bmp.width * r);
    c.height = Math.round(bmp.height * r);
    c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
    return new Promise(res => c.toBlob(res, 'image/jpeg', 0.8));
}

async function post(fields, blob) {
    const fd = new FormData();
    for (const k in fields) fd.append(k, fields[k]);
    if (blob) fd.append('photo', blob, 'foto.jpg');
    const r = await fetch('api.php', { method: 'POST', body: fd, credentials: 'same-origin' });
    if (r.status === 401) { location.href = 'login.php?next=app.php'; throw new Error('auth'); }
    const j = await r.json();
    if (!r.ok || j.error) throw new Error(j.error || 'error');
    return j;
}

const uid = () => (crypto.randomUUID ? crypto.randomUUID() : String(Date.now()) + Math.random().toString(16).slice(2));

function needOnline() {
    if (navigator.onLine) return false;
    toast('Necesito internet para eso');
    return true;
}

/* ---------- colecciones ---------- */
let collections = [];
let currentCol = 0;
const colKey = 'pececitos-col-' + UID;

function rememberCol() { try { localStorage.setItem(colKey, String(currentCol)); } catch (e) { /* sin almacenamiento: no pasa nada */ } }
function recallCol() { try { return parseInt(localStorage.getItem(colKey) || '0', 10); } catch (e) { return 0; } }
const colById = id => collections.find(c => c.id === id);

function renderColBar() {
    const bar = $('#colbar');
    bar.replaceChildren();
    for (const c of collections) {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'chip colchip' + (c.id === currentCol ? ' sel' : '');
        b.textContent = c.icon + ' ' + c.name;
        b.addEventListener('click', () => {
            if (c.id === currentCol) { openCol(c); return; }   // tocar la que ya está elegida la edita
            currentCol = c.id; rememberCol(); renderColBar(); render();
        });
        bar.append(b);
    }
    const add = document.createElement('button');
    add.type = 'button';
    add.className = 'chip colchip add';
    add.textContent = '➕ Nueva colección';
    add.addEventListener('click', () => openCol(null));
    bar.append(add);
}

/* ---------- lista ---------- */
let serverItems = [];
let pending = [];
const urls = [];

function card(opts) {
    const b = document.createElement('button');
    b.className = 'card' + (opts.pending ? ' pending' : '');
    const img = document.createElement('img');
    img.src = opts.src; img.alt = opts.title || 'Sin nombre';
    const t = document.createElement('div');
    t.className = 't' + (opts.title ? '' : ' empty');
    t.textContent = opts.title || 'sin nombre';
    b.append(img, t);
    if (opts.pending) {
        const p = document.createElement('div');
        p.className = 'badge';
        p.textContent = '⏳ Esperando internet';
        b.append(p);
    }
    if (opts.onclick) b.addEventListener('click', opts.onclick);
    return b;
}

function render() {
    urls.splice(0).forEach(u => URL.revokeObjectURL(u));
    const g = $('#grid');
    g.replaceChildren();
    const firstId = collections.length ? collections[0].id : 0;
    const here = id => (id || firstId) === currentCol;
    const pend = pending.filter(p => here(p.collection_id));
    const items = serverItems.filter(f => f.collection_id === currentCol);
    for (const p of pend) {
        const u = URL.createObjectURL(p.blob);
        urls.push(u);
        g.append(card({ src: u, title: p.title, pending: true }));
    }
    for (const f of items) {
        g.append(card({ src: 'img.php?f=' + f.file + '&t=1', title: f.title, onclick: () => openEdit(f) }));
    }
    const col = colById(currentCol);
    $('#emptyIco').textContent = col ? col.icon : '📷';
    $('#empty').hidden = !!(pend.length || items.length);
}

async function load() {
    pending = (await qAll()).sort((a, b) => b.at - a.at);
    try {
        const [rc, ri] = await Promise.all([
            fetch('api.php?action=collections&u=' + UID, { credentials: 'same-origin' }),
            fetch('api.php?action=list&u=' + UID, { credentials: 'same-origin' }),
        ]);
        if (rc.status === 401 || ri.status === 401) { location.href = 'login.php?next=app.php'; return; }
        collections = ((await rc.json()).collections || []).map(c => ({ ...c, id: +c.id }));
        serverItems = ((await ri.json()).items || []).map(f => ({ ...f, id: +f.id, collection_id: +f.collection_id }));
    } catch (e) { /* sin internet: queda lo último que se vio */ }
    if (!colById(currentCol)) currentCol = colById(recallCol()) ? recallCol() : (collections[0] ? collections[0].id : 0);
    renderColBar();
    render();
}

async function flush() {
    if (!navigator.onLine) return;
    let sent = 0;
    for (const p of await qAll()) {
        try { await post({ action: 'add', uid: p.uid, title: p.title, user_id: UID, collection_id: p.collection_id || '' }, p.blob); await qDel(p.uid); sent++; }
        catch (e) { break; }
    }
    if (sent) { toast('<span class="swim">🐟</span> ¡Se subieron!'); }
    await load();
}

/* ---------- nueva foto: sacarla con la cámara, o elegir una o varias del teléfono ---------- */
let newBlob = null, newUrl = null;
let waiting = [], total = 0;         // fotos elegidas que todavía no se guardaron

function pickFiles(input) {
    const files = [...input.files];
    input.value = '';
    if (!files.length) return;
    waiting = files; total = files.length;
    nextPhoto();
}

/** Muestra la próxima foto de la tanda para ponerle nombre (de a una, para que no sea un lío). */
async function nextPhoto() {
    while (waiting.length) {
        const f = waiting.shift();
        try {
            newBlob = await shrink(f);
        } catch (err) { toast('No pude leer una de las fotos'); continue; }
        if (newUrl) URL.revokeObjectURL(newUrl);
        newUrl = URL.createObjectURL(newBlob);
        $('#newImg').src = newUrl;
        $('#newTitle').value = '';
        const c = colById(currentCol);
        $('#newSave').textContent = 'Guardar ' + (c ? c.icon : '');
        $('#newCount').hidden = total < 2;
        $('#newCount').textContent = 'Foto ' + (total - waiting.length) + ' de ' + total;
        $('#newCancel').textContent = total > 1 ? 'Saltar' : 'Cancelar';
        $('#newDlg').showModal();
        return;
    }
}

$('#file').addEventListener('change', e => pickFiles(e.target));
$('#fileGal').addEventListener('change', e => pickFiles(e.target));

$('#newCancel').addEventListener('click', () => { $('#newDlg').close(); newBlob = null; nextPhoto(); });
$('#newDlg').addEventListener('cancel', () => { waiting = []; newBlob = null; });   // con la tecla Esc se corta toda la tanda

$('#newSave').addEventListener('click', async () => {
    if (!newBlob) return;
    const item = { uid: uid(), user_id: UID, collection_id: currentCol, title: $('#newTitle').value.trim(), blob: newBlob, at: Date.now() };
    $('#newDlg').close();
    newBlob = null;
    await qPut(item);            // primero se guarda en el teléfono: nunca se pierde
    toast('<span class="swim">🐟</span> ¡Listo!');
    pending = (await qAll()).sort((a, b) => b.at - a.at);
    render();
    flush();
    nextPhoto();                 // si eligió varias, sigue con la próxima
});

/* ---------- editar una foto ---------- */
let current = null;
const picked = { color: '', pattern: '', size: '' };

// botones para elegir color / dibujo / tamaño; tocar el que ya está elegido lo desmarca
function buildChips(attr, boxId, values, isColor) {
    const box = document.getElementById(boxId);
    box.replaceChildren();
    for (const v of Object.keys(values)) {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'chip' + (isColor ? ' swatch' : '') + (picked[attr] === v ? ' sel' : '');
        b.dataset.v = v;
        b.setAttribute('aria-label', labelOf(attr, v));
        if (isColor) b.style.background = values[v]; else b.textContent = values[v];
        b.addEventListener('click', () => {
            picked[attr] = picked[attr] === v ? '' : v;
            box.querySelectorAll('.chip').forEach(c => c.classList.toggle('sel', c.dataset.v === picked[attr]));
            if (picked[attr]) speak(labelOf(attr, v));
        });
        box.append(b);
    }
}

function openEdit(f) {
    current = f;
    picked.color = f.color || ''; picked.pattern = f.pattern || ''; picked.size = f.size || '';
    $('#editImg').src = 'img.php?f=' + f.file;
    $('#editTitle').value = f.title;
    $('#editKind').value = f.kind || '';
    buildChips('color', 'optColor', COLORS, true);
    buildChips('pattern', 'optPattern', PATTERNS, false);
    buildChips('size', 'optSize', SIZES, false);
    const sel = $('#editCol');
    sel.replaceChildren();
    for (const c of collections) {
        const o = document.createElement('option');
        o.value = c.id; o.textContent = c.icon + ' ' + c.name; o.selected = c.id === f.collection_id;
        sel.append(o);
    }
    $('#editColLbl').hidden = sel.hidden = collections.length < 2;
    $('#editDlg').showModal();
    if (f.title) speak(f.title);          // al tocar, dice el nombre
}
$('#editSpeak').addEventListener('click', () => {
    const t = $('#editTitle').value.trim();
    if (!t) { toast('Todavía no tiene nombre'); return; }
    if (!speak(t)) toast('Este teléfono no tiene voz');
});
$('#editClose').addEventListener('click', () => { stopSpeaking(); $('#editDlg').close(); });

$('#editSave').addEventListener('click', async () => {
    if (!current || needOnline()) return;
    try {
        await post({
            action: 'update', id: current.id, title: $('#editTitle').value.trim(),
            color: picked.color, pattern: picked.pattern, size: picked.size, kind: $('#editKind').value.trim(),
            collection_id: $('#editCol').value || current.collection_id,
        });
        $('#editDlg').close();
        stopSpeaking();
        toast('<span class="swim">🐟</span> ¡Cambiado!');
        load();
    } catch (e) { toast('No se pudo guardar'); }
});

async function replacePhoto(input) {
    const f = input.files[0];
    input.value = '';
    if (!f || !current || needOnline()) return;
    try {
        await post({ action: 'photo', id: current.id }, await shrink(f));
        $('#editDlg').close();
        toast('<span class="swim">🐟</span> ¡Foto nueva!');
        load();
    } catch (err) { toast('No se pudo cambiar la foto'); }
}
$('#editFile').addEventListener('change', e => replacePhoto(e.target));
$('#editFileGal').addEventListener('change', e => replacePhoto(e.target));

$('#editTrash').addEventListener('click', async () => {
    if (!current || needOnline()) return;
    if (!confirm('¿Borrar esto?')) return;
    try {
        await post({ action: 'trash', id: current.id });
        $('#editDlg').close();
        toast('Se fue a la papelera');
        load();
    } catch (e) { toast('No se pudo borrar'); }
});

/* ---------- nueva o editar colección ---------- */
let editingCol = null, colIcon = '⭐';

function buildIcons() {
    const box = $('#colIcons');
    box.replaceChildren();
    for (const e of window.PV.emojis) {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'chip emo' + (e === colIcon ? ' sel' : '');
        b.textContent = e; b.dataset.v = e;
        b.addEventListener('click', () => {
            colIcon = e;
            box.querySelectorAll('.chip').forEach(c => c.classList.toggle('sel', c.dataset.v === e));
        });
        box.append(b);
    }
}

function openCol(c) {
    editingCol = c;
    colIcon = c ? c.icon : window.PV.emojis[0];
    $('#colTitle').textContent = c ? 'Mi colección' : 'Nueva colección';
    $('#colName').value = c ? c.name : '';
    $('#colNoun').value = c ? c.noun : '';
    $('#colDel').hidden = !c;
    buildIcons();
    $('#colDlg').showModal();
}
$('#colCancel').addEventListener('click', () => $('#colDlg').close());

$('#colSave').addEventListener('click', async () => {
    if (needOnline()) return;
    const name = $('#colName').value.trim();
    if (!name) { toast('Falta ponerle un nombre'); return; }
    try {
        const f = { name, icon: colIcon, noun: $('#colNoun').value.trim() };
        if (editingCol) { await post({ action: 'col_save', id: editingCol.id, ...f }); }
        else { const r = await post({ action: 'col_add', user_id: UID, ...f }); currentCol = r.id; rememberCol(); }
        $('#colDlg').close();
        toast('<span class="swim">🐟</span> ¡Listo!');
        load();
    } catch (e) { toast(e.message || 'No se pudo guardar'); }
});

$('#colDel').addEventListener('click', async () => {
    if (!editingCol || needOnline()) return;
    if (!confirm('¿Borrar esta colección? Solo se puede si no tiene fotos.')) return;
    try {
        await post({ action: 'col_del', id: editingCol.id });
        $('#colDlg').close();
        toast('Colección borrada');
        currentCol = 0;
        load();
    } catch (e) { toast(e.message || 'No se pudo borrar', 4200); }
});

/* ---------- presentación ---------- */
const prof = { fav: 0, color: '' };

function buildProfPickers() {
    const fav = $('#pFav');
    fav.replaceChildren();
    if (!serverItems.length) fav.textContent = 'Primero sacá alguna foto.';
    for (const f of serverItems) {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'favopt' + (f.id === prof.fav ? ' sel' : '');
        b.dataset.id = f.id;
        const i = document.createElement('img');
        i.src = 'img.php?f=' + f.file + '&t=1'; i.alt = f.title || 'Foto';
        b.append(i);
        b.addEventListener('click', () => {
            prof.fav = prof.fav === f.id ? 0 : f.id;
            fav.querySelectorAll('.favopt').forEach(x => x.classList.toggle('sel', +x.dataset.id === prof.fav));
            if (prof.fav && f.title) speak(f.title);
        });
        fav.append(b);
    }
    const box = $('#pColor');
    box.replaceChildren();
    for (const v of Object.keys(COLORS)) {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'chip swatch' + (prof.color === v ? ' sel' : '');
        b.dataset.v = v; b.style.background = COLORS[v];
        b.setAttribute('aria-label', labelOf('color', v));
        b.addEventListener('click', () => {
            prof.color = prof.color === v ? '' : v;
            box.querySelectorAll('.chip').forEach(c => c.classList.toggle('sel', c.dataset.v === prof.color));
            if (prof.color) speak(labelOf('color', v));
        });
        box.append(b);
    }
}

function openProfile() {
    const p = window.PV.profile;
    prof.fav = p.fav || 0; prof.color = p.color || '';
    $('#pLike').value = p.like || '';
    $('#pMsg').value = p.msg || '';
    buildProfPickers();
    $('#profDlg').showModal();
}
$('#profOpen').addEventListener('click', openProfile);
$('#profCancel').addEventListener('click', () => { stopSpeaking(); $('#profDlg').close(); });

$('#profSave').addEventListener('click', async () => {
    if (needOnline()) return;
    const data = { like: $('#pLike').value.trim(), fav: prof.fav, color: prof.color, msg: $('#pMsg').value.trim() };
    try {
        await post({ action: 'profile', user_id: UID, ...data });
        window.PV.profile = data;
        stopSpeaking();
        $('#profDlg').close();
        toast('<span class="swim">🐟</span> ¡Guardada!');
    } catch (e) { toast('No se pudo guardar'); }
});

document.querySelectorAll('[data-say]').forEach(b => b.addEventListener('click', () => {
    const t = document.getElementById(b.dataset.say).value.trim();
    if (!t) { toast('Todavía no escribiste nada'); return; }
    if (!speak(t)) toast('Este teléfono no tiene voz');
}));

/* ---------- dictado por voz (si el teléfono lo permite) ---------- */
const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
if (SR) {
    document.querySelectorAll('.mic[data-mic]').forEach(btn => {
        btn.hidden = false;
        btn.addEventListener('click', () => {
            const input = document.getElementById(btn.dataset.mic);
            const rec = new SR();
            rec.lang = 'es-AR';
            rec.interimResults = false;
            btn.classList.add('on');
            rec.onresult = ev => {
                const t = ev.results[0][0].transcript;
                input.value = (input.tagName === 'TEXTAREA' && input.value ? input.value.trim() + ' ' : '') + t;
                input.value = input.value.slice(0, input.maxLength > 0 ? input.maxLength : 300);
            };
            rec.onend = rec.onerror = () => btn.classList.remove('on');
            try { rec.start(); } catch (e) { btn.classList.remove('on'); }
        });
    });
}

/* ---------- arranque ---------- */
window.addEventListener('online', flush);
document.addEventListener('visibilitychange', () => { if (!document.hidden) flush(); });
if ('serviceWorker' in navigator) navigator.serviceWorker.register('sw.css').catch(() => {});
load().then(() => {
    flush();
    if (location.hash === '#presentacion') openProfile();
    const want = +new URLSearchParams(location.search).get('edit');     // viene del botón «Editar» de la página del chico
    const it = want && serverItems.find(f => f.id === want);
    if (it) { currentCol = it.collection_id; renderColBar(); render(); openEdit(it); }
});
