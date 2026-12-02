const V = 'pececitos-v9';
const SHELL = ['style.css', 'common.js', 'app.js', 'games.js', 'icon-192.png'];

// Solo se guarda para uso sin internet lo que lo necesita. El panel de administración, el login y el
// instalador NUNCA se guardan (pueden mostrar PINs recién creados).
const STATIC = /\/(style\.css|book\.css|common\.js|app\.js|games\.js|book\.js|editor\.js|pwa\.js|icon-\d+\.png|manifest\.css)$/;
const PAGES = /(\/|\/(app|games|index|kid|cuentos|cuento)\.php)$/;
function cacheable(url) {
    if (STATIC.test(url.pathname) || PAGES.test(url.pathname)) return true;
    if (url.pathname.endsWith('/api.php')) return ['list', 'collections'].includes(url.searchParams.get('action'));
    return false;
}

self.addEventListener('install', e => {
    e.waitUntil(caches.open(V).then(c => c.addAll(SHELL).catch(() => {})).then(() => self.skipWaiting()));
});

self.addEventListener('activate', e => {
    e.waitUntil(
        caches.keys().then(ks => Promise.all(ks.filter(k => k !== V).map(k => caches.delete(k))))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', e => {
    const req = e.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);
    if (url.origin !== location.origin) return;

    // las fotos nunca cambian de nombre: primero lo guardado
    if (url.pathname.endsWith('/img.php')) {
        e.respondWith(caches.match(req).then(hit => hit || fetch(req).then(res => {
            if (res.ok) { const copy = res.clone(); caches.open(V).then(c => c.put(req, copy)); }
            return res;
        })));
        return;
    }

    if (!cacheable(url)) return;       // directo a internet, sin guardar nada

    // internet primero, y si no hay, lo último que se guardó
    e.respondWith(
        fetch(req).then(res => {
            if (res.ok && !res.redirected) { const copy = res.clone(); caches.open(V).then(c => c.put(req, copy)); }
            return res;
        }).catch(() => caches.match(req).then(hit => hit || caches.match('app.php')))
    );
});
