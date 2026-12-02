'use strict';
/*
 * Juegos con las fotos de los chicos.
 * Reglas de diseño: sin tiempo, sin puntos, sin sonido de error. Si se equivoca, el pez
 * vuelve a su lugar y puede intentar de nuevo. Siempre se avanza con el botón "Seguir".
 */
const $ = s => document.querySelector(s);
function el(tag, cls, text) {
    const e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text != null) e.textContent = text;
    return e;
}
const shuffle = a => {
    a = [...a];
    for (let i = a.length - 1; i > 0; i--) { const j = Math.floor(Math.random() * (i + 1)); [a[i], a[j]] = [a[j], a[i]]; }
    return a;
};
const pick = a => a[Math.floor(Math.random() * a.length)];
const src = f => 'img.php?f=' + f.file + '&t=1';

let allItems = [];        // todo lo que se puede jugar con este chico (o con todos)
let fish = [];            // lo que está en juego ahora (según la colección elegida)
let scope = 0;            // 0 = todas las colecciones
let cleanup = null;       // lo que hay que apagar al salir de un juego (relojes, teclado)
let runId = 0;            // cambia al empezar otro juego: sirve para cortar los que esperan cargar fotos
let noun = 'cosa';        // cómo se llama cada cosa ("pez", "auto"…), para los textos
const COLS = window.PV_GAMES.cols || [];
const stage = $('#stage'), menu = $('#menu'), back = $('#back'), head = $('#gameTitle');

function applyScope(id) {
    scope = id;
    fish = id ? allItems.filter(i => +i.collection_id === id) : allItems;
    const col = COLS.find(c => c.id === id);
    noun = col ? col.noun : (COLS.length === 1 ? COLS[0].noun : 'cosa');
    document.querySelectorAll('#scope .chip').forEach(c => c.classList.toggle('sel', +c.dataset.id === id));
    home();
}

function buildScope() {
    const box = $('#scope');
    if (COLS.length < 2) { box.hidden = true; return; }
    box.hidden = false;
    box.replaceChildren();
    for (const [id, label] of [[0, '🌈 Todas'], ...COLS.map(c => [c.id, c.icon + ' ' + c.name])]) {
        const b = el('button', 'chip colchip' + (id === 0 ? ' sel' : ''), label);
        b.type = 'button'; b.dataset.id = id;
        b.addEventListener('click', () => applyScope(id));
        box.append(b);
    }
}

/* ---------- pantalla / ayudas ---------- */
function show(title) {
    runCleanup();
    runId++;
    $('#scope').hidden = true;
    menu.hidden = true; stage.hidden = false; back.hidden = false;
    head.textContent = title;
    stage.replaceChildren();
    window.scrollTo(0, 0);
}
function home() {
    runCleanup();
    runId++;
    stopSpeaking();
    $('#scope').hidden = COLS.length < 2;
    stage.hidden = true; back.hidden = true; menu.hidden = false;
    head.textContent = '🎮 Juegos';
    buildMenu();
}
back.addEventListener('click', home);

function wrong(node) {              // movimiento suave, sin sonido ni mensaje de error
    node.classList.remove('shake');
    void node.offsetWidth;
    node.classList.add('shake');
}
function bravo() { toast('<span class="swim">🐟</span> ¡Muy bien!'); }
function nextButton(fn) {
    const b = el('button', 'btn sea next', 'Seguir ➜');
    b.addEventListener('click', fn);
    stage.append(b);
    b.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}
function picture(f) {
    const i = el('img');
    i.src = src(f); i.alt = f.title || 'Foto';
    return i;
}
function listenBtn(text) {
    const b = el('button', 'btn ghost', '🔊 Escuchar');
    b.addEventListener('click', () => { if (!speak(text)) toast('Este teléfono no tiene voz'); });
    return b;
}

/* ---------- datos ---------- */
const named = () => fish.filter(f => f.title.trim());
const distinctNames = () => new Set(named().map(f => f.title.trim().toLowerCase())).size;
const wordOf = f => ((f.title.trim().split(/\s+/)[0]) || '').toUpperCase().replace(/[^A-ZÁÉÍÓÚÜÑ]/g, '');
const wordOk = f => wordOf(f).length >= 2 && wordOf(f).length <= 10;

function valuesOf(attr) {           // Map valor -> peces que lo tienen
    const m = new Map();
    for (const f of fish) {
        const v = f[attr];
        if (!v) continue;
        if (!m.has(v)) m.set(v, []);
        m.get(v).push(f);
    }
    return m;
}
const sortAttrs = () => Object.keys(ATTRS).filter(a => valuesOf(a).size >= 2);
const oddAttrs = () => Object.keys(ATTRS).filter(a => {
    const g = [...valuesOf(a).values()];
    return g.length >= 2 && g.some(x => x.length >= 3);
});

/* ---------- 1. Escuchá y buscá ---------- */
function gameFind() {
    show('Escuchá y buscá');
    const pool = named();
    const round = () => {
        stage.replaceChildren();
        const target = pick(pool);
        const others = shuffle(pool.filter(f => f.title.trim().toLowerCase() !== target.title.trim().toLowerCase())).slice(0, 2);
        const row = el('div', 'choices');
        let done = false;
        for (const f of shuffle([target, ...others])) {
            const c = el('button', 'card');
            c.append(picture(f));
            c.addEventListener('click', () => {
                if (done) return;
                if (f.id === target.id) {
                    done = true; c.classList.add('ok'); bravo(); speak(target.title); nextButton(round);
                } else wrong(c);
            });
            row.append(c);
        }
        stage.append(el('p', 'prompt', '¿Cuál es…?'), el('p', 'word', target.title), listenBtn(target.title), row);
        speak(target.title);
    };
    round();
}

