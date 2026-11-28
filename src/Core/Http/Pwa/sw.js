/*
 * Service worker de Blobora (ARCHITECTURE.md : « réseau d'abord »).
 * Seules les ressources statiques (/assets/) et la page hors ligne sont gardées
 * en cache : aucune page de données n'est conservée sur l'appareil (fiches,
 * personnes). Sans réseau, une navigation affiche la page « hors ligne ».
 */
'use strict';

const CACHE = 'blobora-__VERSION__';
const PRECHARGE = ['/hors-ligne', '/assets/css/portail.css', '/assets/js/pwa.js'];

self.addEventListener('install', (evenement) => {
    evenement.waitUntil(caches.open(CACHE).then((cache) => cache.addAll(PRECHARGE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (evenement) => {
    evenement.waitUntil(
        caches.keys()
            .then((noms) => Promise.all(noms.filter((nom) => (nom.startsWith('blobora-') || nom.startsWith('portail-asso-')) && nom !== CACHE).map((nom) => caches.delete(nom))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (evenement) => {
    const requete = evenement.request;
    if (requete.method !== 'GET') {
        return;
    }
    const url = new URL(requete.url);
    if (url.origin !== self.location.origin) {
        return;
    }
    if (requete.mode === 'navigate') {
        evenement.respondWith(fetch(requete).catch(() => caches.match('/hors-ligne')));
        return;
    }
    if (url.pathname.startsWith('/assets/')) {
        evenement.respondWith(
            fetch(requete)
                .then((reponse) => {
                    if (reponse.ok) {
                        const copie = reponse.clone();
                        caches.open(CACHE).then((cache) => cache.put(requete, copie));
                    }
                    return reponse;
                })
                .catch(() => caches.match(requete)),
        );
    }
});
