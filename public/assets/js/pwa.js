/* Enregistre le service worker (application installable). Sans effet si le navigateur ne le permet pas. */
'use strict';
if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {});
    });
}