/* ---------- 2. Armá la palabra ---------- */
function gameWord() {
    show('Armá la palabra');
    const pool = fish.filter(wordOk);
    let help = true;
    const round = () => {
        stage.replaceChildren();
        const f = pick(pool);
        const w = [...wordOf(f)];
        let tiles = shuffle(w.map((ch, i) => ({ ch, i })));
        if (w.length > 1 && tiles.every((t, i) => t.ch === w[i])) tiles.reverse();

        const pic = el('div', 'bigpic'); pic.append(picture(f));
        const model = el('div', 'word', w.join(''));
        model.hidden = !help;
        const helpBtn = el('button', 'btn ghost small', help ? '👁 Ayuda: sí' : '👁 Ayuda: no');
        helpBtn.addEventListener('click', () => {
            help = !help; model.hidden = !help; helpBtn.textContent = help ? '👁 Ayuda: sí' : '👁 Ayuda: no';
        });
        const slots = w.map(() => el('div', 'slot'));
        const slotRow = el('div', 'slots'); slotRow.append(...slots);
        const tileRow = el('div', 'tiles');
        let filled = 0;
        for (const t of tiles) {
            const n = el('button', 'tile', t.ch);
            n.addEventListener('click', () => {
                if (t.used) return;
                if (t.ch === w[filled]) {
                    t.used = true; n.classList.add('used');
                    slots[filled].textContent = t.ch; slots[filled].classList.add('full');
                    filled++;
                    if (filled === w.length) { bravo(); speak(f.title); nextButton(round); }
                } else wrong(n);
            });
            tileRow.append(n);
        }
        const tools = el('div', 'row'); tools.append(listenBtn(f.title), helpBtn);
        stage.append(pic, model, slotRow, tileRow, tools);
    };
    round();
}

/* ---------- 3. Poné cada pez donde va ---------- */
function gameSort() {
    show('Poné cada ' + noun + ' donde va');
    const round = () => {
        stage.replaceChildren();
        const attr = pick(sortAttrs());
        const [[v1, g1], [v2, g2]] = shuffle([...valuesOf(attr)]).slice(0, 2);
        const items = shuffle([
            ...shuffle(g1).slice(0, 3).map(f => ({ f, v: v1 })),
            ...shuffle(g2).slice(0, 3).map(f => ({ f, v: v2 })),
        ]);
        let selected = null, remaining = items.length;

        const binRow = el('div', 'bins');
        for (const v of shuffle([v1, v2])) {
            const bin = el('button', 'bin');
            const lab = el('div', 'binlab');
            if (attr === 'color') { const s = el('span', 'dot'); s.style.background = COLORS[v] || '#ccc'; lab.append(s); }
            lab.append(document.createTextNode(labelOf(attr, v)));
            const drop = el('div', 'drop');
            bin.append(lab, drop);
            bin.addEventListener('click', () => {
                speak(labelOf(attr, v));
                if (!selected) return;
                const it = selected; selected = null;
                it.node.classList.remove('sel');
                if (it.v === v) {
                    it.node.remove();
                    const mini = picture(it.f); mini.className = 'mini';
                    drop.append(mini);
                    if (--remaining === 0) { bravo(); nextButton(round); }
                } else wrong(it.node);
            });
            binRow.append(bin);
        }
        const tray = el('div', 'choices');
        for (const it of items) {
            const c = el('button', 'card');
            c.append(picture(it.f));
            c.addEventListener('click', () => {
                if (selected) selected.node.classList.remove('sel');
                if (selected === it) { selected = null; return; }
                selected = it; it.node = c; c.classList.add('sel');
            });
            it.node = c;
            tray.append(c);
        }
        stage.append(el('p', 'prompt', 'Tocá un pez y después tocá su lugar'), binRow, tray);
    };
    round();
}

/* ---------- 4. ¿Cuál es distinto? ---------- */
function gameOdd() {
    show('¿Cuál es distinto?');
    const round = () => {
        stage.replaceChildren();
        const attr = pick(oddAttrs());
        const groups = [...valuesOf(attr)];
        const big = pick(groups.filter(([, g]) => g.length >= 3));
        const other = pick(groups.filter(([v]) => v !== big[0]));
        const odd = pick(other[1]);
        const items = shuffle([...shuffle(big[1]).slice(0, 3), odd]);
        const row = el('div', 'choices two');
        let done = false;
        for (const f of items) {
            const c = el('button', 'card');
            c.append(picture(f));
            c.addEventListener('click', () => {
                if (done) return;
                if (f.id === odd.id) {
                    done = true; c.classList.add('ok'); bravo();
                    stage.append(el('p', 'prompt', `Los otros tres: ${ATTRS[attr]} ${labelOf(attr, big[0]).toLowerCase()}`));
                    nextButton(round);
                } else wrong(c);
            });
            row.append(c);
        }
        stage.append(el('p', 'prompt', 'Hay uno que no es como los demás'), row);
    };
    round();
}

/* ---------- 5. Memoria ---------- */
function gameMemory() {
    show('Memoria');
    const round = () => {
        stage.replaceChildren();
        const chosen = shuffle(fish).slice(0, Math.min(6, fish.length));
        const deck = shuffle(chosen.flatMap(f => [f, f]));
        const grid = el('div', 'memgrid');
        let first = null, lock = false, matched = 0;
        for (const f of deck) {
            const c = el('button', 'mem');
            const back = el('span', 'back', '🐟');
            const front = picture(f);
            c.append(back, front);
            c.addEventListener('click', () => {
                if (lock || c.classList.contains('up')) return;
                c.classList.add('up');
                if (f.title) speak(f.title);
                if (!first) { first = { f, c }; return; }
                if (first.f.id === f.id) {
                    first.c.classList.add('done'); c.classList.add('done'); first = null;
                    if (++matched === chosen.length) { bravo(); nextButton(round); }
                } else {
                    lock = true;
                    const a = first.c; first = null;
                    setTimeout(() => { a.classList.remove('up'); c.classList.remove('up'); lock = false; }, 1500);
                }
            });
            grid.append(c);
        }
        stage.append(el('p', 'prompt', 'Encontrá los pares'), grid);
    };
    round();
}

/* =====================================================================
 *  Ayudas para los juegos nuevos
 * ===================================================================== */
