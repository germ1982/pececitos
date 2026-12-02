'use strict';
/* Instalar como app: registra el service worker y muestra el botón «Instalar la app» cuando el navegador lo permite. */
(() => {
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => navigator.serviceWorker.register('sw.css').catch(() => { }));
    }
    const btn = document.getElementById('pwaInstall');
    let offer = null;
    window.addEventListener('beforeinstallprompt', e => {
        e.preventDefault();             // el botón del pie hace de aviso
        offer = e;
        if (btn) btn.hidden = false;
    });
    window.addEventListener('appinstalled', () => { if (btn) btn.hidden = true; });
    if (btn) {
        btn.addEventListener('click', async () => {
            if (!offer) return;
            offer.prompt();
            try { await offer.userChoice; } catch (e) { /* nada */ }
            offer = null;
            btn.hidden = true;
        });
    }
})();
