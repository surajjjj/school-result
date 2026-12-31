// Keeps the app shell on the phone so it opens without internet. Data calls (/api) always go to the server.
const C = 'school-v1', SHELL = ['/', '/icon-192.png', '/brand-logo', '/assets/lat400.woff', '/assets/lat700.woff', '/assets/dev400.woff', '/assets/dev700.woff', '/assets/num400.woff', '/assets/num700.woff'];
self.addEventListener('install', e => { e.waitUntil(caches.open(C).then(c => c.addAll(SHELL))); self.skipWaiting(); });
self.addEventListener('activate', e => e.waitUntil(caches.keys().then(k => Promise.all(k.filter(x => x !== C).map(x => caches.delete(x)))).then(() => self.clients.claim())));
self.addEventListener('fetch', e => {
  const u = new URL(e.request.url); if (e.request.method !== 'GET' || u.origin !== location.origin || /^\/(api|mcp|download|photo)\//.test(u.pathname)) return;
  const put = r => { if (r.ok) { const c = r.clone(); caches.open(C).then(async x => { if (u.pathname.startsWith('/assets/app.')) for (const k of await x.keys()) { const p = new URL(k.url); if (p.pathname === u.pathname && p.search !== u.search) await x.delete(k); } await x.put(e.request.mode === 'navigate' ? '/' : e.request, c); }); } return r; };
  if (e.request.mode === 'navigate') e.respondWith(fetch(e.request).then(put).catch(() => caches.match('/')));
  else e.respondWith(caches.match(e.request).then(h => h && u.pathname.startsWith('/assets/') ? h : fetch(e.request).then(put).catch(() => h || Response.error())));
});