function setCleanup(fn) { runCleanup(); cleanup = fn; }
function runCleanup() { if (cleanup) { try { cleanup(); } catch (e) { /* nada */ } cleanup = null; } }
const sleep = ms => new Promise(r => setTimeout(r, ms));
const uniqueItems = () => [...new Map(fish.map(f => [f.id, f])).values()];
function loadImg(f) {
    return new Promise(res => { const i = new Image(); i.onload = () => res(i); i.onerror = () => res(null); i.src = src(f); });
}
const speedPref = { blocks: 0, snake: 0 };

/** Botones para elegir la velocidad: la elige el adulto (o el chico), siempre empieza lento. */
function speedBar(levels, current, onChange) {
    const bar = el('div', 'speedbar');
    levels.forEach(([label], i) => {
        const b = el('button', 'chip colchip' + (i === current ? ' sel' : ''), label);
        b.type = 'button';
        b.addEventListener('click', () => {
            bar.querySelectorAll('.chip').forEach((c, k) => c.classList.toggle('sel', k === i));
            onChange(i);
        });
        bar.append(b);
    });
    return bar;
}

/* =====================================================================
 *  ¿Cuál es ese…?  (la silueta, como en el programa del Pokémon)
 * ===================================================================== */
/** Recorta el dibujo del papel y lo pinta todo de un color oscuro. Si no puede separarlo, lo pixela y lo oscurece. */
function silhouette(img) {
    const k = Math.min(360 / img.naturalWidth, 360 / img.naturalHeight, 1);
    const w = Math.max(8, Math.round(img.naturalWidth * k)), h = Math.max(8, Math.round(img.naturalHeight * k));
    const c = document.createElement('canvas');
    c.width = w; c.height = h;
    const x = c.getContext('2d', { willReadFrequently: true });
    x.drawImage(img, 0, 0, w, h);
    const p = x.getImageData(0, 0, w, h).data;

    // color del papel = mediana de los píxeles del borde
    const ed = [[], [], []];
    const take = (px, py) => { const i = (py * w + px) * 4; ed[0].push(p[i]); ed[1].push(p[i + 1]); ed[2].push(p[i + 2]); };
    for (let i = 0; i < w; i += 3) { take(i, 0); take(i, h - 1); }
    for (let j = 0; j < h; j += 3) { take(0, j); take(w - 1, j); }
    const med = a => a.sort((m, n) => m - n)[a.length >> 1];
    const bg = ed.map(med);

    let mask = new Uint8Array(w * h);
    for (let i = 0, n = w * h; i < n; i++) {
        const j = i * 4;
        if (Math.abs(p[j] - bg[0]) + Math.abs(p[j + 1] - bg[1]) + Math.abs(p[j + 2] - bg[2]) > 90) mask[i] = 1;
    }
    for (let pass = 0; pass < 2; pass++) {          // saca motitas y tapa agujeritos
        const out = new Uint8Array(w * h);
        for (let yy = 1; yy < h - 1; yy++) for (let xx = 1; xx < w - 1; xx++) {
            let s = 0;
            for (let dy = -1; dy <= 1; dy++) for (let dx = -1; dx <= 1; dx++) s += mask[(yy + dy) * w + xx + dx];
            out[yy * w + xx] = s >= 5 ? 1 : 0;
        }
        mask = out;
    }
    let count = 0;
    for (let i = 0; i < mask.length; i++) count += mask[i];
    const ratio = count / mask.length;

    if (ratio < 0.02 || ratio > 0.85) {              // no se pudo separar: respaldo
        const tiny = document.createElement('canvas');
        tiny.width = 10; tiny.height = Math.max(2, Math.round(10 * h / w));
        tiny.getContext('2d').drawImage(img, 0, 0, tiny.width, tiny.height);
        x.clearRect(0, 0, w, h);
        x.imageSmoothingEnabled = false;
        x.drawImage(tiny, 0, 0, w, h);
        x.fillStyle = 'rgba(23,40,70,.9)';
        x.fillRect(0, 0, w, h);
        c.meta = { ok: false, w, h, mask };         // la silueta no sirvió con esta foto
        return c;
    }
    const outImg = x.createImageData(w, h);
    for (let i = 0; i < mask.length; i++) {
        if (!mask[i]) continue;
        const j = i * 4;
        outImg.data[j] = 23; outImg.data[j + 1] = 40; outImg.data[j + 2] = 70; outImg.data[j + 3] = 255;
    }
    x.putImageData(outImg, 0, 0);                   // reemplaza todo: afuera del dibujo queda transparente
    c.meta = { ok: true, w, h, mask };
    return c;
}

/* ---------- otras pistas: un pedazo agrandado y pixelado ---------- */
function blankLike(img) {                           // canvas con la proporción de la foto, de hasta 360 px
    const k = Math.min(360 / img.naturalWidth, 360 / img.naturalHeight, 1);
    const c = document.createElement('canvas');
    c.width = Math.max(8, Math.round(img.naturalWidth * k));
    c.height = Math.max(8, Math.round(img.naturalHeight * k));
    return c;
}
function pixelClue(img, cols) {
    const c = blankLike(img), x = c.getContext('2d');
    const tiny = document.createElement('canvas');
    tiny.width = cols; tiny.height = Math.max(2, Math.round(cols * c.height / c.width));
    tiny.getContext('2d').drawImage(img, 0, 0, tiny.width, tiny.height);
    x.imageSmoothingEnabled = false;
    x.drawImage(tiny, 0, 0, c.width, c.height);
    return c;
}
function pieceClue(img, frac, center) {             // un pedazo del dibujo, agrandado
    const c = blankLike(img), x = c.getContext('2d');
    const sw = img.naturalWidth * frac, sh = img.naturalHeight * frac;
    const sx = Math.max(0, Math.min(img.naturalWidth - sw, center.x * img.naturalWidth - sw / 2));
    const sy = Math.max(0, Math.min(img.naturalHeight - sh, center.y * img.naturalHeight - sh / 2));
    x.drawImage(img, sx, sy, sw, sh, 0, 0, c.width, c.height);
    return c;
}
/** Un punto sobre el borde del dibujo (ahí se ve su forma), en proporciones 0..1. */
function pointOnDrawing(meta) {
    if (!meta.ok) return { x: 0.5 + (Math.random() - 0.5) * 0.2, y: 0.5 + (Math.random() - 0.5) * 0.2 };
    const { w, h, mask } = meta;
    const edge = [], inside = [];
    for (let y = 1; y < h - 1; y += 2) for (let x = 1; x < w - 1; x += 2) {
        const i = y * w + x;
        if (!mask[i]) continue;
        (!mask[i - 1] || !mask[i + 1] || !mask[i - w] || !mask[i + w] ? edge : inside).push(i);
    }
    const i = pick(edge.length ? edge : inside);
    return { x: (i % w) / w, y: Math.floor(i / w) / h };
}

