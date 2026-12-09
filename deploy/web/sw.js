// Service worker of the installed app. It caches nothing: every request goes to the network as before.
// Its only extra is a short "no connection" page when a page cannot be loaded offline.
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(self.clients.claim()));
self.addEventListener('fetch', (e) => {
  if (e.request.mode !== 'navigate') return;
  e.respondWith(fetch(e.request).catch(() => new Response(
    '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">' +
    '<title>Rāmāyaṇa — offline</title></head><body style="margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;' +
    'background:#faf6f0;color:#2b221c;font:16px/1.5 Georgia,serif;text-align:center;padding:24px">' +
    '<div><h1 style="font-weight:normal;color:#b4541f">No connection</h1><p>The reading plan needs the internet.</p>' +
    '<p><a href="" style="color:#b4541f">Try again</a></p></div></body></html>',
    { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } })));
});
