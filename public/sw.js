/* C&W OS service worker: makes the app installable and keeps a friendly offline page.
 * Pages and API data are always fetched live (never cached) so nobody sees stale numbers or someone else's data;
 * only static assets (CSS, JS, fonts, images) are cached for speed.
 * All paths are relative to where this file lives, so the app works at the domain root or in a sub-folder (e.g. /portal/public/). */
const VERSION = 'cw-os-v2';
const BASE = new URL('./', self.location).pathname;            // e.g. "/" or "/portal/public/"
const at = p => new URL(p, self.location).href;
const OFFLINE = at('offline.html');
const STATIC = [OFFLINE, at('icons/icon-192.png'), at('build/assets/images/favicon.png')];

self.addEventListener('install', e => {
    e.waitUntil(caches.open(VERSION).then(c => c.addAll(STATIC)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', e => {
    e.waitUntil(caches.keys().then(keys => Promise.all(keys.filter(k => k !== VERSION).map(k => caches.delete(k)))).then(() => self.clients.claim()));
});

self.addEventListener('fetch', e => {
    const req = e.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);

    // Page navigations: network first, offline page if there is no connection.
    if (req.mode === 'navigate') {
        e.respondWith(fetch(req).catch(() => caches.match(OFFLINE)));
        return;
    }
    // Same-origin static assets: cache first, refresh in the background.
    if (url.origin === location.origin && (url.pathname.startsWith(BASE + 'build/') || url.pathname.startsWith(BASE + 'icons/'))) {
        e.respondWith(caches.open(VERSION).then(async c => {
            const hit = await c.match(req);
            const live = fetch(req).then(r => { if (r.ok) c.put(req, r.clone()); return r; }).catch(() => hit);
            return hit || live;
        }));
    }
});