/* =====================================================================
 *  ¿Cuál es ese…?  Una pista del dibujo (silueta, un pedacito o pixelado) y tres nombres para elegir.
 *  El botón "Más pista" muestra algo más fácil, hasta ver la foto entera. No se pierde nada.
 * ===================================================================== */
const CLUE_MODES = [['🎲 Mezcladas', 'mix'], ['🕵️ Silueta', 'silueta'], ['🔍 Un pedazo', 'pedazo'], ['🧩 Pixelado', 'pixelado']];
let clueMode = 'mix';

function gameGuess() {
    show('¿Cuál es ese ' + noun + '?');
    const pool = named();
    const mine = runId;
    const round = async () => {
        stage.replaceChildren();
        const target = pick(pool);
        const others = shuffle(pool.filter(f => f.title.trim().toLowerCase() !== target.title.trim().toLowerCase())
            .filter((f, i, a) => a.findIndex(g => g.title.trim().toLowerCase() === f.title.trim().toLowerCase()) === i)).slice(0, 2);
        const names = shuffle([target, ...others]);
        const im = await loadImg(target);
        if (mine !== runId) return;
        if (!im) { toast('No pude cargar la foto'); return; }

        // la silueta solo sirve si se pudo separar el dibujo del papel; si no, se usa otra pista
        const sil = silhouette(im);
        const available = sil.meta.ok ? ['silueta', 'pedazo', 'pixelado'] : ['pedazo', 'pixelado'];
        let mode = clueMode === 'mix' ? pick(available) : clueMode;
        if (!available.includes(mode)) mode = 'pedazo';
        const center = pointOnDrawing(sil.meta);
        const stages = {
            silueta:  [sil, pixelClue(im, 16), null],
            pedazo:   [pieceClue(im, 0.3, center), pieceClue(im, 0.55, center), null],
            pixelado: [pixelClue(im, 10), pixelClue(im, 22), null],
        }[mode];
        const question = {
            silueta: '¿Cuál es ese ' + noun + '?',
            pedazo: '¿De qué ' + noun + ' es este pedacito?',
            pixelado: '¿Cuál es ese ' + noun + '? Se ve borroso',
        }[mode];

        const wrap = el('div', 'silwrap');
        const real = el('img', 'silreal');
        real.src = src(target); real.alt = target.title;
        const mask = el('canvas', 'silmask');
        const mctx = mask.getContext('2d');
        let level = 0;
        const paint = () => {
            const s = stages[level];
            if (!s) { box.classList.add('reveal'); return; }         // foto entera
            mask.width = s.width; mask.height = s.height;
            mctx.clearRect(0, 0, mask.width, mask.height);
            mctx.drawImage(s, 0, 0);
        };
        wrap.append(real, mask);
        const box = el('div', 'sil');
        box.append(wrap);

        const list = el('div', 'optlist');
        let done = false;
        for (const f of names) {
            const b = el('button', 'optbtn', f.title);
            b.addEventListener('click', () => {
                if (done) return;
                if (f.id === target.id) {
                    done = true; b.classList.add('ok'); box.classList.add('reveal'); more.disabled = true;
                    bravo(); speak('¡Es ' + target.title + '!');
                    nextButton(round);
                } else wrong(b);
            });
            list.append(b);
        }
        const more = el('button', 'btn ghost small', '💡 Más pista');
        more.addEventListener('click', () => {
            if (level < stages.length - 1) level++;
            paint();
            if (level >= stages.length - 1) more.disabled = true;
        });
        const hear = el('button', 'btn ghost small', '🔊 Escuchar las opciones');
        hear.addEventListener('click', () => speakAll([question, ...names.map(f => f.title)]));
        const tools = el('div', 'row'); tools.append(more, hear);
        const modes = speedBar(CLUE_MODES, CLUE_MODES.findIndex(m => m[1] === clueMode), i => { clueMode = CLUE_MODES[i][1]; round(); });
        paint();
        stage.append(modes, el('p', 'prompt', question), box, list, tools);
        speakAll([question]);
    };
    round();
}

/* =====================================================================
 *  Combiná 3  (como Candy Crush, con sus fotos; sin tiempo, sin perder)
 * ===================================================================== */
