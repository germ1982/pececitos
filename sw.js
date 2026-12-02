const V = 'pececitos-v7';
const SHELL = ['style.css', 'common.js', 'app.js', 'games.js', 'icon.php?s=192'];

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

    // todo lo demás: internet primero, y si no hay, lo último que se guardó
    e.respondWith(
        fetch(req).then(res => {
            if (res.ok && !res.redirected) { const copy = res.clone(); caches.open(V).then(c => c.put(req, copy)); }
            return res;
        }).catch(() => caches.match(req).then(hit => hit || caches.match('app.php')))
    );
});
