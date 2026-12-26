/*
 * Service worker do site e do app Android (TWA gerado no PWABuilder).
 *
 * Regra principal: NÃO guarda páginas no cache. O site tem login e dados pessoais
 * (painel, carteirinha, telas da diretoria), que não podem ficar salvos no aparelho.
 * Só a página offline fica no cache, para aparecer quando não há internet.
 *
 * Ao mudar este arquivo ou a offline.html, troque a VERSAO: o navegador instala
 * o service worker novo e o "activate" apaga o cache da versão anterior.
 */
const VERSAO = 'v3';
const CACHE = `asprarn-offline-${VERSAO}`;
const PAGINA_OFFLINE = '/offline.html';

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE)
            .then((cache) => cache.add(new Request(PAGINA_OFFLINE, { cache: 'reload' })))
            // Assume no lugar da versão antiga sem esperar todas as abas fecharem
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((nomes) => Promise.all(
                nomes.filter((nome) => nome !== CACHE).map((nome) => caches.delete(nome))
            ))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    // Só abertura de página (navegação). Imagens, CSS, JS, uploads e requisições
    // do Livewire seguem direto para a rede, sem o service worker no meio.
    if (event.request.mode !== 'navigate') {
        return;
    }

    event.respondWith(
        fetch(event.request).catch(() => caches.match(PAGINA_OFFLINE, { cacheName: CACHE }))
    );
});

// Notificações da ASPRA no celular (Web Push). O conteúdo chega criptografado e só este aparelho lê.
self.addEventListener('push', (event) => {
    let d = {};
    try { d = event.data ? event.data.json() : {}; } catch (e) { d = { texto: event.data ? event.data.text() : '' }; }
    event.waitUntil(self.registration.showNotification(d.titulo || 'ASPRA PM/RN', {
        body: d.texto || 'Você tem um novo aviso da ASPRA.',
        icon: '/icons/icon-192.png',
        badge: '/icons/icon-maskable-192.png',
        lang: 'pt-BR',
        data: { link: d.link || '/dashboard' },
    }));
});

// Toque na notificação: abre (ou traz para frente) o app no aviso
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const destino = new URL(event.notification.data && event.notification.data.link ? event.notification.data.link : '/dashboard', self.location.origin).href;
    event.waitUntil(clients.matchAll({ type: 'window', includeUncontrolled: true }).then((janelas) => {
        for (const j of janelas) {
            if (j.url.startsWith(self.location.origin) && 'focus' in j) { j.navigate(destino); return j.focus(); }
        }
        return clients.openWindow(destino);
    }));
});
