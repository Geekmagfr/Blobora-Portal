/*
 * Prêt : alerte « cotisation expirée » pour l'emprunteur choisi (modules/adherents/SPECIFICATION.md §4.6).
 * Amélioration progressive : sans ce script, l'alerte de l'emprunteur déjà choisi est montrée par le serveur.
 */
(function () {
    'use strict';
    var emprunteur = document.querySelector('form select[name="emprunteur"]');
    var alertes = document.querySelectorAll('[data-alerte-adhesion]');
    if (!emprunteur || !alertes.length) {
        return;
    }
    var maj = function () {
        alertes.forEach(function (alerte) {
            alerte.hidden = alerte.getAttribute('data-alerte-adhesion') !== emprunteur.value;
        });
    };
    emprunteur.addEventListener('change', maj);
    maj();
})();