function gameMatch3() {
    show('Combiná 3');
    const N = 6, GOAL = 8;
    const types = shuffle(uniqueItems()).slice(0, 5);
    let board = [], selected = null, busy = false, combos = 0, hintTimer = null;
    const rnd = () => Math.floor(Math.random() * types.length);
    const tiles = [];

    const matches = () => {
        const m = new Set();
        for (let r = 0; r < N; r++) for (let c = 0; c < N; c++) {
            const t = board[r][c];
            if (t < 0) continue;
            if (c <= N - 3 && board[r][c + 1] === t && board[r][c + 2] === t) { m.add(r * N + c); m.add(r * N + c + 1); m.add(r * N + c + 2); }
            if (r <= N - 3 && board[r + 1][c] === t && board[r + 2][c] === t) { m.add(r * N + c); m.add((r + 1) * N + c); m.add((r + 2) * N + c); }
        }
        return m;
    };
    const swap = (a, b) => { const t = board[a.r][a.c]; board[a.r][a.c] = board[b.r][b.c]; board[b.r][b.c] = t; };
    function findMove() {
        for (let r = 0; r < N; r++) for (let c = 0; c < N; c++) {
            for (const [dr, dc] of [[0, 1], [1, 0]]) {
                const a = { r, c }, b = { r: r + dr, c: c + dc };
                if (b.r >= N || b.c >= N) continue;
                swap(a, b);
                const ok = matches().size > 0;
                swap(a, b);
                if (ok) return [a, b];
            }
        }
        return null;
    }
    function fresh() {
        do {
            board = Array.from({ length: N }, () => Array(N).fill(-1));
            for (let r = 0; r < N; r++) for (let c = 0; c < N; c++) {
                let t, tries = 0;
                do { t = rnd(); tries++; }
                while (tries < 25 && ((c >= 2 && board[r][c - 1] === t && board[r][c - 2] === t) || (r >= 2 && board[r - 1][c] === t && board[r - 2][c] === t)));
                board[r][c] = t;
            }
        } while (matches().size || !findMove());
    }

    const info = el('p', 'prompt', '');
    const grid = el('div', 'm3');
    const showCount = () => { info.textContent = 'Combinaciones: ' + Math.min(combos, GOAL) + ' de ' + GOAL; };

    function draw(clearing = new Set(), hint = []) {
        grid.replaceChildren();
        tiles.length = 0;
        for (let r = 0; r < N; r++) for (let c = 0; c < N; c++) {
            const k = r * N + c;
            const f = types[board[r][c]];
            const b = el('button', 'm3tile' + (clearing.has(k) ? ' clearing' : '') + (selected && selected.r === r && selected.c === c ? ' sel' : '')
                + (hint.includes(k) ? ' hint' : ''));
            b.append(picture(f));
            b.addEventListener('click', () => tap(r, c));
            tiles.push(b);
            grid.append(b);
        }
    }

    async function resolve() {
        busy = true;
        let m;
        while ((m = matches()).size) {
            draw(m);
            await sleep(380);
            for (const k of m) board[Math.floor(k / N)][k % N] = -1;
            for (let c = 0; c < N; c++) {                       // las de arriba caen y entran fichas nuevas
                let w = N - 1;
                for (let r = N - 1; r >= 0; r--) if (board[r][c] >= 0) { board[w][c] = board[r][c]; if (w !== r) board[r][c] = -1; w--; }
                for (let r = w; r >= 0; r--) board[r][c] = rnd();
            }
            combos++;
            showCount();
            draw();
            await sleep(260);
        }
        if (combos >= GOAL) { bravo(); nextButton(gameMatch3); busy = false; return; }
        if (!findMove()) { toast('Mezclamos las fichas'); fresh(); draw(); }
        busy = false;
    }

    function tap(r, c) {
        if (busy) return;
        clearTimeout(hintTimer);
        if (!selected || (Math.abs(selected.r - r) + Math.abs(selected.c - c)) !== 1) {
            selected = (selected && selected.r === r && selected.c === c) ? null : { r, c };
            draw();
            return;
        }
        const a = selected, b = { r, c };
        selected = null;
        swap(a, b);
        if (matches().size) { resolve(); return; }
        swap(a, b);                                             // no arma nada: vuelven a su lugar, sin drama
        draw();
        wrong(tiles[a.r * N + a.c]); wrong(tiles[b.r * N + b.c]);
    }

    const help = el('button', 'btn ghost small', '💡 Ayuda');
    help.addEventListener('click', () => {
        if (busy) return;
        const mv = findMove();
        if (!mv) return;
        draw(new Set(), mv.map(p => p.r * N + p.c));
        clearTimeout(hintTimer);
        hintTimer = setTimeout(() => { if (!busy) draw(); }, 2500);
    });
    const again = el('button', 'btn ghost small', '🔀 Mezclar');
    again.addEventListener('click', () => { if (!busy) { selected = null; fresh(); draw(); } });
    const tools = el('div', 'row'); tools.append(help, again);

    fresh(); draw(); showCount();
    stage.append(info, grid, tools, el('p', 'calmnote', 'Tocá una foto y después otra que esté al lado para cambiarlas. Si juntás 3 iguales, desaparecen. Sin apuro: no se pierde.'));
    setCleanup(() => clearTimeout(hintTimer));
}

/* =====================================================================
 *  Bloques  (como Tetris, con piezas hechas de sus fotos; muy lento al principio, sin perder)
 * ===================================================================== */
