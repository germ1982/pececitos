'use strict';
/* Diálogo para editar una foto (nombre, color, dibujo, tamaño, tipo, colección, foto nueva, borrar).
 * Lo usan «Mi espacio» (app.php) y la página del chico (kid.php): el HTML sale de edit_dialog() en lib.php.
 * Uso:  ItemEdit.open(item, colecciones, alTerminar)   —  item = {id, file, title, color, pattern, size, kind, collection_id} */
const ItemEdit = (() => {
    const el = id => document.getElementById(id);
    const picked = { color: '', pattern: '', size: '' };
    let current = null, cols = [], done = () => { };

    async function send(fields, blob) {
        const fd = new FormData();
        for (const k in fields) fd.append(k, fields[k]);
        if (blob) fd.append('photo', blob, 'foto.jpg');
        const r = await fetch('api.php', { method: 'POST', body: fd, credentials: 'same-origin' });
        if (r.status === 401) { location.href = 'login.php'; throw new Error('auth'); }
        const j = await r.json();
        if (!r.ok || j.error) throw new Error(j.error || 'error');
        return j;
    }

    function offline() {
        if (navigator.onLine) return false;
        toast('Necesito internet para eso');
        return true;
    }

    // botones para elegir color / dibujo / tamaño; tocar el que ya está elegido lo desmarca
    function chips(attr, boxId, values, isColor) {
        const box = el(boxId);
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

    function open(f, collections, alTerminar) {
        current = f;
        cols = collections || [];
        done = alTerminar || (() => { });
        picked.color = f.color || ''; picked.pattern = f.pattern || ''; picked.size = f.size || '';
        el('editImg').src = 'img.php?f=' + f.file;
        el('editTitle').value = f.title;
        el('editKind').value = f.kind || '';
        chips('color', 'optColor', COLORS, true);
        chips('pattern', 'optPattern', PATTERNS, false);
        chips('size', 'optSize', SIZES, false);
        const sel = el('editCol');
        sel.replaceChildren();
        for (const c of cols) {
            const o = document.createElement('option');
            o.value = c.id; o.textContent = c.icon + ' ' + c.name; o.selected = +c.id === +f.collection_id;
            sel.append(o);
        }
        el('editColLbl').hidden = sel.hidden = cols.length < 2;
        el('editDlg').showModal();
        if (f.title) speak(f.title);          // al tocar, dice el nombre
    }

    el('editSpeak').addEventListener('click', () => {
        const t = el('editTitle').value.trim();
        if (!t) { toast('Todavía no tiene nombre'); return; }
        if (!speak(t)) toast('Este teléfono no tiene voz');
    });
    el('editClose').addEventListener('click', () => { stopSpeaking(); el('editDlg').close(); });

    el('editSave').addEventListener('click', async () => {
        if (!current || offline()) return;
        try {
            await send({
                action: 'update', id: current.id, title: el('editTitle').value.trim(),
                color: picked.color, pattern: picked.pattern, size: picked.size, kind: el('editKind').value.trim(),
                collection_id: el('editCol').value || current.collection_id,
            });
            el('editDlg').close();
            stopSpeaking();
            toast('<span class="swim">🐟</span> ¡Cambiado!');
            done();
        } catch (e) { toast('No se pudo guardar'); }
    });

    async function replacePhoto(input) {
        const f = input.files[0];
        input.value = '';
        if (!f || !current || offline()) return;
        try {
            await send({ action: 'photo', id: current.id }, await shrink(f));
            el('editDlg').close();
            toast('<span class="swim">🐟</span> ¡Foto nueva!');
            done();
        } catch (err) { toast('No se pudo cambiar la foto'); }
    }
    el('editFile').addEventListener('change', e => replacePhoto(e.target));
    el('editFileGal').addEventListener('change', e => replacePhoto(e.target));

    el('editTrash').addEventListener('click', async () => {
        if (!current || offline()) return;
        if (!confirm('¿Borrar esto?')) return;
        try {
            await send({ action: 'trash', id: current.id });
            el('editDlg').close();
            toast('Se fue a la papelera');
            done();
        } catch (e) { toast('No se pudo borrar'); }
    });

    return { open };
})();

/** Achica la foto antes de subirla (lado máximo 1280 px, JPEG): usa menos datos y se sube más rápido. */
async function shrink(file, max = 1280) {
    const bmp = await createImageBitmap(file, { imageOrientation: 'from-image' });
    const r = Math.min(1, max / Math.max(bmp.width, bmp.height));
    const c = document.createElement('canvas');
    c.width = Math.round(bmp.width * r);
    c.height = Math.round(bmp.height * r);
    c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
    return new Promise(res => c.toBlob(res, 'image/jpeg', 0.8));
}
