/*
 * Identification d'une photo de classe (module Vie scolaire, SPECIFICATION §8).
 * Un clic ou un toucher sur la photo remplit la position (en %) du formulaire actif : celui
 * du nouveau repère, ou celui d'un repère ouvert pour le déplacer. Chaque formulaire ne montre
 * que les champs utiles au type choisi. Sans script, tous les champs restent affichés et la
 * position se saisit au clavier.
 */
'use strict';
(() => {
    const photo = document.querySelector('.sco-photo[data-placer]');
    const formulaires = Array.from(document.querySelectorAll('[data-repere-formulaire]'));
    if (!photo || formulaires.length === 0) {
        return;
    }
    const calque = photo.querySelector('svg');
    const apercu = document.getElementById('sco-nouveau-repere');
    let actif = formulaires[0];

    const afficherChamps = (formulaire) => {
        const type = formulaire.querySelector('[data-repere-type]');
        formulaire.querySelectorAll('[data-pour]').forEach((bloc) => {
            bloc.hidden = !bloc.dataset.pour.split(' ').includes(type.value);
        });
    };

    formulaires.forEach((formulaire) => {
        afficherChamps(formulaire);
        formulaire.querySelector('[data-repere-type]').addEventListener('change', () => afficherChamps(formulaire));
        formulaire.addEventListener('focusin', () => { actif = formulaire; });
        const details = formulaire.closest('details');
        if (details) {
            details.addEventListener('toggle', () => { actif = details.open ? formulaire : formulaires[0]; });
        }
    });

    photo.addEventListener('click', (evenement) => {
        const cadre = photo.getBoundingClientRect();
        const x = Math.min(1, Math.max(0, (evenement.clientX - cadre.left) / cadre.width));
        const y = Math.min(1, Math.max(0, (evenement.clientY - cadre.top) / cadre.height));
        actif.querySelector('[data-repere-x]').value = (x * 100).toFixed(1);
        actif.querySelector('[data-repere-y]').value = (y * 100).toFixed(1);
        if (calque && apercu) {
            const vue = calque.viewBox.baseVal;
            apercu.setAttribute('cx', String(x * vue.width));
            apercu.setAttribute('cy', String(y * vue.height));
        }
        actif.querySelector('[data-repere-type]').focus();
    });
})();
