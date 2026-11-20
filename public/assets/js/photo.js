/*
 * Bouton « Prendre une photo » : affiche « Photo prise : nom » après la prise
 * de vue et, si demandé (data-envoi-auto), envoie aussitôt le formulaire.
 * Sans JavaScript, le bouton fonctionne et le bouton « Envoyer » reste visible.
 */
(function () {
    'use strict';
    document.querySelectorAll('input[data-photo-statut]').forEach(function (champ) {
        var formulaire = champ.form;
        if (champ.dataset.envoiAuto && formulaire) {
            formulaire.querySelectorAll('[data-sans-js]').forEach(function (el) { el.hidden = true; });
        }
        champ.addEventListener('change', function () {
            var statut = document.getElementById(champ.dataset.photoStatut);
            if (statut && champ.files && champ.files.length > 0) {
                statut.textContent = champ.dataset.textePrise + ' ' + champ.files[0].name;
            }
            if (champ.dataset.envoiAuto && formulaire && champ.files && champ.files.length > 0) {
                formulaire.requestSubmit ? formulaire.requestSubmit() : formulaire.submit();
            }
        });
    });
})();
