/*
 * Comparateur Avant / Après (module Maison & Patrimoine, SPECIFICATION §4.5.2).
 * Superpose les deux photos dans le cadre de la photo « Après » : glissière
 * (horizontale ou verticale) ou fondu. Un seul réglage, le curseur natif : il se
 * manœuvre à la souris, au doigt et au clavier ; en glissière, on peut aussi faire
 * glisser la séparation sur l'image. Sans script, les deux photos restent affichées.
 */
'use strict';
(() => {
    document.querySelectorAll('[data-comparateur]').forEach((bloc) => {
        const un = (nom) => bloc.querySelector(`[data-comparateur-${nom}]`);
        const cadre = un('cadre');
        const avant = un('avant');
        const trait = un('trait');
        const curseur = un('curseur');
        const valeur = un('valeur');
        const libelle = un('libelle');
        const sens = un('sens');
        const modes = Array.from(bloc.querySelectorAll('[data-comparateur-mode]'));
        let mode = 'glissiere';
        let vertical = false;

        const afficher = () => {
            const part = Number(curseur.value);
            const glissiere = mode === 'glissiere';
            bloc.classList.toggle('comparateur--glissiere', glissiere);
            bloc.classList.toggle('comparateur--vertical', glissiere && vertical);
            avant.style.clipPath = glissiere ? (vertical ? `inset(0 0 ${100 - part}% 0)` : `inset(0 ${100 - part}% 0 0)`) : 'none';
            avant.style.opacity = glissiere ? '1' : String(1 - part / 100);
            trait.hidden = !glissiere;
            trait.style.left = glissiere && !vertical ? `${part}%` : '';
            trait.style.top = glissiere && vertical ? `${part}%` : '';
            sens.hidden = !glissiere;
            sens.setAttribute('aria-pressed', String(vertical));
            modes.forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.comparateurMode === mode)));
            libelle.textContent = libelle.dataset[mode];
            valeur.textContent = `${part} %`;
            curseur.setAttribute('aria-valuetext', `${part} %`);
        };
        const suivre = (e) => {
            const r = cadre.getBoundingClientRect();
            const part = vertical ? (e.clientY - r.top) / r.height : (e.clientX - r.left) / r.width;
            curseur.value = String(Math.round(Math.min(1, Math.max(0, part)) * 100));
            afficher();
        };

        bloc.classList.add('comparateur--actif');
        un('reglages').hidden = false;
        curseur.addEventListener('input', afficher);
        modes.forEach((b) => b.addEventListener('click', () => { mode = b.dataset.comparateurMode; afficher(); }));
        sens.addEventListener('click', () => { vertical = !vertical; afficher(); });
        cadre.addEventListener('pointerdown', (e) => {
            if (mode !== 'glissiere' || e.button !== 0) { return; }
            cadre.setPointerCapture(e.pointerId);
            suivre(e);
        });
        cadre.addEventListener('pointermove', (e) => {
            if (mode === 'glissiere' && cadre.hasPointerCapture(e.pointerId)) { suivre(e); }
        });
        afficher();
    });
})();
