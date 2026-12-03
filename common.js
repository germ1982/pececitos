'use strict';
/* Cosas compartidas: voz, avisos y nombres de las características de los peces. */

/* Dentro de la app de Android (carpeta android/) la ventana no trae voz, dictado, imprimir ni compartir:
 * se los pide a la app por «AndroidApp». En un navegador común este bloque no hace nada. */
(() => {
    const app = window.AndroidApp;
    if (!app) return;
    const put = (obj, name, value) => Object.defineProperty(obj, name, { value, configurable: true, writable: true });
    put(window, 'SpeechSynthesisUtterance', function (text) { this.text = text; this.rate = 1; });
    put(window, 'speechSynthesis', {
        getVoices: () => [],
        addEventListener: () => { },
        cancel: () => app.stopSpeaking(),
        speak: u => app.speak(String(u.text), Number(u.rate) || 1),
    });
    let listening = null;
    put(window, 'SpeechRecognition', function () {
        this.start = () => { listening = this; app.listen(); };
    });
    window.androidHeard = text => {                      // lo llama la app al terminar el dictado
        const rec = listening;
        listening = null;
        if (!rec) return;
        if (text && rec.onresult) rec.onresult({ results: [[{ transcript: text }]] });
        if (rec.onend) rec.onend();
    };
    put(window, 'print', () => app.print(document.title));
    put(navigator, 'share', d => { app.share([d.text, d.url].filter(Boolean).join('\n')); return Promise.resolve(); });
})();

const COLORS = {
    rojo: '#e53935', naranja: '#fb8c00', amarillo: '#fdd835', verde: '#43a047', azul: '#1e88e5',
    violeta: '#8e24aa', rosa: '#f06292', marron: '#8d6e63', negro: '#263238', blanco: '#ffffff',
};
const PATTERNS = { liso: 'Liso', rayas: 'Rayas', puntos: 'Puntos' };
const SIZES = { chico: 'Chico', mediano: 'Mediano', grande: 'Grande' };
const ATTRS = { color: 'color', pattern: 'dibujo', size: 'tamaño', kind: 'tipo' };

/* nombres que ve el chico para cada opción de diseño del libro (los valores son los de DESIGN_OPTS en lib.php) */
const DESIGN_TITLES = { theme: 'Estilo', layout: 'Cómo se acomodan las viñetas', shape: 'Forma de las fotos', page: 'Tamaño de la hoja', size: 'Tamaño de la letra' };
const DESIGN_LABELS = {
    theme:  { oceano: '🌊 Océano', clasico: '📜 Clásico', historieta: '💥 Historieta', arcoiris: '🌈 Arcoíris', sencillo: '✏️ Sencillo (ahorra tinta)' },
    layout: { grande: '🖼 Una grande', hist2: '2️⃣ Dos por hoja', hist4: '4️⃣ Cuatro por hoja', zigzag: '↔️ Zigzag', globo: '💬 Con globo' },
    shape:  { redondeada: '▢ Redondeada', cuadrada: '⬜ Cuadrada', circulo: '⚪ Círculo', ovalo: '⬭ Óvalo', hexagono: '⬡ Hexágono', polaroid: '📷 Polaroid' },
    page:   { a5v: '📕 A5 vertical', a4v: '📘 A4 vertical', a5h: '📗 A5 horizontal', cuadrado: '🟦 Cuadrado' },
    size:   { normal: 'Aa Normal', grande: 'Aa Grande', enorme: 'Aa Enorme' },
};

const cap = s => s ? s[0].toUpperCase() + s.slice(1) : s;
function labelOf(attr, v) {
    if (attr === 'color') return cap(v);
    if (attr === 'pattern') return PATTERNS[v] || cap(v);
    if (attr === 'size') return SIZES[v] || cap(v);
    return cap(v);
}

/* ---------- aviso corto abajo ---------- */
let toastTimer;
function toast(html, ms = 2200) {
    const t = document.getElementById('toast');
    if (!t) return;
    t.innerHTML = html;
    t.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => t.classList.remove('show'), ms);
}

/* ---------- voz del teléfono (gratis, sin internet, sin enviar nada a nadie) ---------- */
const hasVoice = 'speechSynthesis' in window;
let ttsVoice = null;
function pickVoice() {
    const vs = speechSynthesis.getVoices();
    for (const l of ['es-AR', 'es-US', 'es-MX', 'es-ES']) {
        const v = vs.find(x => x.lang.replace('_', '-') === l);
        if (v) { ttsVoice = v; return; }
    }
    ttsVoice = vs.find(x => x.lang.toLowerCase().startsWith('es')) || null;
}
if (hasVoice) {
    pickVoice();
    speechSynthesis.addEventListener('voiceschanged', pickVoice);
}
function stopSpeaking() { if (hasVoice) speechSynthesis.cancel(); }
/** Activa los botones 🎤 (dictado por voz) de la página, si el teléfono lo permite. */
function attachDictation(root = document) {
    const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (!SR) return;
    root.querySelectorAll('.mic[data-mic]').forEach(btn => {
        btn.hidden = false;
        btn.addEventListener('click', () => {
            const input = document.getElementById(btn.dataset.mic);
            const rec = new SR();
            rec.lang = 'es-AR';
            rec.interimResults = false;
            btn.classList.add('on');
            rec.onresult = ev => {
                const t = ev.results[0][0].transcript;
                const base = input.tagName === 'TEXTAREA' && input.value ? input.value.trim() + ' ' : '';
                input.value = (base + t).slice(0, input.maxLength > 0 ? input.maxLength : 300);
                input.dispatchEvent(new Event('change', { bubbles: true }));
            };
            rec.onend = rec.onerror = () => btn.classList.remove('on');
            try { rec.start(); } catch (e) { btn.classList.remove('on'); }
        });
    });
}

/** Dice varias frases una después de la otra (por ejemplo, las tres opciones). */
function speakAll(texts) {
    if (!hasVoice) return false;
    speechSynthesis.cancel();
    for (const t of texts) {
        if (!t) continue;
        const u = new SpeechSynthesisUtterance(t);
        u.lang = ttsVoice ? ttsVoice.lang : 'es-AR';
        if (ttsVoice) u.voice = ttsVoice;
        u.rate = 0.8;
        speechSynthesis.speak(u);
    }
    return true;
}

function speak(text) {
    if (!hasVoice || !text) return false;
    speechSynthesis.cancel();
    const u = new SpeechSynthesisUtterance(text);
    u.lang = ttsVoice ? ttsVoice.lang : 'es-AR';
    if (ttsVoice) u.voice = ttsVoice;
    u.rate = 0.8;   // un poco más lento, para escuchar bien las letras
    speechSynthesis.speak(u);
    return true;
}