async function gameBlocks() {
    show('Bloques');
    const mine = runId;
    const W = 8, H = 14, GOAL = 6;
    const LEVELS = [['🐢 Muy lento', 1500], ['🚶 Lento', 1000], ['🏃 Normal', 650]];
    const items = shuffle(uniqueItems()).slice(0, 6);
    const imgs = (await Promise.all(items.map(loadImg))).filter(Boolean);
    if (mine !== runId) return;
    if (!imgs.length) { toast('No pude cargar las fotos'); home(); return; }

    // el tablero tiene que entrar en la pantalla junto con los botones, sin desplazarse
    const cell = Math.max(20, Math.min(40, Math.floor((Math.min(window.innerWidth, 520) - 48) / W), Math.floor((window.innerHeight - 400) / H)));
    const cv = el('canvas', 'tcanvas');
    cv.width = W * cell; cv.height = H * cell;
    const ctx = cv.getContext('2d');
    const SHAPES = [[[1, 1, 1, 1]], [[1, 1], [1, 1]], [[0, 1, 0], [1, 1, 1]], [[1, 0, 0], [1, 1, 1]], [[0, 0, 1], [1, 1, 1]], [[0, 1, 1], [1, 1, 0]], [[1, 1, 0], [0, 1, 1]]];
    const newGrid = () => Array.from({ length: H }, () => Array(W).fill(-1));
    const rot = m => m[0].map((_, i) => m.map(row => row[i]).reverse());
    let grid = newGrid(), piece = null, lines = 0, paused = false, timer = null, level = speedPref.blocks;
    const fits = (m, x, y) => m.every((row, j) => row.every((v, i) => !v || (x + i >= 0 && x + i < W && y + j < H && (y + j < 0 || grid[y + j][x + i] < 0))));

    const info = el('p', 'prompt', '');
    const showLines = () => { info.textContent = 'Líneas: ' + Math.min(lines, GOAL) + ' de ' + GOAL; };
    const pauseMsg = el('p', 'calmnote', 'Sin apuro: podés frenar cuando quieras.');

    function drawCell(i, x, y) {
        const im = imgs[i], s = Math.min(im.naturalWidth, im.naturalHeight);
        ctx.drawImage(im, (im.naturalWidth - s) / 2, (im.naturalHeight - s) / 2, s, s, x * cell + 1, y * cell + 1, cell - 2, cell - 2);
    }
    function draw() {
        ctx.fillStyle = '#eef7fb'; ctx.fillRect(0, 0, cv.width, cv.height);
        ctx.strokeStyle = '#d5e8f1'; ctx.lineWidth = 1;
        for (let i = 1; i < W; i++) { ctx.beginPath(); ctx.moveTo(i * cell + .5, 0); ctx.lineTo(i * cell + .5, cv.height); ctx.stroke(); }
        for (let j = 1; j < H; j++) { ctx.beginPath(); ctx.moveTo(0, j * cell + .5); ctx.lineTo(cv.width, j * cell + .5); ctx.stroke(); }
        for (let j = 0; j < H; j++) for (let i = 0; i < W; i++) if (grid[j][i] >= 0) drawCell(grid[j][i], i, j);
        if (piece) piece.m.forEach((row, j) => row.forEach((v, i) => { if (v) drawCell(piece.img, piece.x + i, piece.y + j); }));
    }
    function spawn() {
        const m = pick(SHAPES).map(r => [...r]);
        piece = { m, x: Math.floor((W - m[0].length) / 2), y: 0, img: Math.floor(Math.random() * imgs.length) };
        if (!fits(m, piece.x, piece.y)) { grid = newGrid(); toast('¡Empezamos de nuevo!'); }   // no hay "game over": se despeja y sigue
        draw();
    }
    function stopTimer() { clearInterval(timer); timer = null; }
    function startTimer() { stopTimer(); timer = setInterval(() => { if (!paused && piece) step(); }, LEVELS[level][1]); }
    function lock() {
        piece.m.forEach((row, j) => row.forEach((v, i) => { if (v && piece.y + j >= 0) grid[piece.y + j][piece.x + i] = piece.img; }));
        let n = 0;
        for (let j = H - 1; j >= 0; j--) {
            if (grid[j].every(v => v >= 0)) { grid.splice(j, 1); grid.unshift(Array(W).fill(-1)); n++; j++; }
        }
        if (n) { lines += n; showLines(); }
        piece = null;
        if (lines >= GOAL) { stopTimer(); draw(); bravo(); nextButton(gameBlocks); return; }
        spawn();
    }
    function step() {
        if (fits(piece.m, piece.x, piece.y + 1)) piece.y++; else lock();
        draw();
    }
    const act = {
        left: () => { if (piece && !paused && fits(piece.m, piece.x - 1, piece.y)) { piece.x--; draw(); } },
        right: () => { if (piece && !paused && fits(piece.m, piece.x + 1, piece.y)) { piece.x++; draw(); } },
        rot: () => {
            if (!piece || paused) return;
            const r = rot(piece.m);
            for (const dx of [0, -1, 1, -2, 2]) if (fits(r, piece.x + dx, piece.y)) { piece.m = r; piece.x += dx; draw(); return; }
        },
        down: () => { if (piece && !paused) step(); },
        drop: () => { if (!piece || paused) return; while (fits(piece.m, piece.x, piece.y + 1)) piece.y++; lock(); draw(); },
    };
    const onKey = e => {
        const map = { ArrowLeft: 'left', ArrowRight: 'right', ArrowUp: 'rot', ArrowDown: 'down', ' ': 'drop' };
        if (map[e.key]) { e.preventDefault(); act[map[e.key]](); }
    };
    const setPaused = p => {
        paused = p;
        pauseBtn.textContent = p ? '▶ Seguir jugando' : '⏸ Pausa';
        pauseMsg.textContent = p ? 'En pausa. Cuando quieras, seguimos.' : 'Sin apuro: podés frenar cuando quieras.';
    };
    const onVis = () => { if (document.hidden) setPaused(true); };

    const ctl = el('div', 'ctl');
    for (const [label, name, aria] of [['◀', 'left', 'Izquierda'], ['↻', 'rot', 'Girar'], ['▶', 'right', 'Derecha'], ['⬇', 'down', 'Bajar un poco'], ['⏬', 'drop', 'Soltar hasta abajo']]) {
        const b = el('button', null, label);
        b.type = 'button'; b.setAttribute('aria-label', aria);
        b.addEventListener('click', () => act[name]());
        ctl.append(b);
    }
    const pauseBtn = el('button', 'btn ghost small', '⏸ Pausa');
    pauseBtn.addEventListener('click', () => setPaused(!paused));
    const bar = speedBar(LEVELS, level, i => { level = speedPref.blocks = i; startTimer(); });
    const tools = el('div', 'row'); tools.append(pauseBtn);

    showLines();
    stage.append(info, cv, ctl, tools, bar, pauseMsg);
    document.addEventListener('keydown', onKey);
    document.addEventListener('visibilitychange', onVis);
    setCleanup(() => { stopTimer(); document.removeEventListener('keydown', onKey); document.removeEventListener('visibilitychange', onVis); });
    spawn();
    startTimer();
}

/* =====================================================================
 *  Víbora  (come la foto que dice el cartel; da la vuelta por los bordes, no hay choque que termine el juego)
 * ===================================================================== */
