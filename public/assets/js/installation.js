// portail-asso — assistant d'installation.
// Vérifie depuis le navigateur que les fichiers internes (src/, var/…) ne sont
// pas servis par le web. Fait côté navigateur, sur la même origine, plutôt que
// par le serveur : aucune requête vers une adresse dérivée de l'en-tête Host.
(function () {
    'use strict';
    var ligne = document.getElementById('verification-acces-web');
    if (!ligne || !window.fetch) {
        return;
    }
    fetch(ligne.dataset.temoin, { method: 'GET', cache: 'no-store', redirect: 'manual', credentials: 'omit' })
        .then(function (reponse) {
            var accessible = reponse.status === 200;
            ligne.className = 'verification verification--' + (accessible ? 'bloquant' : 'ok');
            ligne.querySelector('.verification__etat').textContent = accessible ? ligne.dataset.etatBloquant : ligne.dataset.etatOk;
            ligne.querySelector('.verification__texte').textContent = accessible ? ligne.dataset.bloquant : ligne.dataset.ok;
            if (accessible) {
                var bouton = document.getElementById('bouton-installer');
                if (bouton) {
                    bouton.disabled = true;
                }
            }
        })
        .catch(function () { /* indéterminé : l'avertissement reste affiché */ });
}());