async function gameSnake() {
    show('Víbora');
    const mine = runId;
    const G = 10, GOAL = 8;
    const LEVELS = [['🐢 Muy lento', 650], ['🚶 Lento', 450], ['🏃 Normal', 300]];
    const items = shuffle(uniqueItems()).slice(0, 8);
    const loaded = (await Promise.all(items.map(async f => [f, await loadImg(f)]))).filter(p => p[1]);
    if (mine !== runId) return;
    if (!loaded.length) { toast('No pude cargar las fotos'); home(); return; }

    const names = new Set(loaded.filter(p => p[0].title.trim()).map(p => p[0].title.trim().toLowerCase()));
    const readMode = names.size >= 2;          // si hay nombres, hay que leer qué comer; si no, se come cualquiera
    const foodsN = Math.min(3, loaded.length);
    const cell = Math.max(20, Math.min(36, Math.floor((Math.min(window.innerWidth, 520) - 48) / G), Math.floor((window.innerHeight - 460) / G)));
    const cv = el('canvas', 'tcanvas');
    cv.width = G * cell; cv.height = G * cell;
    const ctx = cv.getContext('2d');

    let snake, dir, nextDir, grow, foods, target, eaten = 0, paused = false, timer = null, level = speedPref.snake;
    const startSnake = () => { snake = [{ x: 4, y: 5 }, { x: 3, y: 5 }, { x: 2, y: 5 }]; dir = nextDir = { x: 1, y: 0 }; grow = 0; };
    const info = el('p', 'prompt', '');
    const targetBox = el('div', 'target', '');
    const showCount = () => { info.textContent = 'Comidas: ' + Math.min(eaten, GOAL) + ' de ' + GOAL; };
    const pauseMsg = el('p', 'calmnote', 'Sin apuro: la víbora da la vuelta por los bordes y vos podés frenar cuando quieras.');

    const free = () => {
        const taken = new Set(snake.map(s => s.x + ',' + s.y).concat(foods.map(f => f.x + ',' + f.y)));
        for (let tries = 0; tries < 200; tries++) {
            const x = Math.floor(Math.random() * G), y = Math.floor(Math.random() * G);
            if (!taken.has(x + ',' + y)) return { x, y };
        }
        return { x: 0, y: 0 };
    };
    function newFoods() {
        foods = [];
        let picks;
        if (readMode) {
            const named = loaded.filter(p => p[0].title.trim());
            const t = pick(named);
            const others = shuffle(loaded.filter(p => p[0].title.trim().toLowerCase() !== t[0].title.trim().toLowerCase())).slice(0, foodsN - 1);
            picks = shuffle([t, ...others]);
            target = t;
            targetBox.textContent = 'Comé: ' + t[0].title;
            speak('Comé ' + t[0].title);
        } else {
            picks = shuffle(loaded).slice(0, foodsN);
            target = null;
            targetBox.textContent = 'Comé las fotos';
        }
        for (const p of picks) foods.push({ ...free(), p });
    }

    function drawFood(f) {
        const im = f.p[1], s = Math.min(im.naturalWidth, im.naturalHeight);
        ctx.drawImage(im, (im.naturalWidth - s) / 2, (im.naturalHeight - s) / 2, s, s, f.x * cell + 1, f.y * cell + 1, cell - 2, cell - 2);
    }
    function draw() {
        ctx.fillStyle = '#eef7fb'; ctx.fillRect(0, 0, cv.width, cv.height);
        ctx.strokeStyle = '#d5e8f1';
        for (let i = 1; i < G; i++) {
            ctx.beginPath(); ctx.moveTo(i * cell + .5, 0); ctx.lineTo(i * cell + .5, cv.height); ctx.stroke();
            ctx.beginPath(); ctx.moveTo(0, i * cell + .5); ctx.lineTo(cv.width, i * cell + .5); ctx.stroke();
        }
        foods.forEach(drawFood);
        snake.forEach((s, i) => {
            ctx.fillStyle = i === 0 ? '#2e7d32' : (i % 2 ? '#66bb6a' : '#81c784');
            const pad = i === 0 ? 1 : 3;
            ctx.beginPath();
            ctx.roundRect(s.x * cell + pad, s.y * cell + pad, cell - 2 * pad, cell - 2 * pad, cell / 3);
            ctx.fill();
        });
        const h = snake[0], cx = h.x * cell + cell / 2, cy = h.y * cell + cell / 2;
        ctx.fillStyle = '#fff';
        for (const side of [-1, 1]) {
            const ex = cx + dir.x * cell * .18 + (dir.y ? side * cell * .2 : 0), ey = cy + dir.y * cell * .18 + (dir.x ? side * cell * .2 : 0);
            ctx.beginPath(); ctx.arc(ex, ey, cell * .1, 0, 7); ctx.fill();
        }
    }
    function step() {
        dir = nextDir;
        const h = snake[0];
        const nh = { x: (h.x + dir.x + G) % G, y: (h.y + dir.y + G) % G };
        const body = grow > 0 ? snake : snake.slice(0, -1);
        if (body.some(s => s.x === nh.x && s.y === nh.y)) {      // se tocó a sí misma: arranca de nuevo, sin perder lo comido
            startSnake(); toast('¡Ups! Seguimos'); draw(); return;
        }
        snake.unshift(nh);
        if (grow > 0) grow--; else snake.pop();
        const hit = foods.find(f => f.x === nh.x && f.y === nh.y);
        if (hit && (!readMode || hit.p === target)) {
            grow += 1; eaten++; showCount();
            if (readMode) speak(hit.p[0].title);
            if (eaten >= GOAL) { stopTimer(); draw(); bravo(); nextButton(gameSnake); return; }
            newFoods();
        }
        draw();
    }
    function stopTimer() { clearInterval(timer); timer = null; }
    function startTimer() { stopTimer(); timer = setInterval(() => { if (!paused) step(); }, LEVELS[level][1]); }
    const turn = (x, y) => { if (!(x === -dir.x && y === -dir.y)) nextDir = { x, y }; };
    const act = { up: () => turn(0, -1), down: () => turn(0, 1), left: () => turn(-1, 0), right: () => turn(1, 0) };
    const onKey = e => {
        const map = { ArrowUp: 'up', ArrowDown: 'down', ArrowLeft: 'left', ArrowRight: 'right' };
        if (map[e.key]) { e.preventDefault(); act[map[e.key]](); }
    };
    let t0 = null;
    cv.addEventListener('touchstart', e => { t0 = e.touches[0]; }, { passive: true });
    cv.addEventListener('touchend', e => {
        if (!t0) return;
        const t = e.changedTouches[0], dx = t.clientX - t0.clientX, dy = t.clientY - t0.clientY;
        t0 = null;
        if (Math.max(Math.abs(dx), Math.abs(dy)) < 24) return;
        if (Math.abs(dx) > Math.abs(dy)) act[dx > 0 ? 'right' : 'left'](); else act[dy > 0 ? 'down' : 'up']();
    }, { passive: true });
    const setPaused = p => {
        paused = p;
        pauseBtn.textContent = p ? '▶ Seguir jugando' : '⏸ Pausa';
        pauseMsg.textContent = p ? 'En pausa. Cuando quieras, seguimos.' : 'Sin apuro: la víbora da la vuelta por los bordes y vos podés frenar cuando quieras.';
    };
    const onVis = () => { if (document.hidden) setPaused(true); };

    const dpad = el('div', 'dpad');
    for (const [label, name, aria] of [['▲', 'up', 'Arriba'], ['◀', 'left', 'Izquierda'], ['▶', 'right', 'Derecha'], ['▼', 'down', 'Abajo']]) {
        const b = el('button', 'd-' + name, label);
        b.type = 'button'; b.setAttribute('aria-label', aria);
        b.addEventListener('click', () => act[name]());
        dpad.append(b);
    }
    const pauseBtn = el('button', 'btn ghost small', '⏸ Pausa');
    pauseBtn.addEventListener('click', () => setPaused(!paused));
    const hear = el('button', 'btn ghost small', '🔊 Escuchar');
    hear.addEventListener('click', () => { if (target) speak('Comé ' + target[0].title); });
    const bar = speedBar(LEVELS, level, i => { level = speedPref.snake = i; startTimer(); });
    const tools = el('div', 'row'); tools.append(pauseBtn); if (readMode) tools.append(hear);

    startSnake(); newFoods(); showCount(); draw();
    stage.append(targetBox, info, cv, dpad, tools, bar, pauseMsg);
    document.addEventListener('keydown', onKey);
    document.addEventListener('visibilitychange', onVis);
    setCleanup(() => { stopTimer(); document.removeEventListener('keydown', onKey); document.removeEventListener('visibilitychange', onVis); });
    startTimer();
}

/* ---------- menú ---------- */
const GAMES = [
    { t: '🔊 Escuchá y buscá', run: gameFind, ok: () => distinctNames() >= 3,
      need: 'Hacen falta 3 fotos con nombres distintos' },
    { t: () => '🕵️ ¿Cuál es ese ' + noun + '?', run: gameGuess, ok: () => distinctNames() >= 3,
      need: 'Hacen falta 3 fotos con nombres distintos' },
    { t: '🔤 Armá la palabra', run: gameWord, ok: () => fish.some(wordOk),
      need: 'Hace falta una foto con nombre' },
    { t: () => '🧺 Poné cada ' + noun + ' donde va', run: gameSort, ok: () => sortAttrs().length > 0,
      need: 'Marcá cómo son (color, dibujo, tamaño o tipo) en al menos 2 formas distintas' },
    { t: '🔎 ¿Cuál es distinto?', run: gameOdd, ok: () => oddAttrs().length > 0,
      need: 'Hacen falta 3 iguales en algo y 1 distinto, ya marcados' },
    { t: '🃏 Memoria', run: gameMemory, ok: () => fish.length >= 3,
      need: 'Hacen falta 3 fotos' },
    // juegos conocidos, en modo tranquilo (sin tiempo, sin perder, velocidad elegible)
    { calm: true, t: '🍬 Combiná 3', run: gameMatch3, ok: () => uniqueItems().length >= 3,
      need: 'Hacen falta 3 fotos distintas' },
    { calm: true, t: '🧱 Bloques', run: gameBlocks, ok: () => uniqueItems().length >= 1,
      need: 'Hace falta al menos 1 foto' },
    { calm: true, t: '🐍 Víbora', run: gameSnake, ok: () => uniqueItems().length >= 1,
      need: 'Hace falta al menos 1 foto' },
];

function buildMenu() {
    menu.replaceChildren();
    if (!fish.length) {
        const e = el('div', 'empty-state');
        e.append(el('div', 'logo', '🐟'), document.createTextNode('Todavía no hay fotos para jugar'));
        menu.append(e);
        return;
    }
    let calmTitle = false;
    for (const g of GAMES) {
        if (g.calm && !calmTitle) {
            calmTitle = true;
            menu.append(el('h3', 'sub', 'Para jugar tranquilo (sin tiempo y sin perder)'));
        }
        const ok = g.ok();
        const b = el('button', 'gamebtn' + (ok ? '' : ' off'));
        b.append(el('span', 'gt', typeof g.t === 'function' ? g.t() : g.t));
        if (!ok) b.append(el('span', 'need', g.need));
        b.addEventListener('click', () => { if (ok) g.run(); else toast(g.need, 3200); });
        menu.append(b);
    }
}

async function init() {
    try {
        const r = await fetch('api.php?action=list&u=' + encodeURIComponent(window.PV_GAMES.u), { credentials: 'same-origin' });
        if (r.status === 401) { location.href = 'login.php'; return; }
        allItems = (await r.json()).items || [];
    } catch (e) {
        toast('Necesito internet para jugar');
    }
    buildScope();
    applyScope(0);
}
if ('serviceWorker' in navigator) navigator.serviceWorker.register('sw.css').catch(() => {});
init();
